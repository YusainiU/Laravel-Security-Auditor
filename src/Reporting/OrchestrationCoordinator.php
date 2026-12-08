<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization;
use Simplydigital\SecurityAuditor\Jobs\RemediateComposer;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;

final class OrchestrationCoordinator
{
    // Experimental single-request execution. Unsupported adapters refuse before claiming.
    public function runOne(?OrchestrationShutdown $shutdown = null): string
    {
        if ($shutdown?->requested()) return 'shutdown_requested';
        if (!OrchestrationServiceIdentity::allowed()) return 'identity_refused';
        // Report unresolved operations before probing host readiness. The
        // authoritative request check remains under the deployment lock.
        try {
            if (app(OrchestrationRepository::class)->hasUnresolvedOperation()) return 'review_required';
        } catch (\Throwable) {
            return 'review_required';
        }
        $preflight = app(OrchestrationPreflight::class)->inspect();
        if ($preflight !== 'preflight_passed') return $preflight;
        $lock = new DeploymentLock();
        $token = null;
        $revision = 0;
        $state = 'requested';
        $observe = static function (string $result) use ($lock): string {
            // Reporting failure cannot change the execution outcome.
            try { (new OrchestrationServiceObservation())->publish($lock,$result); } catch (\Throwable) {}
            return $result;
        };
        try {
            if (!$lock->acquire(DeploymentLock::path())) return 'deployment_busy';
            $repository = app(OrchestrationRepository::class);
            if ($repository->hasUnresolvedOperation()) return $observe('review_required');
            $host = app(HostQuiescence::class);
            if (!$host instanceof ConfirmableHostQuiescence || !$host->supported()) return 'quiescence_unsupported';
            $request = $repository->nextRequest();
            if ($request === null) return $observe('no_request');
            $refuse = fn () => $observe($repository->refuseRequested($request) ? 'request_refused' : 'review_required');
            $approval = OrchestrationRequestApproval::validate(
                $request->approved_payload, time(),
                fn () => RemediateComposer::fingerprint(),
                fn () => app(RemediationAuthorization::class)->allows(auth()->guard()->getProvider()->retrieveById($request->user_id))
            );
            if ($approval === null) return $refuse();
            $record = Remediation::query()->useWritePdo()->whereKey($request->remediation_id)
                ->where('user_id', $request->user_id)->where('scanner', 'composer-orchestrated')
                ->where('status', 'queued')->first();
            if (!$record || $record->source_backup_id !== null) return $refuse();
            if ($shutdown?->requested()) return 'shutdown_requested';
            $token = $repository->claim($request->id);
            if ($token === null) return $observe('claim_unavailable');
            $revision = 1;
            $state = 'preparing';
            $shutdown?->assertRunning();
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
            $shutdown?->assertRunning();
            $advance('executing');
            $guard = new OrchestrationExecutionGuard($lock, $host, $repository, $request->id, $token, $revision, $digest);
            (new RemediateComposer($request->remediation_id, $request->user_id, $approval->fingerprint, $approval->scope, $approval->plan))
                ->executeOrchestrated(app(DependencyScanner::class), $guard);
            $shutdown?->assertRunning();
            $guard->assertReady($request->remediation_id, $request->user_id);
            $advance('verifying');
            $record = Remediation::query()->useWritePdo()->findOrFail($request->remediation_id);
            if ($record->status === 'stopped'
                && $record->message === 'Baseline application verification failed; no dependency changes applied.'
                && $record->backup_id === null && $record->source_backup_id === null
                && $record->package_changes === null && $record->after_count === null) {
                $advance('release_pending');
                return $observe((new OrchestrationBaselineRecovery())->release(
                    $lock, $host, $repository, $request, $token, $revision, $digest, $approval));
            }
            if ($record->status !== 'completed') throw new \RuntimeException('Remediation requires review.');
            (new LiveRecoveryState(storage_path('app/security-auditor/live-recovery'), base_path()))->assertClear();
            $shutdown?->assertRunning();
            $advance('release_pending');
            app(OrchestrationRelease::class)->release($lock, $host, $repository, $request->id, $token, $revision, $request->remediation_id, $request->user_id, $digest);
            return $observe(app(OrchestrationHostFinalization::class)->finish($lock, $host, $repository, $request->id, $token, $revision, $request->remediation_id, $request->user_id, $digest));
        } catch (\Throwable) {
            if ($token !== null) {
                return $observe(OrchestrationFailure::retain($repository, $request->id, $token, $revision, $state));
            }
            return $observe('review_required');
        } finally {
            // Never release host protection from a finally block.
            $lock->release();
        }
    }
}
