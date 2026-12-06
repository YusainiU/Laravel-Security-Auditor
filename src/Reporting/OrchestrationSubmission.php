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
        $user = auth()->user();
        if (config('security-auditor.orchestration.enabled') !== true
            || !app(RemediationAuthorization::class)->allows($user)) {
            throw new \RuntimeException('Orchestration submission refused.');
        }
        $userId = (string) $user->getAuthIdentifier();
        $approval->assertFresh(time());
        $fingerprint = RemediateComposer::fingerprint();
        app(PreviewApproval::class)->consume($nonce, [
            $userId, $approval->fingerprint, $approval->scope, $approval->plan, $approval->expiresAt,
        ], $userId, $fingerprint);
        $id = (string) Str::uuid();
        $operation = (string) Str::uuid();
        // Both records must use the default application database connection.
        if ((new Remediation())->getConnection() !== DB::connection()) {
            throw new \RuntimeException('Submission database mismatch.');
        }
        Remediation::enqueue($id, $userId, 'composer-orchestrated', null, function () use ($id, $operation, $userId, $approval): void {
            app(OrchestrationRepository::class)->create($operation, $id, $userId, $approval);
        });
        return $id;
    }
}
