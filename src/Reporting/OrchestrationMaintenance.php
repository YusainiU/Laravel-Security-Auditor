<?php

namespace Simplydigital\SecurityAuditor\Reporting;

final class OrchestrationMaintenance
{
    // Caller must already have durably claimed the operation. Any exception
    // after preparation starts requires review; never automatically call up.
    public function prepare(
        DeploymentLock $lock,
        HostQuiescence $host,
        OrchestrationRepository $repository,
        string $id,
        string $token,
        int $revision
    ): bool {
        if (!app()->runningInConsole() || app()->environment('production')
            || config('security-auditor.orchestration.enabled') !== true
            || config('security-auditor.remediation.enabled') !== true
            || !function_exists('posix_geteuid') || posix_geteuid() <= 0
            || config('app.maintenance.driver', 'file') !== 'file'
            || !$lock->held(DeploymentLock::path()) || !$host->held($id)) {
            throw new \RuntimeException('Maintenance preparation prerequisites unavailable.');
        }
        $path = storage_path('framework/down');
        clearstatcache(true);
        if (app()->isDownForMaintenance() || file_exists($path) || is_link($path)) {
            // Existing maintenance is never adopted or automatically released.
            throw new \RuntimeException('Existing maintenance requires independent review.');
        }
        if (!WorkerPermissions::writablePath(dirname($path), true)) {
            throw new \RuntimeException('Maintenance directory unavailable.');
        }
        app()->maintenanceMode()->activate(['time' => time(), 'retry' => 60]);
        $digest = MaintenanceIdentity::capture($path);
        if (!app()->isDownForMaintenance() || !$lock->held(DeploymentLock::path())
            || !$host->held($id)
            || !$repository->recordMaintenance($id, $token, $revision, $digest)) {
            throw new \RuntimeException('Maintenance ownership uncertain; independent review required.');
        }
        return true;
    }
}
