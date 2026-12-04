<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\{DeploymentLock, FinalizedRecoveryEvidence};

final class RecoveryReconcileCommand extends Command
{
    protected $signature = 'security:recovery-reconcile {id} {--confirm-quiesced : Confirm all competing application processes are stopped} {--record-recovery : Persist freshly verified recovery history only}';
    protected $description = 'Inspect finalized recovery evidence and interrupted operation history and optionally record verified recovery history';

    public function handle(): int
    {
        $lock = new DeploymentLock();
        try {
            if (!$this->option('confirm-quiesced') || !app()->isDownForMaintenance()) {
                throw new \RuntimeException('Maintenance mode and explicit process quiescence confirmation required');
            }
            if (!$lock->acquire(DeploymentLock::path())) {
                throw new \RuntimeException('Deployment lock occupied');
            }
            $id = (string)$this->argument('id');
            $evidence = (new FinalizedRecoveryEvidence())->verify(base_path(), storage_path('app/security-auditor'), $id);
            $record = Remediation::query()->whereKey($id)->firstOrFail();
            if ($record->backup_id !== $id || !in_array($record->scanner, ['composer','composer-rollback'], true)
                || !in_array($record->status, ['running','interrupted','rolled_back','recovery_failed','completed','recovered'], true)) {
                throw new \RuntimeException('Operation history does not match recoverable evidence');
            }
            $connection = config('security-auditor.remediation.connection','database');
            $queueConfig = config('queue.connections.'.$connection, []);
            $queueEvidence = ['status'=>'unsupported_queue_driver'];
            if (($queueConfig['driver'] ?? null) === 'database') {
                $db = \Illuminate\Support\Facades\DB::connection($queueConfig['connection'] ?? null);
                $table = $queueConfig['table'] ?? 'jobs';
                $matches = [];
                foreach ($db->table($table)->where('queue','security-remediation')->cursor() as $row) {
                    if (\Simplydigital\SecurityAuditor\Reporting\AbandonedDatabaseJob::matches($row,$id,$record->scanner)) {
                        $matches[] = ['id'=>$row->id,'attempts'=>$row->attempts,'reserved_at'=>$row->reserved_at,
                            'payload_sha256'=>hash('sha256',$row->payload)];
                    }
                }
                $queueEvidence = ['status'=>count($matches)===1?'unique_match':'no_unique_match','matches'=>$matches];
            }
            $recorded = false;
            if ($this->option('record-recovery') && $record->status !== 'recovered') {
                if (!app()->environment(['local','testing'])) {
                    throw new \RuntimeException('Recovery history recording is restricted to non-production acceptance testing');
                }
                $verification = new \Simplydigital\SecurityAuditor\Reporting\ApplicationVerification();
                $verification->preflight();
                $test = $verification->run();
                if (($test['status'] ?? null) !== 'passed') {
                    throw new \RuntimeException('Fresh application verification must pass');
                }
                $audit = (new \Simplydigital\SecurityAuditor\Scanners\DependencyScanner())->scan('composer', base_path());
                $count = \Simplydigital\SecurityAuditor\Reporting\RemediationSnapshot::count($audit);
                if ($count === null) throw new \RuntimeException('Recovery audit incomplete');
                $evidence = (new FinalizedRecoveryEvidence())->verify(base_path(), storage_path('app/security-auditor'), $id);
                if (!app()->isDownForMaintenance()) throw new \RuntimeException('Maintenance mode lost');
                $history = $record->verification ?? [];
                $history['recovery'] = $test;
                $history['reconciliation'] = ['verified_at'=>gmdate('c'), 'snapshot'=>$id,
                    'previous_status'=>$record->status, 'queue_cleanup_pending'=>true];
                $recorded = Remediation::query()->whereKey($id)->where('backup_id',$id)
                    ->where('status',$record->status)->update([
                        'status'=>'recovered', 'finished_at'=>now(), 'recovery_count'=>$count,
                        'verification'=>json_encode($history, JSON_THROW_ON_ERROR),
                        'message'=>'Restored snapshot verified. Queue and cache review still required; keep offline.',
                    ]) === 1;
                if (!$recorded) throw new \RuntimeException('History changed during verification');
                $record->refresh();
            }
            $this->line(json_encode([
                'evidence'=>$evidence,
                'queue_evidence'=>$queueEvidence,
                'history'=>['id'=>$id,'status'=>$record->status,'scanner'=>$record->scanner,
                    'backup_id'=>$record->backup_id,'finished_at'=>$record->finished_at],
                'mode'=>$recorded?'history_recorded':'inspection_only',
                'queue_changed'=>false,
                'history_changed'=>$recorded,
                'cache_changed'=>false,
            ], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
            $this->warn('Keep workers stopped; queue and cache reconciliation are not yet enabled.');
            return 0;
        } catch (\Throwable $e) {
            report($e);
            $this->error('Recovery reconciliation inspection refused. Review application logs and retained evidence.');
            return 1;
        } finally {
            $lock->release();
        }
    }
}
