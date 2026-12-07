<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class OrchestrationServiceIdentity
{
    public static function matches(mixed $configured, mixed $effective): bool
    {
        if (is_string($configured)) {
            if (!preg_match('/^[1-9][0-9]{0,9}$/D',$configured)) return false;
            $configured = filter_var($configured,FILTER_VALIDATE_INT);
        }
        return is_int($configured) && $configured > 0 && $configured < 4294967295
            && is_int($effective) && $effective === $configured;
    }

    public static function allowed(): bool
    {
        try {
            return function_exists('posix_geteuid')
                && self::matches(config('security-auditor.orchestration.service_uid'),posix_geteuid());
        } catch (\Throwable) {
            return false;
        }
    }
}
