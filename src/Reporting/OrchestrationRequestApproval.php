<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class OrchestrationRequestApproval
{
    public static function validate(mixed $payload, int $now, callable $fingerprint, callable $authorized): ?ApprovedOrchestrationPayload
    {
        if (!is_string($payload)) return null;
        try {
            $approval = ApprovedOrchestrationPayload::decode($payload);
            $approval->assertFresh($now);
        } catch (\InvalidArgumentException|\JsonException|\RuntimeException) {
            return null;
        }
        // Infrastructure exceptions deliberately propagate for independent review.
        $current = $fingerprint();
        if (!is_string($current) || !hash_equals($approval->fingerprint, $current)
            || $authorized() !== true) return null;
        return $approval;
    }
}
