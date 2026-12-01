<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class RemediationSnapshot
{
    public static function count(array $result): ?int
    {
        if (($result['code'] ?? 2) === 2) return null;
        $count = 0;
        foreach ($result['findings'] as $name => $records) {
            if ($name !== 'abandoned' && is_array($records)) $count += count($records);
        }
        return $count;
    }

    public static function versions(string $file): array
    {
        $data = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $versions = [];
        foreach (array_merge($data['packages'] ?? [], $data['packages-dev'] ?? []) as $package) {
            $versions[$package['name']] = $package['version'];
        }
        return $versions;
    }

    public static function changes(array $before, array $after): array
    {
        $changes = [];
        $names = array_unique(array_merge(array_keys($before), array_keys($after)));
        sort($names);
        foreach ($names as $name) {
            if (($before[$name] ?? null) !== ($after[$name] ?? null)) {
                $changes[$name] = ['before'=>$before[$name] ?? null,'after'=>$after[$name] ?? null];
            }
        }
        return $changes;
    }
}
