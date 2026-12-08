<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization;
use Simplydigital\SecurityAuditor\Jobs\RemediateComposer;
use Simplydigital\SecurityAuditor\Models\Remediation;

final class OrchestrationSubmission
{
    public function submit(?string $nonce, ApprovedOrchestrationPayload $approval): string
    {
        $stage = 'authorization';
        try {
            $user = auth()->user();
            if (config('security-auditor.orchestration.enabled') !== true
                || !app(RemediationAuthorization::class)->allows($user)) {
                throw new \RuntimeException('Orchestration submission refused.');
            }
            $userId = (string) $user->getAuthIdentifier();
            $stage = 'approval_freshness';
            $approval->assertFresh(time());
            $stage = 'preview_fingerprint';
            $fingerprint = RemediateComposer::fingerprint();
            $stage = 'preview_consumption';
            app(PreviewApproval::class)->consume($nonce, [
                $userId, $approval->fingerprint, $approval->scope, $approval->plan, $approval->expiresAt,
            ], $userId, $fingerprint);
            $stage = 'database_connection';
            $id = (string) Str::uuid();
            $operation = (string) Str::uuid();
            // Both records must use the default application database connection.
            if ((new Remediation())->getConnection() !== DB::connection()) {
                throw new \RuntimeException('Submission database mismatch.');
            }
            $stage = 'history_registration';
            Remediation::enqueue($id, $userId, 'composer-orchestrated', null, function () use ($id, $operation, $userId, $approval, &$stage): void {
                $stage = 'orchestration_registration';
                app(OrchestrationRepository::class)->create($operation, $id, $userId, $approval);
            });
            return $id;
        } catch (\Throwable $e) {
            // Fixed stage codes only: never log SQL, credentials or exception messages.
            try {
                \Illuminate\Support\Facades\Log::warning('Security Auditor submission failed', ['stage' => $stage]);
            } catch (\Throwable) {
                // Logging failure must not change the submission outcome.
            }
            throw new \RuntimeException('Orchestration submission failed at '.$stage.'.');
        }
    }
}
