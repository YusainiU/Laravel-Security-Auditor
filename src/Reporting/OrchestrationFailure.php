<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class OrchestrationFailure
{
    // Never release host protection or clear an unresolved active slot.
    public static function retain(OrchestrationRepository $repository, string $id, string $token, int $revision, string $state): string
    {
        try {
            $repository->transition($id, $token, $revision, $state, 'review_required');
        } catch (\Throwable) {
            // A stale revision or unavailable database requires independent review.
        }
        return 'review_required';
    }
}
