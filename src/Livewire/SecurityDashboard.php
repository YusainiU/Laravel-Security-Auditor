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
