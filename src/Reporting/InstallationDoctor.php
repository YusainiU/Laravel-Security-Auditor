<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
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
        $workspace=storage_path('app/security-auditor/live-recovery');
        clearstatcache(true);
        $add('Live recovery marker clear', !is_link($workspace) && (!file_exists($workspace) || (is_dir($workspace) && WorkerPermissions::safePath($workspace) && is_readable($workspace) && is_executable($workspace)))
            && !file_exists($workspace.'/pending.json') && !is_link($workspace.'/pending.json'),
            'Pending or unsafe recovery state. Keep application offline and inspect with external recovery utility.');
        $production = app()->environment('production');
        $enabled = (bool) config('security-auditor.remediation.enabled');
        $add('Production debug disabled', !$production || !config('app.debug'), 'Set APP_DEBUG=false.');
        if ($production && $enabled) {
            $add('Production remediation opt-in', config('security-auditor.remediation.allow_production') === true,
                'Enable the explicit production opt-in.');
            $add('Legacy coordinator disabled', config('security-auditor.orchestration.enabled') !== true,
                'Use the dedicated production remediation command.');
            $add('Production worker identity', ProductionRemediation::workerIdentityMatches(),
                'Run this check as the configured non-root production worker.');
            try {
                (new ApplicationVerification())->preflight();
                $health = true;
            } catch (\Throwable) {
                $health = false;
            }
            $add('Production application health command', $health,
                'Configure the read-only host security-health command and disable isolated tests.');
            $add('Production remediation gate defined', \Illuminate\Support\Facades\Gate::has('run-production-security-remediation'),
                'Define a restrictive host production remediation gate.');
            if (config('security-auditor.rollback.enabled') === true) {
                $add('Production rollback gate defined', \Illuminate\Support\Facades\Gate::has('run-production-security-rollback'),
                    'Define a separate restrictive host production rollback gate.');
            }
            $add('Production isolated tests disabled', !config('security-auditor.verification.enabled') && !config('security-auditor.verification.isolated_host'),
                'Disable isolated test settings on production.');
        }
        if ($enabled) {
            $add('File maintenance mode active', app()->isDownForMaintenance()
                && WorkerPermissions::safePath(storage_path('framework/down')) && is_file(storage_path('framework/down')),
                'Required at execution, not submission. Quiesce processes before starting the dedicated worker.', false);
        }
        $add('Composer lock', is_readable(base_path('composer.lock')), 'Install host dependencies from a reviewed lock file.');
        array_push($rows, ...self::snapshotChecks(
            base_path('vendor'), storage_path('app/security-auditor/backups'), $enabled, $production ? $workspace : null
        ));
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
        $home = config('security-auditor.environment.COMPOSER_HOME') ?: storage_path('app/security-auditor/composer');
        $keysReady = true;
        foreach (['keys.tags.pub', 'keys.dev.pub'] as $key) {
            $file = $home.DIRECTORY_SEPARATOR.$key;
            $keysReady = $keysReady && !is_link($file) && is_file($file)
                && is_readable($file) && filesize($file) > 0;
        }
        $add('Composer public verification key files', $keysReady,
            'Provision trusted Composer public verification keys in the isolated home; verify fingerprints independently.', false);
        $auth = ComposerAuthentication::inspect($home);
        if (is_string($binary) && is_file($binary) && is_executable($binary) && in_array($auth, ['absent', 'configured'], true)) {
            $runtimeEnvironment = ComposerEnvironment::sanitized();
            $runtimeEnvironment['COMPOSER_HOME'] = $home;
            $runtimeEnvironment['COMPOSER_CACHE_DIR'] = config('security-auditor.environment.COMPOSER_CACHE_DIR') ?: storage_path('app/security-auditor/composer-cache');
            $version = ComposerRuntime::version($binary, base_path(), $runtimeEnvironment);
            $add('Composer runtime version'.($version !== null ? ': '.$version : ''), $version !== null,
                'Unable to identify Composer version; inspect the configured executable.', false);
        }
        $add('Composer authentication file safety', in_array($auth, ['absent', 'configured'], true),
            'Use a readable regular auth.json with owner-only permissions and valid JSON. Do not copy personal credentials.');
        $add('Dedicated Composer authentication configured', $auth === 'configured',
            'Optional for public repositories; configure dedicated credentials if repository access or rate limits require them.', false);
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
        $add('Remediation history schema', RemediationHistorySchema::compatible(), RemediationHistorySchema::HINT);
        try {
            $settled = !\Simplydigital\SecurityAuditor\Models\Remediation::query()->useWritePdo()
                ->whereIn('status', ['running', 'interrupted', 'recovery_failed', 'recovered'])->exists();
        } catch (\Throwable) {
            $settled = false;
        }
        $add('Unresolved remediation history', $settled,
            'Inspect running or unresolved operations and retained backups. Keep traffic held if recovery is unsettled.', $enabled);
        $connection = config('security-auditor.remediation.connection', 'database');
        $queue = is_string($connection) && trim($connection) !== '' ? config('queue.connections.'.$connection) : null;
        $add('Remediation queue connection', is_array($queue), 'Select an existing named queue connection in SECURITY_AUDITOR_QUEUE_CONNECTION.', $enabled);
        if (is_array($queue)) {
            $add('Remediation queue driver', in_array($queue['driver'] ?? null, ['database','redis'], true), 'Configure a database or Redis queue.', $enabled);
            $add('Queue retry_after', (int) ($queue['retry_after'] ?? 0) > 1900, 'Configure retry_after above 1900 seconds.', $enabled);
            $add('Default queue name', self::nonBlank($queue['queue'] ?? null), 'Set a non-empty default queue name in config/queue.php (DB_QUEUE for database).', $enabled);
            if (($queue['driver'] ?? null) === 'database') {
                $database = $queue['connection'] ?? config('database.default');
                $table = $queue['table'] ?? null;
                $valid = self::nonBlank($database) && is_array(config('database.connections.'.$database));
                $add('Queue database connection', $valid, 'Set DB_QUEUE_CONNECTION to a configured database connection name, or omit it to use the default.', $enabled);
                $add('Queue table name', self::nonBlank($table), 'Set DB_QUEUE_TABLE to the actual jobs table name.', $enabled);
                if ($valid && self::nonBlank($table)) {
                    $this->inspectDatabaseTable($add, 'Queue', $database, $table, $enabled);
                }
            }
        }
        $failed = config('queue.failed', []);
        $driver = $failed['driver'] ?? null;
        $storage = self::failedJobStorage($driver, $enabled);
        $supported = $storage['status'] === 'pass';
        $rows[] = $storage;
        if ($supported) {
            $database = $failed['database'] ?? config('database.default');
            $table = $failed['table'] ?? null;
            $valid = self::nonBlank($database) && is_array(config('database.connections.'.$database));
            $add('Failed jobs database connection', $valid, 'Check queue.failed.database in config/queue.php.', $enabled);
            $add('Failed jobs table name', self::nonBlank($table), 'Check queue.failed.table in config/queue.php.', $enabled);
            if ($valid && self::nonBlank($table)) {
                $this->inspectDatabaseTable($add, 'Failed jobs', $database, $table, $enabled);
            }
        }
        $env = app()->environmentFilePath();
        $lines = is_readable($env) ? @file($env, FILE_IGNORE_NEW_LINES) : false;
        if ($lines !== false) {
            $duplicates = self::duplicateKeys($lines);
            $add('Duplicate environment keys', !$duplicates, 'Remove duplicate definitions: '.implode(', ', $duplicates));
        } else {
            $rows[] = ['check'=>'Duplicate environment keys','status'=>'warning','hint'=>'Environment file not readable; check manually.'];
        }
        if (method_exists(app(), 'configurationIsCached') && app()->configurationIsCached()) {
            $cacheTime = @filemtime(app()->getCachedConfigPath());
            $envTime = @filemtime($env);
            $configTime = @filemtime(config_path('security-auditor.php'));
            $add('Configuration cache timestamps', $cacheTime !== false
                && max($envTime ?: 0, $configTime ?: 0) <= $cacheTime,
                'Rebuild the active account configuration cache and verify effective settings.', false);
        }
        $ready = false;
        $record = null;
        try {
            if (self::nonBlank($connection)) {
                $ready = WorkerReadiness::fresh(
                    $record = \Illuminate\Support\Facades\Cache::get(WorkerReadiness::key($connection)),
                    $connection, time()
                );
            }
        } catch (\Throwable) {
            // Cache unavailable is not evidence of worker readiness.
        }
        $add('Worker readiness', $ready, 'No recent acknowledgement. Run security:worker-check with the dedicated worker active.', false);
        if ($ready && is_array($record['permissions'] ?? null)) {
            foreach (['Non-root worker identity','Worker Composer executable','Worker application directory',
                'Worker composer.json','Worker composer.lock','Worker vendor directory','Worker backup directory',
                'Worker Composer home','Worker Composer cache'] as $check) {
                $add($check, ($record['permissions'][$check] ?? false) === true,
                    'Review permissions as the dedicated worker account; see README.', $enabled);
            }
        } else {
            $add('Worker permission evidence', false, 'Run a fresh security:worker-check with the updated worker.', false);
        }
        $deployment = new DeploymentLock();
        try {
            $available = $deployment->acquire(DeploymentLock::path());
            $add('Deployment lock', $available, 'Lock occupied; wait for the active operation.', false);
        } catch (\Throwable) {
            $add('Deployment lock', false, 'Provision a stable regular lock file accessible to the executing account.', $enabled);
        } finally {
            $deployment->release();
        }
        return $rows;
    }

    private function inspectDatabaseTable(callable $add, string $label, string $database, string $table, bool $required): void
    {
        try {
            DB::connection($database)->getPdo();
            $add($label.' database connectivity', true, '', $required);
        } catch (\Throwable) {
            $add($label.' database connectivity', false, 'Check database service, credentials and connection permissions privately.', $required);
            return;
        }
        try {
            $exists = Schema::connection($database)->hasTable($table);
            $add($label.' table existence', $exists, 'Check the configured database and review existing migrations before creating tables.', $required);
        } catch (\Throwable) {
            $add($label.' table inspection', false, 'Database connected but schema inspection failed. Check metadata permissions.', $required);
        }
    }

    public static function dependencySnapshot(string $vendor, string $backup, bool $enabled): array
    {
        return self::snapshotChecks($vendor, $backup, $enabled, null)[0];
    }

    private static function snapshotChecks(string $vendor, string $backup, bool $enabled, ?string $workspace): array
    {
        $check = 'Dependency snapshot preflight';
        $runtimeCheck = 'Runtime dependency permissions and ownership';
        $failure = $enabled ? 'fail' : 'warning';
        $snapshot = new DependencySnapshot();
        try {
            $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
            if (!$uid || !WorkerPermissions::privateDirectory($backup, $uid)) {
                throw new \RuntimeException('Unsafe backup directory');
            }
            [$entries, $linked] = $snapshot->preflight($vendor, $backup);
        } catch (\Throwable $error) {
            $rows = [['check' => $check, 'status' => $failure, 'hint' => BackupFailure::reason($error)]];
            if ($workspace !== null) {
                $rows[] = ['check' => $runtimeCheck, 'status' => 'warning', 'hint' => 'Resolve the dependency snapshot preflight first.'];
            }
            return $rows;
        }

        $rows = [['check' => $check, 'status' => 'pass', 'hint' => '']];
        if ($workspace !== null) {
            try {
                $snapshot->runtimePermissions(dirname($vendor), $entries, $linked, $workspace);
                $rows[] = ['check' => $runtimeCheck, 'status' => 'pass', 'hint' => ''];
            } catch (\Throwable $error) {
                $rows[] = ['check' => $runtimeCheck, 'status' => $failure, 'hint' => BackupFailure::reason($error)];
            }
        }
        return $rows;
    }

    public static function failedJobStorage(mixed $driver, bool $enabled): array
    {
        if (!self::nonBlank($driver)) {
            return ['check' => 'Failed jobs storage', 'status' => $enabled ? 'fail' : 'warning',
                'hint' => 'Set QUEUE_FAILED_DRIVER=database-uuids (or a valid host driver); check config/queue.php.'];
        }
        if (in_array($driver, ['database', 'database-uuids'], true)) {
            return ['check' => 'Failed jobs storage', 'status' => 'pass', 'hint' => ''];
        }
        if ($driver === 'null') {
            return ['check' => 'Failed jobs storage', 'status' => $enabled ? 'fail' : 'warning',
                'hint' => 'Failed-job persistence is disabled. Configure persistent failed-job storage for remediation.'];
        }
        if (in_array($driver, ['file', 'dynamodb'], true)) {
            return ['check' => 'Failed jobs storage', 'status' => 'warning',
                'hint' => 'Alternative failed-job storage configured; verify persistence and access separately.'];
        }
        return ['check' => 'Failed jobs storage', 'status' => $enabled ? 'fail' : 'warning',
            'hint' => 'Unrecognized failed-job driver; verify host configuration or custom provider.'];
    }

    public static function nonBlank(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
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
