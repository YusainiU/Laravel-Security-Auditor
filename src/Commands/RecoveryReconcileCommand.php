<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\{DeploymentLock, FinalizedRecoveryEvidence};

final class RecoveryReconcileCommand extends Command
{
    protected $signature = 'security:recovery-reconcile {id} {--confirm-quiesced : Confirm all competing application processes are stopped} {--record-recovery : Persist freshly verified recovery history only} {--remove-job= : Remove the exact reserved database job after recording recovery} {--finish-review : Finish reconciliation after the existing audit lock expires}';
    protected $description = 'Inspect finalized recovery evidence and interrupted operation history and optionally record verified recovery history';

    public function handle(): int
    {
        $lock = new DeploymentLock();
        $auditLockAcquired = false;
        $stage = 'preflight';
        try {
            if (!$this->option('confirm-quiesced') || !app()->isDownForMaintenance()) {
                throw new \RuntimeException('Maintenance mode and explicit process quiescence confirmation required');
            }
            if (!$lock->acquire(DeploymentLock::path())) {
                throw new \RuntimeException('Deployment lock occupied');
            }
            if ((int)(bool)$this->option('record-recovery') + (int)($this->option('remove-job') !== null) + (int)(bool)$this->option('finish-review') > 1) {
                throw new \RuntimeException('Choose only one reconciliation mutation per invocation');
            }
            $stage = 'evidence inspection';
            $id = (string)$this->argument('id');
            $evidence = (new FinalizedRecoveryEvidence())->verify(base_path(), storage_path('app/security-auditor'), $id);
            $record = Remediation::query()->whereKey($id)->firstOrFail();
            if ($record->backup_id !== $id || !in_array($record->scanner, ['composer','composer-rollback'], true)
                || !in_array($record->status, ['running','interrupted','rolled_back','recovery_failed','completed','recovered','reconciled'], true)) {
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
            $removed = false;
            $finished = false;
            if ($this->option('record-recovery') && !in_array($record->status,['recovered','reconciled'],true)) {
                if (!app()->environment(['local','testing'])) {
                    throw new \RuntimeException('Recovery history recording is restricted to non-production acceptance testing');
                }
                $stage = 'history verification';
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
            if ($this->option('remove-job') !== null) {
                if (!app()->environment(['local','testing']) || $record->status !== 'recovered'
                    || ($queueEvidence['status'] ?? null) !== 'unique_match'
                    || (string)$matches[0]['id'] !== (string)$this->option('remove-job')
                    || $db !== $record->getConnection()) {
                    throw new \RuntimeException('Queue cleanup requires recovered history and an exact job on the same database connection');
                }
                (new FinalizedRecoveryEvidence())->verify(base_path(), storage_path('app/security-auditor'), $id);
                if (!app()->isDownForMaintenance()) throw new \RuntimeException('Maintenance mode lost');
                $stage = 'queue transaction';
                $db->transaction(function () use ($db,$table,$matches,$record,$id): void {
                    $expected = $matches[0];
                    $current = Remediation::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                    if ($current->status !== 'recovered' || $current->backup_id !== $id) {
                        throw new \RuntimeException('Recovery history changed');
                    }
                    $rows = $db->table($table)->where('queue','security-remediation')->lockForUpdate()->get();
                    // Dedicated queue must contain only the abandoned job. Refuse ambiguous or competing work.
                    if ($rows->count() !== 1) throw new \RuntimeException('Dedicated queue is not isolated');
                    $row = $rows->first();
                    if ((string)$row->id !== (string)$expected['id']
                        || !\Simplydigital\SecurityAuditor\Reporting\AbandonedDatabaseJob::matches($row,$id,$current->scanner)
                        || (string)$row->reserved_at !== (string)$expected['reserved_at']
                        || hash('sha256',$row->payload) !== $expected['payload_sha256']) {
                        throw new \RuntimeException('Abandoned job identity changed');
                    }
                    $history = $current->verification ?? [];
                    if (($history['reconciliation']['queue_cleanup_pending'] ?? null) !== true) {
                        throw new \RuntimeException('Missing recorded recovery evidence');
                    }
                    if ($db->table($table)->where('id',$row->id)->where('queue',$row->queue)
                        ->where('attempts',$row->attempts)->where('reserved_at',$row->reserved_at)
                        ->where('payload',$row->payload)->delete() !== 1) {
                        throw new \RuntimeException('Queue deletion failed');
                    }
                    $history['reconciliation']['queue_cleanup_pending'] = false;
                    $history['reconciliation']['removed_job'] = $expected;
                    $history['reconciliation']['queue_cleaned_at'] = gmdate('c');
                    if (!$current->forceFill(['verification'=>$history,
                        'message'=>'Restored snapshot verified and abandoned job removed. Cache review pending; keep offline.'])->saveOrFail()) {
                        throw new \RuntimeException('Recovery history persistence refused');
                    }
                });
                $removed = true;
                $record->refresh();
            }
            if ($this->option('finish-review')) {
                if (!app()->environment(['local','testing']) || $record->status !== 'recovered'
                    || ($record->verification['reconciliation']['queue_cleanup_pending'] ?? null) !== false
                    || ($queueConfig['driver'] ?? null) !== 'database'
                    || $db !== $record->getConnection()) {
                    throw new \RuntimeException('Verified database queue cleanup required');
                }
                $stage = 'cache lock review';
                $auditLock = \Illuminate\Support\Facades\Cache::lock('security-auditor:web-audit', 300);
                if (!$auditLock->get()) {
                    throw new \RuntimeException('Audit lock remains occupied; wait for expiry and review processes');
                }
                $auditLockAcquired = true;
                try {
                    (new FinalizedRecoveryEvidence())->verify(base_path(), storage_path('app/security-auditor'), $id);
                    if (!app()->isDownForMaintenance() || $db->table($table)->where('queue','security-remediation')->exists()) {
                        throw new \RuntimeException('Maintenance mode and empty dedicated queue required');
                    }
                    $history = $record->verification;
                    $history['reconciliation']['review_finished_at'] = gmdate('c');
                    $finished = Remediation::query()->whereKey($id)->where('status','recovered')
                        ->where('backup_id',$id)->update([
                            'status'=>'reconciled',
                            'verification'=>json_encode($history, JSON_THROW_ON_ERROR),
                            'message'=>'Recovery history and queue reconciled. Operator must review application before returning to service.',
                        ]) === 1;
                    if (!$finished) throw new \RuntimeException('Recovery history changed');
                    $record->refresh();
                } finally { $auditLock->release(); }
            }
            $this->line(json_encode([
                'evidence'=>$evidence,
                'queue_evidence'=>$queueEvidence,
                'history'=>['id'=>$id,'status'=>$record->status,'scanner'=>$record->scanner,
                    'backup_id'=>$record->backup_id,'finished_at'=>$record->finished_at],
                'mode'=>$finished?'review_finished':($removed?'queue_cleaned':($recorded?'history_recorded':'inspection_only')),
                'queue_changed'=>$removed,
                'history_changed'=>$recorded || $removed || $finished,
                'cache_changed'=>false,
                'temporary_audit_lock_acquired'=>$auditLockAcquired,
            ], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
            $this->warn('Keep workers stopped until operator review is complete. Existing cache locks are never forcibly released.');
            return 0;
        } catch (\Throwable $e) {
            // Do not log raw database exceptions: SQL bindings may contain queue payloads.
            $this->error('Recovery reconciliation refused at '.$stage.'. Exception type: '.get_class($e).'. Review retained evidence.');
            return 1;
        } finally {
            $lock->release();
        }
    }
}
