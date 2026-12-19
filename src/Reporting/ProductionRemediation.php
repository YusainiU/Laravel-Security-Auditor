<?php

namespace Simplydigital\SecurityAuditor\Reporting;

final class ProductionRemediation
{
    private ?string $maintenance = null;
    private ?string $operation = null;

    public static function enabled(): bool
    {
        return config('security-auditor.remediation.enabled') === true
            && config('security-auditor.remediation.allow_production') === true
            && config('security-auditor.orchestration.enabled') !== true;
    }

    public static function workerIdentityMatches(): bool
    {
        $uid = filter_var(config('security-auditor.remediation.production_worker_uid'), FILTER_VALIDATE_INT);
        return is_int($uid) && $uid > 0 && function_exists('posix_geteuid') && posix_geteuid() === $uid;
    }

    public static function queueConnection(): string
    {
        $name = config('security-auditor.remediation.connection', 'database');
        $cache = config('cache.stores.'.config('cache.default').'.driver');
        if (!is_string($name) || !in_array(config('queue.connections.'.$name.'.driver'), ['database', 'redis'], true)
            || (int)config('queue.connections.'.$name.'.retry_after') <= 1900
            || !in_array($cache, ['database', 'redis', 'file', 'memcached'], true)) {
            throw new \RuntimeException('Use a dedicated asynchronous queue and a shared, persistent cache.');
        }
        return $name;
    }

    public function run(bool $scheduled, callable $work): int
    {
        if (!app()->environment('production') || !app()->runningInConsole()
            || !self::enabled() || !self::workerIdentityMatches() || $this->maintenance !== null
            || ($scheduled && config('security-auditor.remediation.production_scheduled') !== true)) {
            throw new \RuntimeException('Production remediation execution unavailable.');
        }

        $this->maintenance = $this->maintenanceIdentity();
        try {
            return $work(self::queueConnection());
        } finally {
            $this->maintenance = null;
        }
    }

    public function work(string $id, callable $consume): int
    {
        if ($this->maintenance === null || $this->operation !== null) {
            throw new \LogicException('Production worker context unavailable.');
        }
        $this->operation = $id;
        try {
            $this->assertActive($id);
            return $consume();
        } finally {
            $this->operation = null;
        }
    }

    public function assertActive(string $id, ?DeploymentLock $deployment = null): void
    {
        if (app()->environment('production') && (!self::enabled() || !self::workerIdentityMatches()
            || $this->operation !== $id || $this->maintenance === null
            || $this->maintenance !== $this->maintenanceIdentity()
            || ($deployment !== null && !$deployment->held(DeploymentLock::path())))) {
            throw new \RuntimeException('Production remediation requires the selected operation and an unchanged maintenance window.');
        }
    }

    private function maintenanceIdentity(): string
    {
        if (config('app.maintenance.driver', 'file') !== 'file' || !app()->isDownForMaintenance()) {
            throw new \RuntimeException('File maintenance is required.');
        }
        return MaintenanceIdentity::capture(storage_path('framework/down'), posix_geteuid());
    }
}
