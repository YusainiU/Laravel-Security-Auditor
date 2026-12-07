<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization;

final class OrchestrationHostFinalization
{
    // Internal only: invoke immediately after successful OrchestrationRelease,
    // under the same deployment lock and host exclusion.
    public function finish(DeploymentLock $lock, ConfirmableHostQuiescence $host,
        OrchestrationRepository $repository, string $id, string $token,
        int $revision, string $remediationId, string $userId, string $digest): string
    {
        try {
            $ready = static function () use ($lock,$id,$host,$userId): bool {
                clearstatcache(true);
                $path = storage_path('framework/down');
                return app()->runningInConsole() && !app()->environment('production')
                    && function_exists('posix_geteuid') && posix_geteuid() > 0
                    && config('security-auditor.orchestration.enabled') === true
                    && config('security-auditor.remediation.enabled') === true
                    && config('app.maintenance.driver','file') === 'file'
                    && $lock->held(DeploymentLock::path()) && $host->held($id)
                    && !app()->isDownForMaintenance() && !file_exists($path) && !is_link($path)
                    && app(RemediationAuthorization::class)->allows(auth()->guard()->getProvider()->retrieveById($userId));
            };
            if (!$ready() || $host->released($id) || !$repository->ownsRelease($id,$token,$revision,$remediationId,$userId,$digest)) {
                throw new \RuntimeException('Host release prerequisites unavailable.');
            }
            (new LiveRecoveryState(storage_path('app/security-auditor/live-recovery'),base_path()))->assertClear();
            if (!app(OrchestrationQueueSettlement::class)->settled($remediationId,$userId)
                || !$repository->recordHostReleaseIntent($id,$token,$revision)) {
                throw new \RuntimeException('Host release intent unavailable.');
            }
            $revision++;
            if (!$ready() || !$repository->ownsRelease($id,$token,$revision,$remediationId,$userId,$digest)) {
                throw new \RuntimeException('Host release ownership changed.');
            }
            $host->release($id);
            if (!$host->released($id) || $host->held($id) || !$lock->held(DeploymentLock::path())
                || !$repository->confirmHostRelease($id,$token,$revision)) {
                throw new \RuntimeException('Host release confirmation unavailable.');
            }
            return 'completed';
        } catch (\Throwable) {
            return OrchestrationFailure::retain($repository,$id,$token,$revision,'release_pending');
        }
    }
}
