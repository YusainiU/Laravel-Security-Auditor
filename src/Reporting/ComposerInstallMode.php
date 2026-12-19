<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class ComposerInstallMode
{
    public static function detect(string $root): bool
    {
        $path = $root.'/vendor/composer/installed.json';
        if (!WorkerPermissions::safePath($path) || !is_file($path) || !is_readable($path)) throw new \RuntimeException('Composer installation metadata unavailable');
        $data = json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if (!is_bool($data['dev'] ?? null) || !is_array($data['packages'] ?? null)) throw new \RuntimeException('Composer installation mode unknown');
        return $data['dev'];
    }

    public static function assertMatchesLock(string $root, bool $dev): void
    {
        self::assertPreserved($root, $dev);
        $lock = json_decode(file_get_contents($root.'/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
        $installed = json_decode(file_get_contents($root.'/vendor/composer/installed.json'), true, 512, JSON_THROW_ON_ERROR);
        $identities = static function (array $packages): array {
            $entries = [];
            foreach ($packages as $package) {
                $name = $package['name'] ?? null;
                $version = $package['version'] ?? null;
                if (!is_string($name) || !is_string($version) || isset($entries[$name])) {
                    throw new \RuntimeException('Invalid package inventory.');
                }
                $entries[$name] = [$version, $package['source']['reference'] ?? null, $package['dist']['reference'] ?? null];
            }
            ksort($entries, SORT_STRING);
            return $entries;
        };
        $expected = array_merge($lock['packages'], $dev ? $lock['packages-dev'] : []);
        if ($identities($expected) !== $identities($installed['packages'])) {
            throw new \RuntimeException('Installed dependencies do not match the Composer lock.');
        }
    }

    public static function environment(bool $dev): array
    {
        $environment = ComposerEnvironment::sanitized();
        $environment['COMPOSER_NO_DEV'] = $dev ? '0' : '1';
        foreach (['COMPOSER_HOME'=>'composer','COMPOSER_CACHE_DIR'=>'composer-cache'] as $key=>$suffix) {
            $path = config('security-auditor.environment.'.$key) ?: storage_path('app/security-auditor/'.$suffix);
            if (!is_string($path) || !function_exists('posix_geteuid') || !WorkerPermissions::privateDirectory($path,posix_geteuid())) {
                throw new \RuntimeException('Private Composer worker directory unavailable: '.$key);
            }
            $environment[$key] = $path;
        }
        if (!in_array(ComposerAuthentication::inspect($environment['COMPOSER_HOME']), ['absent', 'configured'], true)) {
            throw new \RuntimeException('Unsafe dedicated Composer authentication configuration.');
        }
        return $environment;
    }

    public static function assertPreserved(string $root, bool $dev): void
    {
        clearstatcache(true);
        if (self::detect($root) !== $dev) throw new \RuntimeException('Composer installation mode changed');
    }
}
