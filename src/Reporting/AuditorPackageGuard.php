<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class AuditorPackageGuard
{
    public const PACKAGE = 'simplydigital/laravel-security-auditor';

    public static function entry(string $lock): array
    {
        $data = json_decode(file_get_contents($lock), true, 512, JSON_THROW_ON_ERROR);
        $matches = [];
        foreach (['packages','packages-dev'] as $group) {
            foreach ($data[$group] ?? [] as $package) {
                if (($package['name'] ?? null) === self::PACKAGE) {
                    $matches[] = ['group'=>$group,'package'=>$package];
                }
            }
        }
        if (count($matches) !== 1) throw new \RuntimeException('Auditor lock entry missing or ambiguous');
        return $matches[0];
    }

    public static function assertUnchanged(array $before, string $lock): void
    {
        if ($before !== self::entry($lock)) {
            throw new \RuntimeException('Auditor package change refused; update it through a separate deployment');
        }
    }
}
