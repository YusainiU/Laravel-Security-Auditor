<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class DeploymentLock
{
    private $handle = null;
    private ?string $heldPath = null;

    public static function path(): string
    {
        return storage_path('app/security-auditor/deployment.lock');
    }

    public function acquire(string $path): bool
    {
        if (is_resource($this->handle)) throw new \LogicException('Lock already held');
        clearstatcache(true);
        if (!WorkerPermissions::safePath($path) || !is_file($path)) {
            throw new \RuntimeException('Deployment lock file missing or unsafe');
        }
        $handle = @fopen($path, 'r+');
        if (!$handle) throw new \RuntimeException('Deployment lock unavailable');
        $stat = fstat($handle);
        clearstatcache(true);
        $current = @stat($path);
        if (!$stat || !$current || !WorkerPermissions::safePath($path)
            || $stat['dev'] !== $current['dev'] || $stat['ino'] !== $current['ino']
            || ($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1) {
            fclose($handle);
            throw new \RuntimeException('Unsafe deployment lock identity');
        }
        $blocked = 0;
        if (!flock($handle, LOCK_EX | LOCK_NB, $blocked)) {
            fclose($handle);
            if ($blocked) return false;
            throw new \RuntimeException('Deployment locking failed');
        }
        $this->handle = $handle;
        $this->heldPath = $path;
        return true;
    }

    public function held(string $path): bool
    {
        if (!is_resource($this->handle) || $this->heldPath !== $path) return false;
        clearstatcache(true);
        if (!WorkerPermissions::safePath($path)) return false;
        $open = fstat($this->handle);
        $current = @lstat($path);
        return $open !== false && $current !== false
            && $open['dev'] === $current['dev'] && $open['ino'] === $current['ino']
            && ($current['mode'] & 0170000) === 0100000
            && $open['nlink'] === 1 && $current['nlink'] === 1;
    }

    public function release(): void
    {
        if (is_resource($this->handle)) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
        }
        $this->handle = null;
        $this->heldPath = null;
    }

    public function __destruct()
    {
        $this->release();
    }
}
