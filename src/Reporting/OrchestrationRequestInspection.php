<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization;
use Simplydigital\SecurityAuditor\Models\Remediation;

final class OrchestrationRequestInspection
{
    // Diagnostic only. Never claims a request or grants execution authority.
    public function inspect(): string
    {
        $preflight = app(OrchestrationPreflight::class)->inspect();
        if ($preflight !== 'preflight_passed') return $preflight;

        $lock = new DeploymentLock();
        try {
            if (!$lock->acquire(DeploymentLock::path())) return 'deployment_busy';
            $request = app(OrchestrationRepository::class)->nextRequest();
            if ($request === null) return 'no_request';
            $record = Remediation::query()->whereKey($request->remediation_id)
                ->where('user_id', $request->user_id)->where('scanner', 'composer-orchestrated')
                ->where('status', 'queued')->first();
            if (!$record || $record->source_backup_id !== null || (int) $request->revision !== 0) {
                return 'request_invalid';
            }
            $user = auth()->guard()->getProvider()->retrieveById($request->user_id);
            if (!app(RemediationAuthorization::class)->allows($user)) return 'authorization_refused';
            return 'request_inspected';
        } catch (\Throwable) {
            return 'request_inspection_unavailable';
        } finally {
            $lock->release();
        }
    }
}
