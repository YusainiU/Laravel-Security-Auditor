<?php

namespace Simplydigital\SecurityAuditor\Reporting;

/**
 * Pure policy for the future supervised coordinator.
 * Inputs must be established by trusted server-side checks, never HTTP fields.
 * This class does not acquire locks, change maintenance state or execute jobs.
 */
final class OrchestrationPolicy
{
    public static function mayPrepare(
        bool $enabled,
        bool $production,
        bool $console,
        bool $nonRoot,
        bool $authorized,
        bool $exclusiveOwnership,
        bool $recoveryClear,
        bool $quiescenceSupported
    ): bool {
        return $enabled && !$production && $console && $nonRoot
            && $authorized && $exclusiveOwnership && $recoveryClear
            && $quiescenceSupported;
    }

    public static function mayReleaseMaintenance(
        bool $ownedTransition,
        bool $maintenanceIdentityMatches,
        bool $exclusiveOwnership,
        bool $quiescenceHeld,
        bool $recoveryClear,
        bool $queueSettled,
        bool $verificationPassed,
        string $operationStatus
    ): bool {
        return $ownedTransition && $maintenanceIdentityMatches
            && $exclusiveOwnership && $quiescenceHeld && $recoveryClear
            && $queueSettled && $verificationPassed
            && $operationStatus === 'completed';
    }
}
