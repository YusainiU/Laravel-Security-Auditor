<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Simplydigital\SecurityAuditor\Jobs\WorkerProbe;
use Simplydigital\SecurityAuditor\Reporting\WorkerReadiness;

final class WorkerCheckCommand extends Command
{
    protected $signature = 'security:worker-check';
    protected $description = 'Verify queue round trip without modifying application dependencies';

    public function handle(): int
    {
        $connection = config('security-auditor.remediation.connection', 'database');
        if (!is_string($connection) || !in_array(config('queue.connections.'.$connection.'.driver'), ['database','redis'], true)
            || !in_array(config('cache.stores.'.config('cache.default').'.driver'), ['database','redis','file','memcached'], true)) {
            $this->error('Configure a database or Redis queue and a persistent shared cache.');
            return 1;
        }
        try {
            $nonce = bin2hex(random_bytes(16));
            $key = WorkerReadiness::key($connection);
            $lock = Cache::lock($key.':probe-lock', 60);
            if (!$lock->get()) {
                $this->error('Another worker check is running.');
                return 1;
            }
            try {
                Cache::forget($key);
                Bus::dispatch((new WorkerProbe($nonce, $connection, time()))->onConnection($connection)->onQueue(WorkerReadiness::QUEUE));
                $deadline = hrtime(true) + 30_000_000_000;
                do {
                    $record = Cache::get($key.':'.$nonce);
                    if (WorkerReadiness::fresh($record, $connection, time()) && ($record['nonce'] ?? null) === $nonce) {
                        Cache::put($key, $record, WorkerReadiness::TTL);
                        Cache::forget($key.':'.$nonce);
                        $this->info('Worker acknowledged the diagnostic job. Evidence valid for up to 300 seconds.');
                        if (!is_array($record['permissions'] ?? null) || count($record['permissions']) !== 9
                            || in_array(false, $record['permissions'], true)) {
                            $this->warn('Worker responded but permission checks are incomplete or failed. Run security:doctor.');
                            return 1;
                        }
                        return 0;
                    }
                    usleep(250000);
                } while (hrtime(true) < $deadline);
                $this->error('No acknowledgement within 30 seconds. Check worker, queue and shared cache; worker may be busy.');
                return 1;
            } finally {
                $lock->release();
            }
        } catch (\Throwable) {
            $this->error('Worker probe failed. Check queue and cache configuration and private logs.');
            return 1;
        }
    }
}
