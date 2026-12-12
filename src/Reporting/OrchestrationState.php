<?php

namespace Simplydigital\SecurityAuditor\Reporting;

/**
 * Lifecycle contract for a future durable coordinator.
 * Persistence must use atomic compare-and-set transitions under exclusive ownership.
 * No transition by itself authorizes dependency mutation or maintenance release.
 */
final class OrchestrationState
{
    private const TRANSITIONS = [
        'requested' => ['preparing', 'refused', 'review_required'],
        'preparing' => ['quiesced', 'refused', 'review_required'],
        'quiesced' => ['executing', 'review_required'],
        'executing' => ['verifying', 'review_required'],
        'verifying' => ['release_pending', 'review_required'],
        'release_pending' => ['completed', 'review_required'],
        'completed' => [],
        'refused' => [],
        'review_required' => [],
        'retired' => [],
    ];

    public static function allows(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public static function assertTransition(string $from, string $to): void
    {
        if (!self::allows($from, $to)) {
            throw new \LogicException('Invalid orchestration lifecycle transition.');
        }
    }

    public static function requiresIndependentReview(string $state): bool
    {
        // On restart, only untouched requests and terminal outcomes are
        // exempt from interruption review. Unknown states fail closed.
        return !in_array($state, ['requested', 'completed', 'refused'], true);
    }
}
