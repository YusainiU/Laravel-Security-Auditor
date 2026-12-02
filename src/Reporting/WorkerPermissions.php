<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Symfony\Component\Process\ExecutableFinder;

final class WorkerPermissions
{
    public static function safePath(string $path): bool
    {
        if (!str_starts_with($path, '/') || str_contains($path, "\0")) return false;
        $current = '';
        foreach (explode('/', trim($path, '/')) as $part) {
            if ($part === '' || $part === '.' || $part === '..') return false;
            $current .= '/'.$part;
            if (is_link($current) || !file_exists($current)) return false;
        }
        return true;
    }

    public static function writablePath(string $path, bool $directory): bool
    {
        return self::safePath($path) && ($directory ? is_dir($path) && is_executable($path) : is_file($path))
            && is_readable($path) && is_writable($path);
    }

    public static function privateDirectory(string $path, ?int $uid): bool
    {
        return $uid !== null && self::writablePath($path, true)
            && fileowner($path) === $uid && (fileperms($path) & 0077) === 0;
    }

    public function inspect(): array
    {
        clearstatcache(true);
        $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
        $binary = config('security-auditor.executables.composer') ?: (new ExecutableFinder())->find('composer');
        // Executable symlinks are common in system installations; inspect resolved target.
        $resolved = is_string($binary) && str_starts_with($binary, '/') ? realpath($binary) : false;
        $home = config('security-auditor.environment.COMPOSER_HOME') ?: storage_path('app/security-auditor/composer');
        $cache = config('security-auditor.environment.COMPOSER_CACHE_DIR') ?: storage_path('app/security-auditor/composer-cache');
        $backup = storage_path('app/security-auditor/backups');
        return [
            'Non-root worker identity' => is_int($uid) && $uid > 0,
            'Worker Composer executable' => $resolved !== false && self::safePath($resolved) && is_file($resolved) && is_executable($resolved),
            'Worker application directory' => self::writablePath(base_path(), true),
            'Worker composer.json' => self::writablePath(base_path('composer.json'), false),
            'Worker composer.lock' => self::writablePath(base_path('composer.lock'), false),
            'Worker vendor directory' => self::writablePath(base_path('vendor'), true),
            'Worker backup directory' => self::privateDirectory($backup, $uid),
            'Worker Composer home' => is_string($home) && self::privateDirectory($home, $uid),
            'Worker Composer cache' => is_string($cache) && self::privateDirectory($cache, $uid),
        ];
    }
}
