<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Simplydigital\SecurityAuditor\Jobs\RemediateComposer;
use Simplydigital\SecurityAuditor\Reporting\{BackupInventory, DependencySnapshot, DeploymentLock, HostQuiescenceProtocol, LiveRecoveryState, OrchestrationServiceIdentity, WorkerPermissions};

final class HistoryAcknowledgeCommand extends Command
{
    protected $signature = 'security:history-acknowledge {id} {backup} {--message-sha256=} {--reason=} {--confirm-quiesced}';
    protected $description = 'Record independent review of a stopped rollback against a verified current baseline';

    public function handle(): int
    {
        $lock = new DeploymentLock();
        try {
            $id = (string) $this->argument('id');
            $backup = (string) $this->argument('backup');
            $messageHash = (string) $this->option('message-sha256');
            $reason = trim((string) $this->option('reason'));
            if (!app()->runningInConsole() || app()->environment('production')
                || !OrchestrationServiceIdentity::allowed() || !$this->option('confirm-quiesced')
                || !app()->isDownForMaintenance() || !HostQuiescenceProtocol::validOperationId($id)
                || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,95}$/D', $backup)
                || !preg_match('/^[a-f0-9]{64}$/D', $messageHash)
                || $reason === '' || strlen($reason) > 1024
                || !$lock->acquire(DeploymentLock::path())) {
                throw new \RuntimeException('Acknowledgement prerequisites unavailable.');
            }

            $root = storage_path('app/security-auditor');
            $recovery = new LiveRecoveryState($root.'/live-recovery', base_path());
            $recovery->assertClear();
            $uid = posix_geteuid();
            $directory = $root.'/backups/'.$backup;
            if (!WorkerPermissions::privateDirectory($directory, $uid)) {
                throw new \RuntimeException('Private baseline backup unavailable.');
            }
            $manifest = (new BackupInventory())->inspect($root.'/backups', $backup);
            if (($manifest['status'] ?? null) !== 'verified') {
                throw new \RuntimeException('Baseline manifests unavailable.');
            }
            $fingerprint = hash('sha256', $manifest['files']['composer.json']['sha256'].$manifest['files']['composer.lock']['sha256']);
            (new DependencySnapshot())->assertMatchesLive(base_path('vendor'), $directory);
            if (!app()->isDownForMaintenance() || !$lock->held(DeploymentLock::path())
                || !hash_equals($fingerprint, RemediateComposer::fingerprint())) {
                throw new \RuntimeException('Baseline changed during review.');
            }
            $recovery->assertClear();

            $recorded = DB::transaction(function () use ($id, $backup, $messageHash, $fingerprint, $reason, $uid): bool {
                $history = DB::table('security_auditor_remediations')->where('id', $id)
                    ->where('scanner', 'composer-rollback')->where('status', 'stopped')->lockForUpdate()->first();
                if (!$history || !is_string($history->message) || !hash_equals($messageHash, hash('sha256', $history->message))) {
                    throw new \RuntimeException('Stopped rollback evidence changed.');
                }
                $table = DB::table('security_auditor_history_acknowledgements');
                $evidence = ['remediation_id'=>$id, 'original_message'=>$history->message, 'baseline_backup_id'=>$backup,
                    'baseline_fingerprint'=>$fingerprint, 'reason'=>$reason, 'operator'=>'uid:'.$uid];
                $existing = (clone $table)->where('remediation_id', $id)->first();
                if ($existing) {
                    foreach ($evidence as $field => $value) {
                        if ($existing->$field !== $value) throw new \RuntimeException('Existing acknowledgement differs.');
                    }
                    return false;
                }
                $table->insert($evidence + ['acknowledged_at'=>Carbon::now()]);
                return true;
            });
            $this->info($recorded ? 'Stopped rollback acknowledgement recorded.' : 'Matching acknowledgement already recorded.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Acknowledgement refused. Review the stopped history and baseline evidence.');
            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
