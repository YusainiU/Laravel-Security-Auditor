<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Models\Remediation;

final class RetentionPreview
{
    public function run(RetentionPolicy $policy): array
    {
        $root = storage_path('app/security-auditor/backups');
        $lock = new DeploymentLock();
        try {
            $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
            if (!$uid || !WorkerPermissions::privateDirectory($root,$uid)) throw new \RuntimeException('Backup inventory unavailable');
            if (!$lock->acquire(DeploymentLock::path())) throw new \RuntimeException('Deployment lock occupied');
            if (Remediation::query()->whereIn('status',['queued','running','interrupted','recovery_failed'])->exists()) throw new \RuntimeException('Pending or unresolved recovery');
            $inventory = new BackupInventory();
            $rows = [];
            foreach ($inventory->ids($root) as $id) {
                if (!WorkerPermissions::privateDirectory($root.'/'.$id,$uid)) throw new \RuntimeException('Unsafe backup permissions');
                $row = $inventory->inspect($root,$id);
                $details = $inventory->storageDetails($root,$id);
                if (!$row || !is_int($details['total_bytes']) || !is_int($row['modified'])) throw new \RuntimeException('Incomplete inventory');
                $verified = false;
                if ($row['status'] === 'verified' && $details['snapshot_status'] === 'not checked') {
                    try { (new DependencySnapshot())->verify($root.'/'.$id); $verified = true; }
                    catch (\Throwable) { /* Not a verified recovery point. */ }
                }
                $rows[] = ['id'=>$id,'modified'=>$row['modified'],'bytes'=>$details['total_bytes'],'verified'=>$verified];
            }
            return (new RetentionPlanner())->plan($rows,$policy,time());
        } finally { $lock->release(); }
    }
}
