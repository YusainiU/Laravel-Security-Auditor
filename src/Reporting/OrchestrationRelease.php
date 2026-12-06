<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization;
use Simplydigital\SecurityAuditor\Models\Remediation;

final class OrchestrationRelease
{
    // Internal primitive only. Caller must retain the deployment lock and
    // persist review_required on any exception, including partial release.
    public function release(DeploymentLock $lock, HostQuiescence $host,
        OrchestrationRepository $repository, string $id, string $token,
        int $revision, string $remediationId, string $userId, string $digest): void
    {
        if (!app()->runningInConsole() || app()->environment('production')
            || config('security-auditor.orchestration.enabled') !== true
            || config('security-auditor.remediation.enabled') !== true
            || config('security-auditor.verification.enabled') !== true
            || !function_exists('posix_geteuid') || posix_geteuid() <= 0
            || config('app.maintenance.driver','file') !== 'file'
            || !app(RemediationAuthorization::class)->allows(auth()->guard()->getProvider()->retrieveById($userId))) {
            throw new \RuntimeException('Release environment unavailable.');
        }
        $record = Remediation::query()->useWritePdo()->whereKey($remediationId)
            ->where('user_id',$userId)->where('scanner','composer-orchestrated')->whereNull('source_backup_id')->firstOrFail();
        $verification = $record->verification;
        (new LiveRecoveryState(storage_path('app/security-auditor/live-recovery'),base_path()))->assertClear();
        $settled = app(OrchestrationQueueSettlement::class)->settled($remediationId,$userId);
        $path = storage_path('framework/down');
        if (!OrchestrationPolicy::mayReleaseMaintenance(
            $repository->ownsRelease($id,$token,$revision,$remediationId,$userId,$digest),
            app()->isDownForMaintenance() && MaintenanceIdentity::matches($path,$digest),
            $lock->held(DeploymentLock::path()), $host->held($id), true, $settled,
            ($verification['baseline']['status'] ?? null) === 'passed' && ($verification['after']['status'] ?? null) === 'passed',
            $record->status
        )) throw new \RuntimeException('Release prerequisites unavailable.');
        // Host exclusion must remain effective even after Laravel is online.
        if (!$host->held($id) || !$lock->held(DeploymentLock::path())
            || !MaintenanceIdentity::matches($path,$digest)) throw new \RuntimeException('Release ownership changed.');
        app()->maintenanceMode()->deactivate();
        clearstatcache(true);
        if (app()->isDownForMaintenance() || file_exists($path) || is_link($path)
            || !$host->held($id) || !$lock->held(DeploymentLock::path())) {
            throw new \RuntimeException('Maintenance deactivation uncertain.');
        }
        // Deliberately retain host exclusion. Final host release and durable
        // completion need an adapter-specific crash/reconciliation protocol.
    }
}
