<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Models\BackupVerification;

final class BackupVerificationService
{
    public function run(string $id,string $actor): array
    {
        $result = ['id'=>$id,'status'=>'unavailable','at'=>now()->toIso8601String(),'persisted'=>false];
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,95}$/D',$id)) return $result;
        $root = storage_path('app/security-auditor/backups');
        $lock = new DeploymentLock();
        try {
            if (!$lock->acquire(DeploymentLock::path())) {
                $result['status']='busy';
                return $result;
            }
            if (!WorkerPermissions::safePath($root.'/'.$id) || !is_readable($root.'/'.$id)) return $result;
            $inventory = new BackupInventory();
            $row = $inventory->inspect($root,$id);
            if (!$row) return $result;
            $status = 'manifest_failed';
            if ($row['status']==='verified') {
                $details = $inventory->storageDetails($root,$id);
                $status = 'snapshot_failed';
                if ($details['type']==='manifest only') $status='manifest_only';
                elseif ($details['snapshot_status']==='not checked') {
                    try {
                        (new DependencySnapshot())->verify($root.'/'.$id);
                        $status='verified';
                    } catch (\Throwable) { /* Failed or unavailable snapshot. */ }
                }
            }
            $result['status']=$status;
            $result['at']=now()->toIso8601String();
            BackupVerification::record($id,$status,$actor);
            $result['persisted']=true;
        } catch (\Throwable) {
            // Do not report a persisted result if storage or locking failed.
        } finally { $lock->release(); }
        return $result;
    }

    public static function label(string $status): string
    {
        return match($status) {
            'verified'=>'Manifests and dependency snapshot verified',
            'manifest_only'=>'Manifests verified — no dependency snapshot',
            'manifest_failed'=>'Manifest verification failed or unavailable',
            'snapshot_failed'=>'Snapshot verification failed or unavailable',
            'busy'=>'Busy — retry later',
            default=>'Unavailable',
        };
    }
}
