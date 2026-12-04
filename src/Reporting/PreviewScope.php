<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class PreviewScope
{
    public static function packages(array $findings): array
    {
        $packages = array_values(array_filter(array_keys($findings), static fn ($p) =>
            is_string($p) && preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $p)));
        sort($packages, SORT_STRING);
        return $packages;
    }

    public static function fingerprint(array $findings): string
    {
        return hash('sha256', json_encode(self::packages($findings), JSON_THROW_ON_ERROR));
    }

    public static function assertMatches(?string $expected, array $findings): void
    {
        if ($expected === null || !hash_equals($expected, self::fingerprint($findings))) {
            throw new \RuntimeException('Advisory package scope changed; run a fresh preview');
        }
    }
}
