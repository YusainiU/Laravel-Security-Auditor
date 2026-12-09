<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\{DeploymentLock, LiveRecoveryState, OrchestrationQueueSettlement, OrchestrationRepository, OrchestrationServiceIdentity};

final class OrchestrationLifecycleCheckCommand extends Command
{
    protected $signature = 'security:orchestration-lifecycle-check';
    protected $description = 'Check whether application recovery state and dedicated queues are settled for offline infrastructure maintenance';

    public function handle(): int
    {
        $lock = new DeploymentLock();
        try {
            if (!app()->runningInConsole() || app()->environment('production')
                || !OrchestrationServiceIdentity::allowed()
                || config('app.maintenance.driver', 'file') !== 'file'
                || !$lock->acquire(DeploymentLock::path())) {
                throw new \RuntimeException('Application prerequisites unavailable.');
            }

            $recovery = new LiveRecoveryState(storage_path('app/security-auditor/live-recovery'), base_path());
            $recovery->assertClear();
            $repository = app(OrchestrationRepository::class);
            $maintenance = storage_path('framework/down');
            if ($repository->nextRequest() !== null
                || !app(OrchestrationQueueSettlement::class)->settledForLifecycle()
                || !$lock->held(DeploymentLock::path())
                || app()->isDownForMaintenance() || file_exists($maintenance) || is_link($maintenance)) {
                throw new \RuntimeException('Application state requires review.');
            }
            $recovery->assertClear();

            $this->info('Application lifecycle evidence is settled.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Application lifecycle check refused. Review pending requests, maintenance, queues and recovery evidence.');
            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
