<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization;

final class OrchestrationExecutionGuard
{
    public function __construct(
        private DeploymentLock $lock,
        private HostQuiescence $host,
        private OrchestrationRepository $repository,
        private string $id,
        private string $token,
        private int $revision,
        private string $digest
    ) {}

    public function assertRuntimeDependencyAccess(string $remediationId, string $userId): void
    {
        $this->assertReady($remediationId, $userId);
        if (!$this->host instanceof LocalHostQuiescence || !$this->host->dependenciesReadable($this->id)) {
            throw new \RuntimeException('Runtime dependency access verification failed.');
        }
        $this->assertReady($remediationId, $userId);
    }

    public function assertReady(string $remediationId, string $userId): void
    {
        if (!app()->runningInConsole() || app()->environment('production')
            || config('security-auditor.orchestration.enabled') !== true
            || !function_exists('posix_geteuid') || posix_geteuid() <= 0
            || !$this->lock->held(DeploymentLock::path())
            || !$this->repository->ownsExecution($this->id, $this->token, $this->revision, $remediationId, $userId, $this->digest)
            || !$this->host->held($this->id)
            || config('app.maintenance.driver', 'file') !== 'file'
            || !app()->isDownForMaintenance()
            || !MaintenanceIdentity::matches(storage_path('framework/down'), $this->digest)
            || !app(RemediationAuthorization::class)->allows(auth()->guard()->getProvider()->retrieveById($userId))) {
            throw new \RuntimeException('Orchestration execution prerequisites unavailable.');
        }
    }
}
