<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Models\Remediation;
use Illuminate\Support\Facades\Log;

final class BackupDeletion
{
    public function delete(string $id, string $actor, bool $override = false): string
    {
        $root = storage_path('app/security-auditor/backups');
        $lock = new DeploymentLock();
        $started = false;
        try {
            $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
            if (!$uid || !WorkerPermissions::privateDirectory($root,$uid)
                || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,95}$/D',$id)) return 'Unsafe backup selection or permissions.';
            if (!$lock->acquire(DeploymentLock::path())) return 'Deployment lock occupied.';
            $path = $root.'/'.$id;
            $inventory = new BackupInventory();
            if (!WorkerPermissions::privateDirectory($path,$uid) || !$inventory->inspect($root,$id)) return 'Backup missing or unsafe.';
            if (Remediation::query()->whereIn('status',['queued','running','interrupted','recovery_failed'])->exists()) return 'Resolve pending or failed recovery jobs before deleting backups.';
            $remaining = false;
            foreach ($inventory->ids($root) as $other) {
                if ($other === $id || !WorkerPermissions::privateDirectory($root.'/'.$other,$uid)) continue;
                try {
                    if (($inventory->inspect($root,$other)['status'] ?? null) !== 'verified') continue;
                    (new DependencySnapshot())->verify($root.'/'.$other);
                    $remaining = true;
                    break;
                } catch (\Throwable) { continue; }
            }
            if (!$remaining && !$override) return 'Protected: no other verified full dependency backup remains.';
            $entries = [];
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                if ($entry->isLink() || !WorkerPermissions::safePath($entry->getPathname()) || (!$entry->isDir() && !$entry->isFile())) return 'Unsafe backup entry.';
                $entries[] = [$entry->getPathname(),$entry->isDir()];
            }
            if (Remediation::query()->whereIn('status',['queued','running','interrupted','recovery_failed'])->exists()) return 'Resolve pending or failed recovery jobs before deleting backups.';
            Log::notice('Security auditor backup deletion started',['backup_id'=>$id,'actor'=>$actor]);
            if (!$remaining) Log::warning('Security auditor last recovery backup deletion authorized',['backup_id'=>$id,'actor'=>$actor]);
            $started = true;
            foreach ($entries as [$file,$directory]) {
                clearstatcache(true);
                if (!WorkerPermissions::safePath($file) || !($directory ? rmdir($file) : unlink($file))) throw new \RuntimeException('Deletion incomplete');
            }
            if (!rmdir($path)) throw new \RuntimeException('Deletion incomplete');
            Log::notice('Security auditor backup deleted',['backup_id'=>$id,'actor'=>$actor]);
            return 'Backup deleted: '.$id;
        } catch (\Throwable) {
            if ($started) {
                try { Log::warning('Security auditor backup deletion incomplete or logging failed',['backup_id'=>$id,'actor'=>$actor]); } catch (\Throwable) {}
            }
            return 'Backup deletion refused or incomplete. Inspect inventory and logs.';
        } finally {
            $lock->release();
        }
    }
}
