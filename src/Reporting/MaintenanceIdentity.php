<?php

namespace Simplydigital\SecurityAuditor\Reporting;

final class MaintenanceIdentity
{
    // Evidence only: callers must hold exclusive host coordination and verify
    // that they created the transition. A matching digest is not a lock.
    public static function capture(string $path, ?int $owner = null): string
    {
        clearstatcache(true);
        if (!WorkerPermissions::safePath($path) || !is_file($path)) {
            throw new \RuntimeException('Maintenance file unavailable or unsafe.');
        }
        $handle = @fopen($path, 'rb');
        if (!$handle) throw new \RuntimeException('Maintenance file unreadable.');
        try {
            $before = fstat($handle);
            if (!$before || ($before['mode'] & 0170000) !== 0100000
                || ($owner !== null && $before['uid'] !== $owner)
                || $before['nlink'] !== 1 || $before['size'] < 1 || $before['size'] > 65536) {
                throw new \RuntimeException('Unsafe maintenance file metadata.');
            }
            $data = stream_get_contents($handle, 65537);
            clearstatcache(true);
            $after = fstat($handle);
            $current = @lstat($path);
            if ($data === false || strlen($data) !== $before['size']
                || !$after || !$current || !WorkerPermissions::safePath($path)) {
                throw new \RuntimeException('Maintenance identity unavailable.');
            }
            $identity = [];
            foreach (['dev','ino','mode','uid','gid','nlink','size','mtime','ctime'] as $key) {
                if ($before[$key] !== $after[$key] || $before[$key] !== $current[$key]) {
                    throw new \RuntimeException('Maintenance identity changed.');
                }
                $identity[$key] = $before[$key];
            }
            return hash('sha256', json_encode([$path, $identity, hash('sha256', $data)], JSON_THROW_ON_ERROR));
        } finally {
            fclose($handle);
        }
    }

    public static function matches(string $path, string $expected): bool
    {
        try {
            return preg_match('/^[a-f0-9]{64}$/D', $expected) === 1
                && hash_equals($expected, self::capture($path));
        } catch (\Throwable) {
            return false;
        }
    }
}
