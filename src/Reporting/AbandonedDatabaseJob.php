<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class AbandonedDatabaseJob
{
    /** No unserialize: accept only the expected Laravel job envelope and leading public ID. */
    public static function matches(object $row, string $id, string $scanner): bool
    {
        if (($row->queue ?? null) !== 'security-remediation'
            || (int)($row->attempts ?? 0) !== 1 || empty($row->reserved_at)
            || !is_string($row->payload ?? null) || strlen($row->payload) > 1048576
            || !preg_match('/^[a-f0-9-]{36}$/D', $id)) return false;
        $class = match ($scanner) {
            'composer' => \Simplydigital\SecurityAuditor\Jobs\RemediateComposer::class,
            'composer-rollback' => \Simplydigital\SecurityAuditor\Jobs\RollbackComposer::class,
            default => null,
        };
        if ($class === null) return false;
        try {
            $payload = json_decode($row->payload, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) { return false; }
        if (($payload['displayName'] ?? null) !== $class
            || ($payload['job'] ?? null) !== 'Illuminate\Queue\CallQueuedHandler@call'
            || ($payload['data']['commandName'] ?? null) !== $class
            || !is_string($payload['data']['command'] ?? null)) return false;
        $prefix = 'O:'.strlen($class).':"'.$class.'":';
        $command = $payload['data']['command'];
        if (!str_starts_with($command, $prefix)) return false;
        return preg_match('/^[0-9]+:\{(?:s:5:"tries";i:1;s:7:"timeout";i:1800;s:13:"failOnTimeout";b:1;)?s:2:"id";s:36:"'.preg_quote($id, '/').'";/', substr($command, strlen($prefix))) === 1;
    }
}
