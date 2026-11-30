<?php

namespace Simplydigital\SecurityAuditor\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;

final class SecurityDashboard extends Component
{
    #[\Livewire\Attributes\Locked]
    public array $results = [];
    #[\Livewire\Attributes\Locked]
    public array $preview = [];
    public string $search = '';
    public string $severity = 'all';

    private function authorizeDashboard(): void
    {
        abort_unless(config('security-auditor.web_enabled') && auth()->check(), 403);
        Gate::authorize('run-security-audit');
    }

    public function boot(): void
    {
        $this->authorizeDashboard();
    }

    public function audit(string $scanner): void
    {
        $this->authorizeDashboard();
        abort_unless(in_array($scanner, ['composer', 'npm', 'php', 'all'], true), 422);
        $lock = Cache::lock('security-auditor:web-audit', 600);
        if (!$lock->get()) {
            $this->addError('audit', 'An audit is already running.');
            return;
        }
        try {
            $this->results = [];
            $this->preview = [];
            foreach ($scanner === 'all' ? ['php', 'composer', 'npm'] : [$scanner] as $name) {
                if ($name === 'php') {
                    $this->results[$name] = ['status' => 'incomplete', 'findings' => ['Web PHP: '.PHP_VERSION, 'Runtime CVE status not verified.']];
                } elseif ($name === 'npm' && !is_file(base_path('package.json'))) {
                    $this->results[$name] = ['status' => 'not applicable', 'findings' => []];
                } else {
                    $this->results[$name] = app(DependencyScanner::class)->scan($name, base_path());
                }
            }
        } finally {
            $lock->release();
        }
    }

    public function previewRemediation(string $scanner): void
    {
        $this->authorizeDashboard();
        abort_unless(in_array($scanner, ['composer', 'npm'], true), 422);
        $lock = Cache::lock('security-auditor:web-audit', 600);
        if (!$lock->get()) {
            $this->addError('audit', 'Another audit or preview is running.');
            return;
        }
        try {
            $this->preview = [];
            $result = app(DependencyScanner::class)->scan($scanner, base_path());
            $this->results[$scanner] = $result;
            if ($result['code'] === 2) {
                $this->preview = ['status' => 'Audit incomplete; preview cancelled.', 'output' => 'Review the audit diagnostics.'];
                return;
            }
            $packages = array_values(array_filter(array_keys($result['findings']), fn ($p) =>
                is_string($p) && preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $p)));
            if ($result['code'] === 0 || ($scanner === 'composer' && !$packages)) {
                $this->preview = ['status' => 'No actionable vulnerabilities.', 'output' => ''];
                return;
            }
            $binary = config('security-auditor.executables.'.$scanner) ?: (new \Symfony\Component\Process\ExecutableFinder())->find($scanner);
            if (!is_string($binary) || !is_executable($binary)) {
                $this->preview = ['status' => 'Executable unavailable.', 'output' => 'Check configured executable paths.'];
                return;
            }
            $defaults = $scanner === 'composer'
                ? ['COMPOSER_HOME' => storage_path('app/security-auditor/composer'), 'COMPOSER_CACHE_DIR' => storage_path('app/security-auditor/composer-cache')]
                : ['npm_config_cache' => storage_path('app/security-auditor/npm-cache')];
            $env = [];
            foreach ($defaults as $key => $default) {
                $env[$key] = config('security-auditor.environment.'.$key) ?: $default;
            }
            $args = $scanner === 'composer'
                ? [$binary, '--no-plugins', '--no-scripts', 'update', ...$packages, '--with-all-dependencies', '--minimal-changes', '--no-interaction', '--dry-run']
                : [$binary, 'audit', 'fix', '--ignore-scripts', '--dry-run', '--json'];
            $process = new \Symfony\Component\Process\Process($args, base_path(), $env, null, 180);
            $process->run();
            // Expose only recognized Composer package operations, never arbitrary process diagnostics.
            $lines = preg_split('/\R/', $process->getOutput()."\n".$process->getErrorOutput());
            $operations = [];
            foreach ($lines as $line) {
                if (preg_match('~^\s*-\s+(?:Locking|Upgrading|Downgrading|Removing|Installing)\s+[a-z0-9_.-]+/[a-z0-9_.-]+(?:\s+\([a-zA-Z0-9 ._+>:=\-]+\))?\s*$~D', $line)) {
                    $operations[] = trim($line);
                }
            }
            $this->preview = [
                'status' => $process->isSuccessful() ? 'Dry-run completed.' : 'Dry-run returned exit '.$process->getExitCode().'; review in terminal.',
                'output' => $operations ? implode("\n", array_slice(array_unique($operations), 0, 200)) : 'No recognized package operations to display. Use the terminal preview for full solver output.',
            ];
        } catch (\Throwable $e) {
            $this->preview = ['status' => 'Preview failed.', 'output' => 'Run the terminal preview for diagnostics.'];
        } finally {
            $lock->release();
        }
    }

    public function render()
    {
        $this->authorizeDashboard();
        $versions = [];
        foreach (['composer' => 'composer.lock', 'npm' => 'package-lock.json'] as $name => $file) {
            $path = base_path($file);
            $data = is_readable($path) ? json_decode(file_get_contents($path), true) : [];
            if ($name === 'composer') {
                foreach (array_merge($data['packages'] ?? [], $data['packages-dev'] ?? []) as $package) {
                    $versions[$name][$package['name']] = $package['version'];
                }
            } else {
                foreach ($data['packages'] ?? [] as $key => $package) {
                    if (str_starts_with($key, 'node_modules/')) {
                        $packageName = substr($key, strlen('node_modules/'));
                        $versions[$name][$packageName] = $package['version'] ?? 'Unknown';
                    }
                }
            }
        }
        $rows = \Simplydigital\SecurityAuditor\Reporting\AuditReport::rows($this->results, $versions);
        $filtered = array_filter($rows, fn ($row) =>
            ($this->severity === 'all' || $row['severity'] === $this->severity)
            && ($this->search === '' || stripos($row['package'].' '.$row['title'].' '.$row['id'], $this->search) !== false));
        return view('security-auditor::livewire.dashboard', compact('rows', 'filtered'));
    }
}
