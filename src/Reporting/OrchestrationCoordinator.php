<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization;
use Simplydigital\SecurityAuditor\Jobs\RemediateComposer;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;

final class OrchestrationCoordinator
{
    // Deliberately not exposed as a command until submission and host integration
    // are verified. All claimed outcomes remain offline for independent review.
    public function runOne(): string
    {
        $preflight = app(OrchestrationPreflight::class)->inspect();
        if ($preflight !== 'preflight_passed') return $preflight;
        $lock = new DeploymentLock();
        $token = null;
        $revision = 0;
        $state = 'requested';
        try {
            if (!$lock->acquire(DeploymentLock::path())) return 'deployment_busy';
            $repository = app(OrchestrationRepository::class);
            $host = app(HostQuiescence::class);
            $request = $repository->nextRequest();
            if ($request === null) return 'no_request';
            $refuse = fn () => $repository->refuseRequested($request) ? 'request_refused' : 'review_required';
            if (!is_string($request->approved_payload)) return $refuse();
            try {
                $approval = ApprovedOrchestrationPayload::decode($request->approved_payload);
                $approval->assertFresh(time());
            } catch (\InvalidArgumentException|\JsonException|\RuntimeException) {
                return $refuse();
            }
            $record = Remediation::query()->whereKey($request->remediation_id)
                ->where('user_id', $request->user_id)->where('scanner', 'composer-orchestrated')
                ->where('status', 'queued')->first();
            if (!$record || $record->source_backup_id !== null
                || !hash_equals($approval->fingerprint, RemediateComposer::fingerprint())
                || !app(RemediationAuthorization::class)->allows(auth()->guard()->getProvider()->retrieveById($request->user_id))) {
                return $refuse();
            }
            $token = $repository->claim($request->id);
            if ($token === null) return 'claim_unavailable';
            $revision = 1;
            $state = 'preparing';
            $host->acquire($request->id);
            $approval->assertFresh(time());
            if (!app(RemediationAuthorization::class)->allows(auth()->guard()->getProvider()->retrieveById($request->user_id))) {
                throw new \RuntimeException('Authorization unavailable.');
            }
            (new LiveRecoveryState(storage_path('app/security-auditor/live-recovery'), base_path()))->assertClear();
            app(OrchestrationMaintenance::class)->prepare($lock, $host, $repository, $request->id, $token, $revision);
            $revision++;
            $digest = MaintenanceIdentity::capture(storage_path('framework/down'));
            $advance = function (string $next) use ($repository, $request, $token, &$revision, &$state): void {
                if (!$repository->transition($request->id, $token, $revision, $state, $next)) {
                    throw new \RuntimeException('Orchestration ownership uncertain.');
                }
                $revision++;
                $state = $next;
            };
            $advance('quiesced');
            $approval->assertFresh(time());
            $advance('executing');
            $guard = new OrchestrationExecutionGuard($lock, $host, $repository, $request->id, $token, $revision, $digest);
            (new RemediateComposer($request->remediation_id, $request->user_id, $approval->fingerprint, $approval->scope, $approval->plan))
                ->executeOrchestrated(app(DependencyScanner::class), $guard);
            $guard->assertReady($request->remediation_id, $request->user_id);
            $advance('verifying');
            $record = Remediation::query()->findOrFail($request->remediation_id);
            if ($record->status !== 'completed') throw new \RuntimeException('Remediation requires review.');
            (new LiveRecoveryState(storage_path('app/security-auditor/live-recovery'), base_path()))->assertClear();
            $advance('review_required');
            return 'completed_offline_review';
        } catch (\Throwable) {
            if ($token !== null) {
                try { $repository->transition($request->id, $token, $revision, $state, 'review_required'); }
                catch (\Throwable) { /* Retain unresolved durable claim. */ }
            }
            return 'review_required';
        } finally {
            // Host protection is intentionally retained, including on failure.
            $lock->release();
        }
    }
}
