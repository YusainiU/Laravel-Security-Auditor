<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Support\Facades\Cache;

final class RemediationReadiness
{
    public static function classify(mixed $record, string $connection, int $now): string
    {
        if ($record === null) {
            return 'unknown';
        }
        if (!WorkerReadiness::fresh($record, $connection, $now)) {
            return 'stale';
        }
        $permissions = $record['permissions'] ?? null;
        if (!is_array($permissions) || count($permissions) !== 9
            || count(array_filter($permissions, static fn ($value) => $value === true)) !== 9) {
            return 'permission_failed';
        }
        return 'recently_verified';
    }

    public function inspect(): string
    {
        $connection = config('security-auditor.remediation.connection', 'database');
        if (!is_string($connection)
            || !in_array(config('queue.connections.'.$connection.'.driver'), ['database', 'redis'], true)
            || (int) config('queue.connections.'.$connection.'.retry_after') <= 1900
            || !in_array(config('cache.stores.'.config('cache.default').'.driver'), ['database', 'redis', 'file', 'memcached'], true)) {
            return 'configuration_required';
        }
        try {
            return self::classify(Cache::get(WorkerReadiness::key($connection)), $connection, time());
        } catch (\Throwable) {
            return 'unavailable';
        }
    }
}
