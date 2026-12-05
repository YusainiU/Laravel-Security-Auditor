<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\{BackupFailure,DependencySnapshot,DeploymentLock,WorkerPermissions};

final class BackupCheckCommand extends Command
{
    protected $signature = 'security:backup-check';
    protected $description = 'Inspect dependency snapshot compatibility without creating a backup';

    public function handle(): int
    {
        $lock = new DeploymentLock();
        try {
            $root = storage_path('app/security-auditor/backups');
            $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
            if (!$uid || !WorkerPermissions::privateDirectory($root,$uid)) throw new \RuntimeException('Unsafe backup directory');
            if (!$lock->acquire(DeploymentLock::path())) throw new \RuntimeException('Deployment lock occupied');
            foreach (['composer.json','composer.lock'] as $name) {
                $file = base_path($name);
                if (!WorkerPermissions::safePath($file) || !is_file($file) || filesize($file)>33554432) throw new \RuntimeException('Unsafe Composer manifest');
                $data = json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
                if (!is_array($data) || ($name === 'composer.lock' && !is_array($data['packages'] ?? null))) throw new \RuntimeException('Invalid Composer manifest');
            }
            (new DependencySnapshot())->preflight(base_path('vendor'),$root);
            $this->info('Dependency backup compatibility checks passed. No backup created.');
            return 0;
        } catch (\Throwable $e) {
            $this->error(BackupFailure::message($e));
            return 1;
        } finally {
            $lock->release();
        }
    }
}
