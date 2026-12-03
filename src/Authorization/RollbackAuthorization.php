<?php

namespace Simplydigital\SecurityAuditor\Authorization;

use Illuminate\Support\Facades\Gate;

final class RollbackAuthorization
{
    public static function permitted(bool $enabled, bool $remediationAllowed, bool $rollbackGate, bool $production, bool $productionGate): bool
    {
        return $enabled && $remediationAllowed && $rollbackGate && (!$production || $productionGate);
    }

    public function allows($user): bool
    {
        if (!$user || config('security-auditor.rollback.enabled') !== true
            || !(new RemediationAuthorization())->allows($user)) {
            return false;
        }
        $gate = Gate::forUser($user);
        $production = app()->environment('production');
        return self::permitted(true, true, $gate->allows('run-security-rollback'), $production,
            $production && Gate::has('run-production-security-rollback')
                && $gate->allows('run-production-security-rollback'));
    }
}
