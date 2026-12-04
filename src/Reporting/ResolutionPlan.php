<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class ResolutionPlan
{
    public static function fingerprint(array $changes): string
    {
        ksort($changes, SORT_STRING);
        foreach ($changes as &$change) {
            $change = ['before'=>$change['before'], 'after'=>$change['after']];
        }
        unset($change);
        return hash('sha256', json_encode($changes, JSON_THROW_ON_ERROR));
    }

    public static function assertMatches(string $expected, array $before, array $after): void
    {
        if (!hash_equals($expected, self::fingerprint(RemediationSnapshot::changes($before,$after)))) {
            throw new \RuntimeException('Resolved package versions differ from approved plan');
        }
    }
}
