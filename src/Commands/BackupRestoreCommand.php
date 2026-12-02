<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\{DependencySnapshot,DeploymentLock,WorkerPermissions};

final class BackupRestoreCommand extends Command
{
    protected $signature = 'security:backup-restore {id} {--stage-only : Reconstruct into private staging storage without changing live dependencies}';
    protected $description = 'Prepare a verified offline dependency recovery tree';

    public function handle(): int
    {
        if (!$this->option('stage-only') || app()->environment('production')) {
            $this->error('Only explicit --stage-only recovery outside production is supported.');
            return 1;
        }
        $id = (string)$this->argument('id');
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,95}$/D',$id)) {
            $this->error('Invalid backup identifier.');
            return 1;
        }
        $lock = new DeploymentLock();
        $destination = null;
        try {
            $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
            $parent = storage_path('app/security-auditor');
            $backups = $parent.'/backups';
            $root = $parent.'/restore-staging';
            if (!$uid || !WorkerPermissions::safePath($parent) || !WorkerPermissions::privateDirectory($backups,$uid)
                || !WorkerPermissions::privateDirectory($backups.'/'.$id,$uid)) throw new \RuntimeException('Unsafe backup storage');
            if (!$lock->acquire(DeploymentLock::path())) {
                $this->error('Deployment lock occupied.');
                return 1;
            }
            if (!file_exists($root) && !is_link($root) && !mkdir($root,0700)) throw new \RuntimeException('Cannot create staging root');
            if (!WorkerPermissions::privateDirectory($root,$uid)) throw new \RuntimeException('Unsafe staging root');
            $destination = $root.'/restore-'.bin2hex(random_bytes(16));
            (new DependencySnapshot())->stage($backups.'/'.$id,$destination);
            $this->info('Offline staging verified.');
            $this->line('Source backup: '.$id);
            $this->line('Staging directory: '.$destination);
            $this->info('Live dependency files unchanged. Do not execute staged code or move it into the application.');
            return 0;
        } catch (\Throwable) {
            $this->error('Offline staging failed. Inspect backup integrity, permissions and available disk space.');
            if ($destination !== null && is_dir($destination)) $this->warn('Incomplete staging directory retained: '.$destination);
            return 1;
        } finally { $lock->release(); }
    }
}
