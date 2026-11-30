<?php

namespace Simplydigital\SecurityAuditor\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;

final class SecurityDashboard extends Component
{
    public array $results = [];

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
        return view('security-auditor::livewire.dashboard');
    }
}
