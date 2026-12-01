<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class ManifestRestore
{
    public static function readVerified(string $root, string $id, array $digests): array
    {
        $row = (new BackupInventory())->inspect($root,$id);
        if (($row['status'] ?? null) !== 'verified' || array_column($row['files'],'sha256') !== $digests) {
            throw new \RuntimeException('Backup verification failed');
        }
        $target = [];
        foreach (['composer.json','composer.lock'] as $i=>$name) {
            $path = $root.'/'.$id.'/'.$name;
            if (is_link($path)) throw new \RuntimeException('Unsafe source');
            $raw = file_get_contents($path);
            if ($raw === false || hash('sha256',$raw) !== $digests[$i]) throw new \RuntimeException('Source changed');
            $target[$name] = $raw;
        }
        return $target;
    }

    public static function write(string $directory, array $target): void
    {
        foreach (['composer.json','composer.lock'] as $name) {
            $path = $directory.'/'.$name;
            if (!isset($target[$name]) || !is_string($target[$name]) || is_link($path) || !is_file($path) || !is_writable($path)) {
                throw new \RuntimeException('Unsafe destination');
            }
        }
        foreach (['composer.json','composer.lock'] as $name) {
            $raw = $target[$name];
            if (file_put_contents($directory.'/'.$name,$raw,LOCK_EX) !== strlen($raw)) throw new \RuntimeException('Restore write failed');
        }
    }
}
