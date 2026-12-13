<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\{DeploymentLock, LiveRecoveryState, OrchestrationRepository};

final class DeploymentLockCommand extends Command
{
    protected $signature = 'security:deployment-lock {--check-admission : Also check for pending work, maintenance and recovery holds}';
    protected $description = 'Inspect shared deployment lock availability';

    public function handle(): int
    {
        $lock = new DeploymentLock();
        try {
            if (!$lock->acquire(DeploymentLock::path())) {
                $this->warn('Deployment lock occupied.');
                return 1;
            }
            if ($this->option('check-admission')) {
                (new LiveRecoveryState(storage_path('app/security-auditor/live-recovery'), base_path()))->assertClear();
                if (app()->isDownForMaintenance() || Remediation::hasBlockingHistory()
                    || (new OrchestrationRepository())->nextRequest() !== null
                    || !$lock->held(DeploymentLock::path())) {
                    $this->warn('Deployment preflight blocked.');
                    return 1;
                }
                $this->line('auditor-preflight-clear-v1');
                return 0;
            }
            $this->info('Deployment lock available (point-in-time check).');
            return 0;
        } catch (\Throwable) {
            $this->error('Deployment lock or recovery state unavailable or unresolved.');
            return 2;
        } finally {
            $lock->release();
        }
    }
}
