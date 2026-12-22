<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class ComposerPathLinks
{
    public function resolve(string $vendor, string $name): array
    {
        $app = dirname($vendor);
        if (basename($vendor) !== 'vendor' || !preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $name)) {
            throw new \RuntimeException('Unsupported package link');
        }
        $link = $vendor.'/'.$name;
        $raw = @readlink($link);
        $target = realpath($link);
        if (!is_string($raw) || $target === false || !str_starts_with($target, $app.'/packages/')
            || !WorkerPermissions::safePath(dirname($link)) || !WorkerPermissions::safePath($target) || !is_dir($target)) {
            throw new \RuntimeException('Unsafe local package target');
        }
        $relative = substr($target, strlen($app) + 1);
        if (self::relativeTarget($name, $raw) !== $relative) {
            throw new \RuntimeException('Unsafe local package target');
        }

        $manifest = $this->metadata($app.'/composer.json');
        $lock = $this->metadata($app.'/composer.lock');
        $package = $this->metadata($target.'/composer.json');
        if (($package['name'] ?? null) !== $name) throw new \RuntimeException('Package name mismatch');

        $repositories = $manifest['repositories'] ?? [];
        $packages = $lock['packages'] ?? null;
        $devPackages = $lock['packages-dev'] ?? [];
        if (!is_array($repositories) || !is_array($packages) || !array_is_list($packages)
            || !is_array($devPackages) || !array_is_list($devPackages)) {
            throw new \RuntimeException('Unsafe package metadata');
        }

        $declared = false;
        foreach ($repositories as $repo) {
            if (!is_array($repo) || ($repo['type'] ?? null) !== 'path') continue;
            $pattern = self::repositoryPath($repo['url'] ?? null, true);
            if ($pattern === null || !fnmatch($pattern, $relative, FNM_PATHNAME | FNM_PERIOD)
                || !self::allowsPackage($repo, $name)) continue;
            if (!self::allowsSymlink($repo, 'options')) throw new \RuntimeException('Composer package link disabled');
            $declared = true;
        }
        if (!$declared) throw new \RuntimeException('Composer path repository mismatch');

        $matches = [];
        foreach (array_merge($packages, $devPackages) as $entry) {
            if (($entry['name'] ?? null) === $name) $matches[] = $entry;
        }
        $entry = $matches[0] ?? [];
        if (count($matches) !== 1 || ($entry['dist']['type'] ?? null) !== 'path'
            || self::repositoryPath($entry['dist']['url'] ?? null, false) !== $relative) {
            throw new \RuntimeException('Composer path lock mismatch');
        }
        if (!self::allowsSymlink($entry, 'transport-options')) throw new \RuntimeException('Composer package link disabled');
        if (array_key_exists('relative', $entry['transport-options'] ?? []) && $entry['transport-options']['relative'] !== true) {
            throw new \RuntimeException('Composer path lock mismatch');
        }
        return ['link' => $raw, 'target' => $relative];
    }

    private function metadata(string $file): array
    {
        if (!WorkerPermissions::safePath($file) || !is_file($file)) throw new \RuntimeException('Unsafe package metadata');
        $raw = @file_get_contents($file);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) throw new \RuntimeException('Unsafe package metadata');
        return $data;
    }

    private static function allowsSymlink(array $entry, string $key): bool
    {
        $options = array_key_exists($key, $entry) ? $entry[$key] : [];
        return is_array($options) && (!array_key_exists('symlink', $options) || $options['symlink'] === true);
    }

    private static function allowsPackage(array $repository, string $name): bool
    {
        foreach (['only' => true, 'exclude' => false] as $key => $requiredMatch) {
            if (!array_key_exists($key, $repository)) continue;
            $patterns = $repository[$key];
            if (!is_array($patterns)) return false;
            $matched = false;
            foreach ($patterns as $pattern) {
                if (!is_string($pattern) || !preg_match('~^[a-z0-9_.*/-]+$~D', $pattern)) return false;
                if (fnmatch($pattern, $name)) $matched = true;
            }
            if ($matched !== $requiredMatch) return false;
        }
        return true;
    }

    private static function repositoryPath(mixed $path, bool $pattern): ?string
    {
        if (!is_string($path) || str_starts_with($path, '/') || preg_match('/[\x00-\x1f\x7f]/', $path)
            || strpbrk($path, '\\$%{}[]') !== false || (!$pattern && strpbrk($path, '*?') !== false)) {
            return null;
        }
        $parts = explode('/', $path);
        if (in_array('..', $parts, true)) return null;
        $normal = implode('/', array_filter($parts, static fn (string $part): bool => $part !== '' && $part !== '.'));
        return str_starts_with($normal, 'packages/') ? $normal : null;
    }

    public static function relativeTarget(string $name, string $raw): ?string
    {
        if ($raw === '' || str_starts_with($raw, '/') || str_contains($raw, "\0") || str_contains($raw, '\\')) return null;
        $parts = ['vendor', dirname($name)];
        foreach (explode('/', $raw) as $part) {
            if ($part === '' || $part === '.') continue;
            if ($part === '..') {
                if (!$parts) return null;
                array_pop($parts);
            } else {
                $parts[] = $part;
            }
        }
        return implode('/', $parts);
    }
}
