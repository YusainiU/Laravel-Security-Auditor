<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\{ApplicationVerification, DeploymentLock, FinalizedRecoveryEvidence, LiveRecoveryState, PreMutationReconciliation, ProductionRemediation, WorkerReadiness};

final class RecoveryReconcileCommand extends Command
{
    protected $signature = 'security:recovery-reconcile {id} {--confirm-quiesced : Confirm all competing application processes are stopped} {--record-recovery : Persist freshly verified recovery history only} {--remove-job= : Remove the exact reserved database job after recording recovery} {--finish-review : Finish reconciliation after the existing audit lock expires} {--acknowledge-restored : Review and close the hold after a verified automatic production restore}
        {--inspect-pre-mutation : Verify evidence for an unresolved pre-mutation permission stop}
        {--acknowledge-pre-mutation= : Record the independently reviewed permission stop with an incident reference}';
    protected $description = 'Inspect finalized recovery evidence and interrupted operation history and optionally record verified recovery history';

    public function handle(): int
    {
        if ($this->option('inspect-pre-mutation') || $this->option('acknowledge-pre-mutation') !== null) {
            return $this->reviewPreMutation();
        }
        if ($this->option('acknowledge-restored')) {
            return $this->acknowledgeProductionRestore();
        }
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
            \Simplydigital\SecurityAuditor\Reporting\RecoveryFinalReview::assertSingleMutation(
                (bool)$this->option('record-recovery'), $this->option('remove-job') !== null, (bool)$this->option('finish-review'));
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
                \Simplydigital\SecurityAuditor\Reporting\RecoveryQueueCleanup::run($db,$table,$matches,$id);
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
                \Simplydigital\SecurityAuditor\Reporting\RecoveryFinalReview::run($db,$table,$id,$auditLock, function () use ($id): void {
                    (new FinalizedRecoveryEvidence())->verify(base_path(), storage_path('app/security-auditor'), $id);
                    if (!app()->isDownForMaintenance()) throw new \RuntimeException('Maintenance mode lost');
                });
                $auditLockAcquired = true;
                $finished = true;
                $record->refresh();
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

    private function reviewPreMutation(): int
    {
        $reference = $this->option('acknowledge-pre-mutation');
        if (!$this->option('confirm-quiesced') || ($reference !== null && $this->option('inspect-pre-mutation'))
            || $this->option('acknowledge-restored') || $this->option('record-recovery')
            || $this->option('remove-job') !== null || $this->option('finish-review')) {
            $this->error('Select one pre-mutation review mode and confirm that traffic and competing writers are held.');
            return self::FAILURE;
        }
        try {
            app(PreMutationReconciliation::class)->run((string) $this->argument('id'), $reference);
        } catch (\DomainException $error) {
            $this->error($error->getMessage());
            return self::FAILURE;
        } catch (\Throwable) {
            // SQL and subprocess exceptions may contain private details.
            $this->error('Pre-mutation review failed. Keep traffic held and check maintenance identity, history storage and retained evidence.');
            return self::FAILURE;
        }

        $this->info($reference === null ? 'Pre-mutation evidence verified. History is unchanged.'
            : 'Pre-mutation stop recorded as stopped. Keep traffic held until served application checks pass.');
        return self::SUCCESS;
    }

    private function acknowledgeProductionRestore(): int
    {
        $deployment = new DeploymentLock();
        try {
            if (!$this->option('confirm-quiesced') || $this->option('record-recovery')
                || $this->option('remove-job') !== null || $this->option('finish-review')) {
                throw new \RuntimeException('Select only production restore acknowledgement in a quiesced window.');
            }
            $id = (string) $this->argument('id');
            $production = app(ProductionRemediation::class);
            return $production->run(false, function (string $connection) use ($deployment, $id, $production): int {
                return $production->work($id, function () use ($connection, $deployment, $id, $production): int {
                    if (!$deployment->acquire(DeploymentLock::path())) {
                        throw new \RuntimeException('Deployment lock occupied.');
                    }
                    $audit = Cache::lock('security-auditor:web-audit', 300);
                    if (!$audit->get()) {
                        throw new \RuntimeException('Audit lock occupied.');
                    }
                    try {
                        $queue = Queue::connection($connection);
                        if ($queue->size(WorkerReadiness::QUEUE) !== 0 || Remediation::hasBlockingHistory($id)) {
                            throw new \RuntimeException('Queue or operation history unsettled.');
                        }
                        $record = Remediation::query()->useWritePdo()->whereKey($id)->where('backup_id', $id)
                            ->whereIn('scanner', ['composer', 'composer-rollback'])
                            ->whereIn('status', ['recovered', 'rolled_back'])->firstOrFail();
                        $history = $record->verification ?? [];
                        if (($history['recovery']['status'] ?? null) !== 'passed') {
                            throw new \RuntimeException('Automatic verification evidence unavailable.');
                        }

                        $root = storage_path('app/security-auditor');
                        $workspace = $root.'/live-recovery';
                        clearstatcache(true, $workspace.'/pending.json');
                        $pending = file_exists($workspace.'/pending.json') || is_link($workspace.'/pending.json');
                        if (!$pending && !isset($history['production_restore_review'])) {
                            throw new \RuntimeException('Automatic restore marker unavailable.');
                        }
                        $evidence = new FinalizedRecoveryEvidence();
                        $evidence->verify(base_path(), $root, $id, pending: $pending);
                        $health = app(ApplicationVerification::class)->run();
                        if (($health['status'] ?? null) !== 'passed') {
                            throw new \RuntimeException('Restored application failed verification.');
                        }
                        $evidence->verify(base_path(), $root, $id, pending: $pending);
                        $production->assertActive($id, $deployment);
                        if (!$audit->isOwnedByCurrentProcess() || $queue->size(WorkerReadiness::QUEUE) !== 0
                            || Remediation::hasBlockingHistory($id)) {
                            throw new \RuntimeException('Review prerequisites changed.');
                        }
                        $review = ['verified_at' => gmdate('c'), 'operator_uid' => posix_geteuid(), 'health' => $health];
                        $history['production_restore_review'] = $review;
                        if (!$record->forceFill(['verification' => $history])->saveOrFail()
                            || (Remediation::query()->useWritePdo()->findOrFail($id)->verification['production_restore_review'] ?? null) != $review) {
                            throw new \RuntimeException('Restore review evidence could not be verified.');
                        }
                        $production->assertActive($id, $deployment);
                        // The transaction plan retains the original marker and restored layout.
                        if ($pending) {
                            (new LiveRecoveryState($workspace, base_path()))->complete($id);
                        }
                        $record->getConnection()->transaction(static function () use ($record, $id): void {
                            $message = 'Verified automatic restore reviewed. Keep traffic held until served application checks pass.';
                            $updated = Remediation::query()->whereKey($id)->where('status', $record->status)
                                ->where('backup_id', $id)->update(['status' => 'reconciled', 'message' => $message]);
                            $saved = Remediation::query()->useWritePdo()->findOrFail($id);
                            if ($updated !== 1 || $saved->status !== 'reconciled' || $saved->message !== $message) {
                                throw new \RuntimeException('Recovery history changed.');
                            }
                        });
                        $this->info('Automatic restore reviewed. Keep traffic held until served application checks pass.');
                        return self::SUCCESS;
                    } finally {
                        $audit->release();
                    }
                });
            });
        } catch (\Throwable) {
            $this->error('Production restore acknowledgement refused. Keep traffic held and review the retained evidence.');
            return self::FAILURE;
        } finally {
            $deployment->release();
        }
    }
}
