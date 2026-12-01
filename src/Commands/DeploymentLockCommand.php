<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\DeploymentLock;

final class DeploymentLockCommand extends Command
{
    protected $signature = 'security:deployment-lock';
    protected $description = 'Inspect shared deployment lock availability';

    public function handle(): int
    {
        $lock = new DeploymentLock();
        try {
            if (!$lock->acquire(DeploymentLock::path())) {
                $this->warn('Deployment lock occupied.');
                return 1;
            }
            $this->info('Deployment lock available (point-in-time check).');
            return 0;
        } catch (\Throwable) {
            $this->error('Deployment lock missing, unsafe or inaccessible.');
            return 2;
        } finally {
            $lock->release();
        }
    }
}
