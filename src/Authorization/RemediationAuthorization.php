<?php

namespace Simplydigital\SecurityAuditor\Authorization;

use Illuminate\Support\Facades\Gate;

final class RemediationAuthorization
{
    public static function permitted(bool $enabled, bool $production, bool $optIn, bool $audit, bool $remediation, bool $productionGate): bool
    {
        if (!$enabled || !$audit || !$remediation) {
            return false;
        }
        if (!$production) {
            return true;
        }
        if (!$optIn || !$productionGate) {
            return false;
        }
        // Deliberate release restriction: no configuration can lift this
        // until production execution and recovery safeguards are implemented.
        return false;
    }

    public function allows($user): bool
    {
        if (!$user) {
            return false;
        }
        $gate = Gate::forUser($user);
        $production = app()->environment('production');
        return self::permitted(
            config('security-auditor.remediation.enabled') === true,
            $production,
            config('security-auditor.remediation.allow_production', false) === true,
            $gate->allows('run-security-audit'),
            $gate->allows('run-security-remediation'),
            $production && Gate::has('run-production-security-remediation')
                && $gate->allows('run-production-security-remediation')
        );
    }
}
