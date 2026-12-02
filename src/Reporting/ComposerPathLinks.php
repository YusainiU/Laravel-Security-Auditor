<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class ComposerPathLinks
{
    public function resolve(string $vendor, string $name): array
    {
        $app = dirname($vendor);
        if (basename($vendor) !== 'vendor' || !preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D',$name)) throw new \RuntimeException('Unsupported package link');
        $link = $vendor.'/'.$name;
        $raw = readlink($link);
        $target = realpath($link);
        if (!is_string($raw) || $raw === '' || str_starts_with($raw,'/') || $target === false
            || !str_starts_with($target,$app.'/packages/') || !WorkerPermissions::safePath($target) || !is_dir($target)) {
            throw new \RuntimeException('Unsafe local package target');
        }
        foreach ([$app.'/composer.json',$app.'/composer.lock',$target.'/composer.json'] as $file) {
            if (!WorkerPermissions::safePath($file) || !is_file($file)) throw new \RuntimeException('Unsafe package metadata');
        }
        $manifest = json_decode(file_get_contents($app.'/composer.json'),true,512,JSON_THROW_ON_ERROR);
        $lock = json_decode(file_get_contents($app.'/composer.lock'),true,512,JSON_THROW_ON_ERROR);
        $package = json_decode(file_get_contents($target.'/composer.json'),true,512,JSON_THROW_ON_ERROR);
        if (($package['name'] ?? null) !== $name) throw new \RuntimeException('Package name mismatch');
        $relative = substr($target,strlen($app)+1);
        $declared = false;
        foreach ($manifest['repositories'] ?? [] as $repo) {
            if (is_array($repo) && ($repo['type'] ?? null) === 'path' && ($repo['options']['symlink'] ?? null) === true
                && is_string($repo['url'] ?? null) && rtrim($repo['url'],'/') === $relative) $declared = true;
        }
        $locked = false;
        foreach (array_merge($lock['packages'] ?? [],$lock['packages-dev'] ?? []) as $entry) {
            if (($entry['name'] ?? null) === $name && ($entry['dist']['type'] ?? null) === 'path'
                && is_string($entry['dist']['url'] ?? null) && rtrim($entry['dist']['url'],'/') === $relative) $locked = true;
        }
        if (!$declared || !$locked) throw new \RuntimeException('Undeclared or unlocked package link');
        return ['link'=>$raw,'target'=>$relative];
    }
}
