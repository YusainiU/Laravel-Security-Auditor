<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class WorkerReadiness
{
    public const TTL = 300;
    public const QUEUE = 'security-remediation';

    public static function key(string $connection): string
    {
        return 'security-auditor:worker:'.hash('sha256', base_path().'|'.$connection);
    }

    public static function fresh(mixed $record, string $connection, int $now): bool
    {
        return is_array($record)
            && ($record['connection'] ?? null) === $connection
            && ($record['queue'] ?? null) === self::QUEUE
            && is_int($record['at'] ?? null)
            && $record['at'] <= $now
            && $record['at'] > $now - self::TTL
            && ($record['console'] ?? null) === true;
    }
}
