<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\ExecutableFinder;
use Simplydigital\SecurityAuditor\Scanners\NpmRuntime;

final class InstallationDoctor
{
    public function inspect(): array
    {
        $rows = [];
        $add = static function (string $name, bool $ok, string $hint, bool $required = true) use (&$rows): void {
            $rows[] = ['check' => $name, 'status' => $ok ? 'pass' : ($required ? 'fail' : 'warning'), 'hint' => $ok ? '' : $hint];
        };
        $production = app()->environment('production');
        $enabled = (bool) config('security-auditor.remediation.enabled');
        $add('Production debug disabled', !$production || !config('app.debug'), 'Set APP_DEBUG=false.');
        $add('Production remediation restriction', !$production || !$enabled, 'Disable remediation in production for this release.');
        $add('Composer lock', is_readable(base_path('composer.lock')), 'Install host dependencies from a reviewed lock file.');
        $binary = config('security-auditor.executables.composer') ?: (new ExecutableFinder())->find('composer');
        $add('Composer executable', is_string($binary) && is_file($binary) && is_executable($binary), 'Configure an executable accessible to this account.');
        $npm = is_file(base_path('package.json'));
        if ($npm) {
            $add('NPM lock', is_readable(base_path('package-lock.json')), 'Provide the npm lock file.');
            try {
                (new NpmRuntime())->resolve();
                $add('Node/npm executable', true, '');
            } catch (\Throwable) {
                $add('Node/npm executable', false, 'Check executable paths and account permissions.');
            }
        }
        foreach (['COMPOSER_HOME'=>'composer', 'COMPOSER_CACHE_DIR'=>'composer-cache', 'npm_config_cache'=>'npm-cache'] as $key => $suffix) {
            if (!$npm && $key === 'npm_config_cache') {
                continue;
            }
            $path = config('security-auditor.environment.'.$key) ?: storage_path('app/security-auditor/'.$suffix);
            $add($key, self::directoryAccessible($path), 'Create a private writable directory and verify ancestor traversal for this account.');
        }
        $tables = ['security_auditor_remediations'];
        if (config('cache.default') === 'database') {
            $tables[] = config('cache.stores.database.table', 'cache');
            $tables[] = config('cache.stores.database.lock_table') ?: 'cache_locks';
        }
        foreach ($tables as $table) {
            try {
                $ok = Schema::hasTable($table);
            } catch (\Throwable) {
                $ok = false;
            }
            $add('Table '.$table, $ok, 'Check database connectivity and reviewed migrations.');
        }
        $connection = config('security-auditor.remediation.connection', 'database');
        $queue = config('queue.connections.'.$connection, []);
        $add('Remediation queue driver', in_array($queue['driver'] ?? null, ['database','redis'], true), 'Configure a database or Redis queue.', $enabled);
        $add('Queue retry_after', (int) ($queue['retry_after'] ?? 0) > 1900, 'Configure retry_after above 1900 seconds.', $enabled);
        if (($queue['driver'] ?? null) === 'database') {
            try {
                $ok = Schema::connection($queue['connection'] ?? config('database.default'))->hasTable($queue['table'] ?? 'jobs');
            } catch (\Throwable) {
                $ok = false;
            }
            $add('Queue jobs table', $ok, 'Review and apply host queue migrations.', $enabled);
        }
        $env = app()->environmentFilePath();
        $lines = is_readable($env) ? @file($env, FILE_IGNORE_NEW_LINES) : false;
        if ($lines !== false) {
            $duplicates = self::duplicateKeys($lines);
            $add('Duplicate environment keys', !$duplicates, 'Remove duplicate definitions: '.implode(', ', $duplicates));
        } else {
            $rows[] = ['check'=>'Duplicate environment keys','status'=>'warning','hint'=>'Environment file not readable; check manually.'];
        }
        $rows[] = ['check'=>'Worker readiness','status'=>'warning','hint'=>'Not verified. Check the dedicated worker separately; CLI checks do not prove web or worker permissions.'];
        return $rows;
    }

    public static function directoryAccessible(mixed $path): bool
    {
        return is_string($path) && str_starts_with($path, DIRECTORY_SEPARATOR)
            && is_dir($path) && is_writable($path) && is_executable($path);
    }

    public static function duplicateKeys(array $lines): array
    {
        $seen = $duplicates = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=/', $line, $match)) {
                if (isset($seen[$match[1]])) {
                    $duplicates[$match[1]] = true;
                }
                $seen[$match[1]] = true;
            }
        }
        return array_keys($duplicates);
    }
}
