<?php

namespace Simplydigital\SecurityAuditor\Authorization;

use Illuminate\Support\Facades\Gate;

final class RollbackAuthorization
{
    public function allows($user): bool
    {
        if (!$user || config('security-auditor.rollback.enabled') !== true
            || !(new RemediationAuthorization())->allows($user)) {
            return false;
        }
        $gate = Gate::forUser($user);
        return $gate->allows('run-security-rollback')
            && (!app()->environment('production')
                || (Gate::has('run-production-security-rollback')
                    && $gate->allows('run-production-security-rollback')));
    }
}
