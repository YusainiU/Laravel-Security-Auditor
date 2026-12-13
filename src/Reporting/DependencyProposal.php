<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Scanners\{DependencyScanner, NpmRuntime};
use Symfony\Component\Process\{ExecutableFinder, Process};

/** Prepare lockfiles only. The protected deployment pipeline owns approval and promotion. */
final class DependencyProposal
{
    public function __construct(private DependencyScanner $scanner) {}

    public function resolve(string $directory): array
    {
        $locks = ['composer'=>'composer.lock'];
        if (file_exists(base_path('package.json')) || file_exists(base_path('package-lock.json'))) {
            $locks['npm'] = 'package-lock.json';
        }
        foreach (['.npmrc', 'npm-shrinkwrap.json', 'package.json', 'package-lock.json'] as $name) {
            if (is_link(base_path($name))) throw new \RuntimeException();
        }
        if (isset($locks['npm']) && (file_exists(base_path('.npmrc')) || file_exists(base_path('npm-shrinkwrap.json')))) {
            throw new \RuntimeException('Project-specific npm resolution requires manual review.');
        }

        ComposerInstallMode::environment(true);
        if (isset($locks['npm'])) $this->npmCache();
        $before = [];
        foreach (array_merge(['composer.json'], isset($locks['npm']) ? ['package.json'] : [], array_values($locks)) as $file) {
            $raw = $this->read(base_path($file));
            $before[$file] = hash('sha256', $raw);
            $stream = fopen($directory.'/'.$file, 'xb');
            if (!$stream) throw new \RuntimeException();
            try {
                if (fwrite($stream, $raw) !== strlen($raw)) throw new \RuntimeException();
            } finally {
                fclose($stream);
            }
        }
        $entry = AuditorPackageGuard::entry($directory.'/composer.lock');
        if (isset($locks['npm'])) {
            $manifest = json_decode($this->read($directory.'/package.json'), true, 512, JSON_THROW_ON_ERROR);
            if (isset($manifest['workspaces'])) throw new \RuntimeException('Unsupported npm workspace.');
        }

        $changed = [];
        foreach ($locks as $name => $file) {
            $audit = $this->scanner->scan($name, $directory);
            if ($audit['code'] === 0) continue;
            if ($audit['code'] !== 1) throw new \RuntimeException('Incomplete baseline audit.');
            $this->update($directory, $name, array_keys($audit['findings']));
            $changed[$file] = hash('sha256', $this->read($directory.'/'.$file));
            if ($changed[$file] === $before[$file]) throw new \RuntimeException('Unresolved findings.');
        }

        AuditorPackageGuard::assertUnchanged($entry, $directory.'/composer.lock');
        foreach ($locks as $name => $file) {
            if ($this->scanner->scan($name, $directory)['code'] !== 0) throw new \RuntimeException('Audit not clean.');
        }
        foreach ($before as $file => $hash) {
            if (hash('sha256', $this->read(base_path($file))) !== $hash
                || hash('sha256', $this->read($directory.'/'.$file)) !== ($changed[$file] ?? $hash)) {
                throw new \RuntimeException('Inputs changed.');
            }
        }
        return ['before'=>$before, 'changed'=>$changed];
    }

    private function read(string $path): string
    {
        clearstatcache(true);
        if (!WorkerPermissions::safePath($path) || !is_file($path) || filesize($path) > 33554432) {
            throw new \RuntimeException('Unsafe dependency file.');
        }
        $data = file_get_contents($path);
        if ($data === false || !is_array(json_decode($data, true, 512, JSON_THROW_ON_ERROR))) {
            throw new \RuntimeException('Invalid dependency file.');
        }
        return $data;
    }

    private function npmCache(): string
    {
        $cache = config('security-auditor.environment.npm_config_cache') ?: storage_path('app/security-auditor/npm-cache');
        if (!WorkerPermissions::privateDirectory($cache, posix_geteuid())) throw new \RuntimeException();
        return $cache;
    }

    private function update(string $directory, string $name, array $packages): void
    {
        if ($name === 'composer') {
            if (!$packages) throw new \RuntimeException();
            foreach ($packages as $package) {
                if (!is_string($package) || !preg_match('~^[a-z0-9][a-z0-9_.-]*/[a-z0-9][a-z0-9_.-]*$~D', $package)
                    || $package === AuditorPackageGuard::PACKAGE) throw new \RuntimeException();
            }
            $binary = config('security-auditor.executables.composer') ?: (new ExecutableFinder())->find('composer');
            if (!is_string($binary) || !str_starts_with($binary, '/') || !is_executable($binary)) throw new \RuntimeException();
            $args = [$binary, '--no-plugins', '--no-scripts', '--no-interaction', 'update', ...$packages,
                '--with-all-dependencies', '--minimal-changes', '--no-install', '--no-audit'];
            $env = ComposerInstallMode::environment(true);
        } else {
            $runtime = (new NpmRuntime())->resolve();
            $args = [$runtime['binary'], 'audit', 'fix', '--package-lock-only', '--ignore-scripts', '--no-force'];
            $env = $runtime['environment'] + ['npm_config_cache'=>$this->npmCache()];
        }
        $process = new Process($args, $directory, $env, null, 300);
        $process->run();
        if (!$process->isSuccessful()) throw new \RuntimeException('Dependency resolution failed.');
    }
}
