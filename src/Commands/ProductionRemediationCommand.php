<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\{ApplicationVerification, LiveRecoveryState, ProductionRemediation, RemediationHistorySchema, WorkerPermissions, WorkerReadiness};

final class ProductionRemediationCommand extends Command
{
    protected $signature = 'security:remediation-work
        {--confirm-quiesced : Attest that traffic and competing writers are held through verification and recovery}
        {--scheduled : Require the separate opt-in for scheduled execution}';

    protected $description = 'Process one administrator-approved Composer operation in a production maintenance window';

    public function handle(ProductionRemediation $production): int
    {
        if (!function_exists('pcntl_async_signals')) {
            $this->error('Production remediation requires CLI PCNTL for the queue timeout.');
            return self::FAILURE;
        }
        if (!$this->option('confirm-quiesced')) {
            $this->error('Confirm that traffic and competing writers are held before execution.');
            return self::FAILURE;
        }

        try {
            return $production->run((bool)$this->option('scheduled'), function (string $connection) use ($production): int {
                $lock = Cache::lock('security-auditor:production-worker', 1900);
                if (!$lock->get()) {
                    $this->error('A production remediation worker is already active.');
                    return self::FAILURE;
                }
                try {
                    if (!RemediationHistorySchema::compatible()) {
                        $this->error(RemediationHistorySchema::HINT);
                        return self::FAILURE;
                    }
                    if (in_array(false, (new WorkerPermissions())->inspect(), true)) {
                        $this->error('Worker permission preflight failed. Run security:doctor as the maintenance account and check Composer and backup paths.');
                        return self::FAILURE;
                    }
                    app(ApplicationVerification::class)->preflight();
                    $recovery = new LiveRecoveryState(storage_path('app/security-auditor/live-recovery'), base_path());
                    $recovery->assertClear();
                    $query = Remediation::query()->useWritePdo();
                    if ((clone $query)->whereIn('status', ['running', 'interrupted', 'recovery_failed', 'recovered'])->exists()) {
                        $this->error('Unresolved remediation history blocks execution. Inspect the operation and retained backup with the recovery guide.');
                        return self::FAILURE;
                    }
                    $pending = (clone $query)->where('status', 'queued')->limit(2)->get(['id', 'scanner']);
                    $queue = Queue::connection($connection);
                    if ($pending->count() !== $queue->size(WorkerReadiness::QUEUE)) {
                        $this->error('The dedicated queue does not match approved history. Review queued, delayed and reserved jobs before retrying.');
                        return self::FAILURE;
                    }
                    if ($pending->isEmpty()) {
                        $this->info('No approved operation is queued.');
                        return self::SUCCESS;
                    }
                    $operation = $pending->first();
                    if ($pending->count() !== 1 || !in_array($operation->scanner, ['composer', 'composer-rollback'], true)) {
                        throw new \RuntimeException('The pending operations require review.');
                    }
                    $exit = $production->work($operation->id, fn () => $this->call('queue:work', [
                        'connection' => $connection, '--queue' => WorkerReadiness::QUEUE,
                        '--max-jobs' => 1, '--stop-when-empty' => true, '--sleep' => 0,
                        '--force' => true, '--timeout' => 1800, '--tries' => 1,
                    ]));
                    $history = (clone $query)->whereKey($operation->id)->first(['status', 'finished_at']);
                    $state = $history?->status;
                    $this->line('Operation '.$operation->id.' ended with status '.($state ?? 'unknown').'.');
                    if ($history?->finished_at === null || in_array($state, ['queued', 'running'], true)) {
                        $this->error('Terminal remediation history could not be verified. Keep traffic held and inspect operation history and recovery evidence before retrying.');
                        return self::FAILURE;
                    }
                    if ($exit === 0 && in_array($state, ['completed', 'no_action'], true)
                        && $queue->size(WorkerReadiness::QUEUE) === 0) {
                        $recovery->assertClear();
                        $this->info('Keep traffic held until the external health check passes.');
                        return self::SUCCESS;
                    }
                    $this->warn('Review the persisted operation and backup evidence before reopening traffic or approving another run.');
                    return self::FAILURE;
                } finally {
                    $lock->release();
                }
            });
        } catch (\Throwable) {
            $this->error('Production execution unavailable. Check the worker identity, health configuration, maintenance and operation history.');
            return self::FAILURE;
        }
    }
}
