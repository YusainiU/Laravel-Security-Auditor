<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Support\Facades\DB;

final class OrchestrationServiceObservation
{
    // Called only inside the coordinator's existing exclusive lock.
    public function publish(DeploymentLock $lock, string $result): bool
    {
        try {
            if (!app()->runningInConsole() || app()->environment('production')
                || !function_exists('posix_geteuid') || posix_geteuid() <= 0
                || config('security-auditor.orchestration.enabled') !== true
                || config('security-auditor.remediation.enabled') !== true
                || !OrchestrationServiceIdentity::allowed()
                || !$lock->held(DeploymentLock::path())) return false;
            if (!in_array($result,['no_request','completed','review_required','request_refused','claim_unavailable'],true)) return false;
            DB::table('security_auditor_service_observations')->upsert(
                [['id'=>1,'observed_at'=>time(),'result'=>$result]], ['id'], ['observed_at','result']
            );
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
