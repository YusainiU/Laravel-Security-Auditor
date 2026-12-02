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

    public static function environment(bool $dev): array
    {
        return ['COMPOSER_NO_DEV'=>$dev ? '0' : '1'];
    }

    public static function assertPreserved(string $root, bool $dev): void
    {
        clearstatcache(true);
        if (self::detect($root) !== $dev) throw new \RuntimeException('Composer installation mode changed');
    }
}
