<?php

namespace Simplydigital\SecurityAuditor\Authorization;

use Illuminate\Support\Facades\Gate;

final class RemediationAuthorization
{
    public static function permitted(bool $enabled, bool $production, bool $optIn, bool $audit, bool $remediation, bool $productionGate): bool
    {
        return $enabled && $audit && $remediation && (!$production || ($optIn && $productionGate));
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
            \Simplydigital\SecurityAuditor\Reporting\ProductionRemediation::enabled(),
            $gate->allows('run-security-audit'),
            $gate->allows('run-security-remediation'),
            $production && Gate::has('run-production-security-remediation')
                && $gate->allows('run-production-security-remediation')
        );
    }
}
