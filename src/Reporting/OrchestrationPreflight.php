<?php

namespace Simplydigital\SecurityAuditor\Reporting;

final class OrchestrationPreflight
{
    public function inspect(): string
    {
        if (config('security-auditor.orchestration.enabled') !== true
            || config('security-auditor.remediation.enabled') !== true) {
            return 'disabled';
        }
        if (!app()->runningInConsole() || app()->environment('production')
            || !function_exists('posix_geteuid') || posix_geteuid() <= 0) {
            return 'environment_refused';
        }
        if (!OrchestrationServiceIdentity::allowed()) return 'identity_refused';
        try {
            app(ApplicationVerification::class)->preflight();
        } catch (\Throwable) {
            return 'verification_preflight_failed';
        }
        $lock = new DeploymentLock();
        try {
            if (!app()->bound(HostQuiescence::class)) {
                return 'quiescence_unsupported';
            }
            $host = app(HostQuiescence::class);
            if (!$host instanceof ConfirmableHostQuiescence || !$host->supported()) {
                return 'quiescence_unsupported';
            }
            if (!$lock->acquire(DeploymentLock::path())) {
                return 'deployment_busy';
            }
            (new LiveRecoveryState(storage_path('app/security-auditor/live-recovery'), base_path()))->assertClear();
            if (in_array(false, (new WorkerPermissions())->inspect(), true)) {
                return 'permissions_failed';
            }
            return 'preflight_passed';
        } catch (\Throwable) {
            return 'preflight_unavailable';
        } finally {
            $lock->release();
        }
    }
}
