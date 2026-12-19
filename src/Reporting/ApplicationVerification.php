<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Symfony\Component\Process\Process;

final class ApplicationVerification
{
    public function runner(): string
    {
        foreach (['pest','phpunit'] as $runner) {
            $path = base_path('vendor/bin/'.$runner);
            if (WorkerPermissions::safePath($path) && is_file($path) && is_readable($path)) return $runner;
        }
        throw new \RuntimeException('No supported test runner available');
    }

    public function preflight(): void
    {
        if (app()->environment('production')) {
            if (config('security-auditor.verification.enabled') || config('security-auditor.verification.isolated_host')) {
                throw new \RuntimeException('Production must not enable isolated application tests');
            }
            $command = config('security-auditor.remediation.production_health_command');
            if (config('app.debug') || !is_file(base_path('artisan'))
                || !is_string($command) || !preg_match('/^security-health:[a-z][a-z0-9:-]*$/D', $command)) {
                throw new \RuntimeException('Production health preflight failed');
            }
            return;
        }
        if (!config('security-auditor.verification.enabled')) return;
        $timeout = (int) config('security-auditor.verification.timeout',120);
        if (!app()->environment(['local','testing']) || !config('security-auditor.verification.isolated_host') ||
            $timeout < 1 || $timeout > 120 || !extension_loaded('pdo_sqlite') ||
            app()->configurationIsCached() || !is_file(base_path('artisan'))) {
            throw new \RuntimeException('Application verification preflight failed');
        }
        $this->runner();
    }

    public static function acceptable(array $result): bool
    {
        return ($result['status'] ?? null) === 'passed'
            || (($result['status'] ?? null) === 'disabled' && !app()->environment('production'));
    }

    public static function testEnvironment(string $directory): array
    {
        return [
            'APP_ENV'=>'testing','DB_CONNECTION'=>'sqlite','DB_DATABASE'=>$directory.'/test.sqlite',
            'DB_URL'=>false,'DATABASE_URL'=>false,'CACHE_STORE'=>'array',
            'SESSION_DRIVER'=>'array','QUEUE_CONNECTION'=>'sync','MAIL_MAILER'=>'array',
            'APP_CONFIG_CACHE'=>$directory.'/config.php',
            'VIEW_COMPILED_PATH'=>$directory.'/views',
            // Process-local maintenance state; never remove the live maintenance file.
            'APP_MAINTENANCE_DRIVER'=>'cache','APP_MAINTENANCE_STORE'=>'array',
            'SECURITY_AUDITOR_WEB_ENABLED'=>'false','SECURITY_AUDITOR_REMEDIATION_ENABLED'=>'false',
            'SECURITY_AUDITOR_ROLLBACK_ENABLED'=>'false','SECURITY_AUDITOR_TEST_ENABLED'=>'false',
        ];
    }

    public function run(): array
    {
        if (app()->environment('production')) {
            $this->preflight();
            $started = microtime(true);
            // Run the host check with freshly loaded classes in a separate PHP process.
            $process = new Process([PHP_BINARY, '-d', 'opcache.enable_cli=0', base_path('artisan'),
                config('security-auditor.remediation.production_health_command'), '--no-interaction'], base_path(), null, null, 60);
            $process->disableOutput();
            try {
                $process->run();
                return ['runner'=>'production-health-command','status'=>$process->isSuccessful()?'passed':'failed',
                    'exit_code'=>$process->getExitCode(),'duration_ms'=>(int)((microtime(true)-$started)*1000)];
            } catch (\Throwable) {
                return ['runner'=>'production-health-command','status'=>'error','duration_ms'=>(int)((microtime(true)-$started)*1000)];
            }
        }
        if (!config('security-auditor.verification.enabled')) return ['status'=>'disabled'];
        $this->preflight();
        $runner = $this->runner();
        $dir = storage_path('app/security-auditor/test-'.bin2hex(random_bytes(16)));
        if (!mkdir($dir,0700,true)) throw new \RuntimeException('Test directory unavailable');
        $started = microtime(true);
        try {
            $db = $dir.'/test.sqlite';
            if (!touch($db) || !chmod($db,0600)) throw new \RuntimeException('Test database unavailable');
            if (!mkdir($dir.'/views',0700) || !chmod($dir.'/views',0700)) throw new \RuntimeException('Private view directory unavailable');
            $env = self::testEnvironment($dir);
            $process = new Process([PHP_BINARY,base_path('vendor/bin/'.$runner),'--stop-on-failure'],base_path(),$env,null,(int)config('security-auditor.verification.timeout',120));
            $process->disableOutput();
            try {
                $process->run();
                return ['runner'=>$runner,'status'=>$process->isSuccessful()?'passed':'failed','exit_code'=>$process->getExitCode(),'duration_ms'=>(int)((microtime(true)-$started)*1000)];
            } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException $e) {
                return ['runner'=>$runner,'status'=>'timeout','duration_ms'=>(int)((microtime(true)-$started)*1000)];
            } catch (\Throwable $e) {
                return ['runner'=>$runner,'status'=>'error','duration_ms'=>(int)((microtime(true)-$started)*1000)];
            }
        } finally {
            foreach (['test.sqlite','test.sqlite-wal','test.sqlite-shm','test.sqlite-journal','config.php'] as $name) {
                if (is_file($dir.'/'.$name)) unlink($dir.'/'.$name);
            }
            // Only remove direct generated files; never follow symlinks or recurse.
            if (is_dir($dir.'/views') && !is_link($dir.'/views')) {
                foreach (new \FilesystemIterator($dir.'/views') as $entry) {
                    if ($entry->isFile() || $entry->isLink()) @unlink($entry->getPathname());
                }
                @rmdir($dir.'/views');
            }
            @rmdir($dir);
        }
    }
}
