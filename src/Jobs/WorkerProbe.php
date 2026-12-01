<?php
namespace Simplydigital\SecurityAuditor\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Simplydigital\SecurityAuditor\Reporting\WorkerReadiness;

final class WorkerProbe implements ShouldQueue
{
    use Queueable, InteractsWithQueue;
    public int $tries = 1;
    public int $timeout = 15;

    public function __construct(public string $nonce, public string $expectedConnection, public int $issuedAt) {}

    public function handle(): void
    {
        if (!app()->runningInConsole() || !$this->job
            || $this->job->getConnectionName() !== $this->expectedConnection
            || $this->job->getQueue() !== WorkerReadiness::QUEUE
            || time() < $this->issuedAt || time() - $this->issuedAt > 120
            || config('security-auditor.remediation.connection', 'database') !== $this->expectedConnection) {
            return;
        }
        $record = ['connection'=>$this->expectedConnection, 'queue'=>WorkerReadiness::QUEUE,
            'at'=>time(), 'console'=>true, 'nonce'=>$this->nonce];
        $record['permissions'] = (new \Simplydigital\SecurityAuditor\Reporting\WorkerPermissions())->inspect();
        Cache::put(WorkerReadiness::key($this->expectedConnection).':'.$this->nonce, $record, 120);
    }
}
