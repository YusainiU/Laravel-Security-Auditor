<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Symfony\Component\Process\Process;

final class ApplicationVerification
{
    public function preflight(): void
    {
        if (!config('security-auditor.verification.enabled')) return;
        $timeout = (int) config('security-auditor.verification.timeout',120);
        if (!app()->environment(['local','testing']) || !config('security-auditor.verification.isolated_host') ||
            $timeout < 1 || $timeout > 120 || !extension_loaded('pdo_sqlite') ||
            app()->configurationIsCached() || !is_file(base_path('artisan'))) {
            throw new \RuntimeException('Application verification preflight failed');
        }
    }

    public function run(): array
    {
        if (!config('security-auditor.verification.enabled')) return ['status'=>'disabled'];
        $this->preflight();
        $dir = storage_path('app/security-auditor/test-'.bin2hex(random_bytes(16)));
        if (!mkdir($dir,0700,true)) throw new \RuntimeException('Test directory unavailable');
        $started = microtime(true);
        try {
            $db = $dir.'/test.sqlite';
            if (!touch($db) || !chmod($db,0600)) throw new \RuntimeException('Test database unavailable');
            $env = [
                'APP_ENV'=>'testing','DB_CONNECTION'=>'sqlite','DB_DATABASE'=>$db,
                'DB_URL'=>false,'DATABASE_URL'=>false,'CACHE_STORE'=>'array',
                'SESSION_DRIVER'=>'array','QUEUE_CONNECTION'=>'sync','MAIL_MAILER'=>'array',
                'APP_CONFIG_CACHE'=>$dir.'/config.php',
            ];
            $process = new Process([PHP_BINARY,base_path('artisan'),'test','--stop-on-failure'],base_path(),$env,null,(int)config('security-auditor.verification.timeout',120));
            $process->disableOutput();
            try {
                $process->run();
                return ['status'=>$process->isSuccessful()?'passed':'failed','exit_code'=>$process->getExitCode(),'duration_ms'=>(int)((microtime(true)-$started)*1000)];
            } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException $e) {
                return ['status'=>'timeout','duration_ms'=>(int)((microtime(true)-$started)*1000)];
            }
        } finally {
            foreach (['test.sqlite','test.sqlite-wal','test.sqlite-shm','test.sqlite-journal','config.php'] as $name) {
                if (is_file($dir.'/'.$name)) unlink($dir.'/'.$name);
            }
            @rmdir($dir);
        }
    }
}
