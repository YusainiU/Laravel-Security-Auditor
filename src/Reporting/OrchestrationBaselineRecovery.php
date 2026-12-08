<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Jobs\RemediateComposer;

final class OrchestrationBaselineRecovery
{
    public function release(DeploymentLock $lock, ConfirmableHostQuiescence $host,
        OrchestrationRepository $repository, object $request, string $token,
        int $revision, string $digest, ApprovedOrchestrationPayload $approval): string
    {
        $id = $request->id;
        try {
            $path = storage_path('framework/down');
            $backup = storage_path('app/security-auditor/backups/'.$request->remediation_id);
            $ready = fn () => OrchestrationServiceIdentity::allowed()
                && app()->runningInConsole() && !app()->environment('production')
                && config('app.maintenance.driver','file') === 'file'
                && $lock->held(DeploymentLock::path()) && $host->held($id)
                && $repository->ownsRelease($id,$token,$revision,$request->remediation_id,$request->user_id,$digest)
                && hash_equals($approval->fingerprint,RemediateComposer::fingerprint())
                && !file_exists($backup) && !is_link($backup)
                && (new OrchestrationQueueSettlement())->settled($request->remediation_id,$request->user_id,'stopped');
            (new LiveRecoveryState(storage_path('app/security-auditor/live-recovery'),base_path()))->assertClear();
            if (!$ready() || !app()->isDownForMaintenance() || !MaintenanceIdentity::matches($path,$digest)) {
                throw new \RuntimeException('Baseline recovery evidence unavailable.');
            }
            if (!$repository->recordHostReleaseIntent($id,$token,$revision)) {
                throw new \RuntimeException('Release intent unavailable.');
            }
            $revision++;
            if (!$lock->held(DeploymentLock::path()) || !$host->held($id)
                || !MaintenanceIdentity::matches($path,$digest)) {
                throw new \RuntimeException('Maintenance ownership lost.');
            }
            app()->maintenanceMode()->deactivate();
            clearstatcache(true);
            if (app()->isDownForMaintenance() || file_exists($path) || is_link($path)) {
                throw new \RuntimeException('Maintenance release uncertain.');
            }
            $host->release($id);
            if (!$host->released($id) || $host->held($id) || !$lock->held(DeploymentLock::path())) {
                throw new \RuntimeException('Host release uncertain.');
            }
            // Retain failed history; use the same independent reconciliation path.
            if (!$repository->transition($id,$token,$revision,'release_pending','review_required')) {
                throw new \RuntimeException('Review transition unavailable.');
            }
            $revision++;
            return $repository->reconcileStoppedRelease($lock,$host,$id,$revision)
                ? 'request_refused' : 'review_required';
        } catch (\Throwable) {
            return OrchestrationFailure::retain($repository,$id,$token,$revision,'release_pending');
        }
    }
}
