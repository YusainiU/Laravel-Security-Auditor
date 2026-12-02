<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\BackupInventory;
use Simplydigital\SecurityAuditor\Reporting\DeploymentLock;
use Simplydigital\SecurityAuditor\Reporting\WorkerPermissions;

final class BackupDeleteCommand extends Command
{
    protected $signature = 'security:backup-delete {id}';
    protected $description = 'Delete one complete backup set after confirmation';

    public function handle(): int
    {
        $id = $this->argument('id');
        $root = storage_path('app/security-auditor/backups');
        $lock = new DeploymentLock();
        try {
            $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
            if (!$uid || !WorkerPermissions::privateDirectory($root,$uid)
                || !is_string($id) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,95}$/D',$id)) throw new \RuntimeException('Unsafe backup selection');
            if (!$this->input->isInteractive() || !$this->confirm('Permanently delete backup '.$id.'? This cannot be undone.')) return 1;
            if (!$lock->acquire(DeploymentLock::path())) throw new \RuntimeException('Deployment lock occupied');
            $path = $root.'/'.$id;
            if (!WorkerPermissions::privateDirectory($path,$uid) || !(new BackupInventory())->inspect($root,$id)) throw new \RuntimeException('Backup missing or unsafe');
            if (Remediation::query()->whereIn('status',['queued','running','interrupted','recovery_failed'])->exists()) throw new \RuntimeException('Resolve pending or failed recovery jobs before deleting backups');
            $entries = [];
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                if ($entry->isLink() || !WorkerPermissions::safePath($entry->getPathname()) || (!$entry->isDir() && !$entry->isFile())) throw new \RuntimeException('Unsafe backup entry');
                $entries[] = [$entry->getPathname(),$entry->isDir()];
            }
            foreach ($entries as [$file,$directory]) {
                clearstatcache(true);
                if (!WorkerPermissions::safePath($file) || !($directory ? rmdir($file) : unlink($file))) throw new \RuntimeException('Deletion incomplete');
            }
            if (!rmdir($path)) throw new \RuntimeException('Deletion incomplete');
            $this->info('Backup deleted: '.$id);
            return 0;
        } catch (\Throwable $e) {
            $this->error('Backup deletion refused or incomplete. Check backup permissions, deployment lock and remediation history.');
            return 1;
        } finally {
            $lock->release();
        }
    }
}
