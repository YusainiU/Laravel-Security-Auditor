<?php

namespace Simplydigital\SecurityAuditor\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\{HistoryPersistenceFailure, RemediationHistorySchema, ResolutionPlan};
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;

final class SecurityDashboard extends Component
{
    #[\Livewire\Attributes\Locked]
    public array $results = [];
    #[\Livewire\Attributes\Locked]
    public array $preview = [];
    #[\Livewire\Attributes\Locked]
    public ?string $remediationId = null;
    #[\Livewire\Attributes\Locked]
    public ?string $previewFingerprint = null;
    #[\Livewire\Attributes\Locked]
    public ?int $previewExpiresAt = null;
    #[\Livewire\Attributes\Locked]
    public ?string $previewUser = null;
    #[\Livewire\Attributes\Locked]
    public ?string $previewScope = null;
    #[\Livewire\Attributes\Locked]
    public ?string $resolutionPlan = null;
    #[\Livewire\Attributes\Locked]
    public ?string $previewNonce = null;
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
            $this->previewFingerprint = null;
            $this->previewNonce = null;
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
            $this->previewFingerprint = null;
            $this->previewNonce = null;
            $this->resolutionPlan = null;
            $initialFingerprint = $scanner === 'composer' ? \Simplydigital\SecurityAuditor\Jobs\RemediateComposer::fingerprint() : null;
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
            $runtime = $scanner === 'npm' ? app(\Simplydigital\SecurityAuditor\Scanners\NpmRuntime::class)->resolve() : null;
            $binary = $runtime['binary'] ?? (config('security-auditor.executables.'.$scanner) ?: (new \Symfony\Component\Process\ExecutableFinder())->find($scanner));
            if (!is_string($binary) || !is_executable($binary)) {
                $this->preview = ['status' => 'Executable unavailable.', 'output' => 'Check configured executable paths.'];
                return;
            }
            $defaults = $scanner === 'composer'
                ? ['COMPOSER_HOME' => storage_path('app/security-auditor/composer'), 'COMPOSER_CACHE_DIR' => storage_path('app/security-auditor/composer-cache')]
                : ['npm_config_cache' => storage_path('app/security-auditor/npm-cache')];
            $env = $scanner === 'composer' ? \Simplydigital\SecurityAuditor\Reporting\ComposerEnvironment::sanitized() : ($runtime['environment'] ?? []);
            foreach ($defaults as $key => $default) {
                $env[$key] = config('security-auditor.environment.'.$key) ?: $default;
            }
            if ($scanner === 'composer') {
                $auth = \Simplydigital\SecurityAuditor\Reporting\ComposerAuthentication::inspect($env['COMPOSER_HOME']);
                if (!in_array($auth, ['absent', 'configured'], true)) {
                    $this->preview = [
                        'status' => 'Composer authentication configuration unsafe.',
                        'output' => 'Check dedicated authentication file permissions and JSON format before retrying.',
                    ];
                    return;
                }
                $env['SHELL_VERBOSITY'] = '0';
                $env['COMPOSER_NO_DEV'] = \Simplydigital\SecurityAuditor\Reporting\ComposerInstallMode::detect(base_path()) ? '0' : '1';
            }
            $args = $scanner === 'composer'
                ? [$binary, '--no-plugins', '--no-scripts', '--no-ansi', 'update', ...$packages, '--with-all-dependencies', '--minimal-changes', '--no-interaction', '--dry-run']
                : [$binary, 'audit', 'fix', '--ignore-scripts', '--package-lock-only', '--dry-run', '--json'];
            $process = new \Symfony\Component\Process\Process($args, base_path(), $env, null, 180);
            $process->run();
            if ($scanner === 'npm') {
                $this->preview = [
                    'status' => $process->isSuccessful() ? 'Dry-run completed.' : 'npm dry-run returned exit '.$process->getExitCode().'.',
                    'output' => 'No update applied. Review npm findings for available fixes. A nonzero exit can mean remaining findings or a resolution failure.',
                ];
                return;
            }
            $output = $process->getErrorOutput()."\n".$process->getOutput();
            if (!$process->isSuccessful()) {
                $category = \Simplydigital\SecurityAuditor\Reporting\ComposerFailure::classify($output);
                $this->preview = [
                    'status' => 'Composer dry-run failed.',
                    'output' => \Simplydigital\SecurityAuditor\Reporting\ComposerFailure::message($category),
                ];
                return;
            }
            try {
                $operations = ResolutionPlan::operationsFromDryRun($output);
            } catch (\RuntimeException $e) {
                $this->preview = [
                    'status' => 'Composer plan unavailable for approval.',
                    'output' => $e->getMessage().' Check the Composer version and configuration used by the web process.',
                ];
                return;
            }
            if (!$operations) {
                $this->preview = ['status' => 'No Composer lockfile changes proposed.', 'output' => 'Review the remaining audit findings.'];
                return;
            }
            if ($initialFingerprint !== \Simplydigital\SecurityAuditor\Jobs\RemediateComposer::fingerprint()) {
                $this->preview = ['status' => 'Composer inputs changed during preview.', 'output' => 'Run a fresh preview against the current manifest and lockfile.'];
                return;
            }

            $this->resolutionPlan = ResolutionPlan::fingerprint($operations);
            $this->previewScope = \Simplydigital\SecurityAuditor\Reporting\PreviewScope::fingerprint($result['findings']);
            $this->previewExpiresAt = time()+300;
            $this->previewUser = (string)auth()->id();
            $this->previewNonce = (new \Simplydigital\SecurityAuditor\Reporting\PreviewApproval(Cache::store()))->issue([$this->previewUser,$initialFingerprint,$this->previewScope,$this->resolutionPlan,$this->previewExpiresAt]);
            $this->previewFingerprint = $initialFingerprint;
            $this->preview = ['status' => 'Dry-run completed.', 'operations' => $operations];
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException) {
            $this->previewFingerprint = null;
            $this->previewNonce = null;
            $this->preview = ['status' => 'Preview timed out.', 'output' => 'Dependency preview timed out. Check repository connectivity before retrying.'];
        } catch (\Throwable $e) {
            $this->previewFingerprint = null;
            $this->previewNonce = null;
            $this->preview = ['status' => 'Preview failed.', 'output' => 'Run the terminal preview for diagnostics.'];
        } finally {
            $lock->release();
        }
    }

    public function applyRemediation(): void
    {
        $this->authorizeDashboard();
        abort_unless(app(\Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization::class)->allows(auth()->user()), 403);
        $operations = $this->preview['operations'] ?? [];
        abort_unless($operations && $this->resolutionPlan
            && hash_equals($this->resolutionPlan, ResolutionPlan::fingerprint($operations)),
            422, 'The approved plan is missing or has changed. Run a fresh preview.');
        if (config('security-auditor.orchestration.enabled') === true) {
            $this->submitOrchestration();
            return;
        }
        $connection = config('security-auditor.remediation.connection', 'database');
        abort_unless(in_array(config('queue.connections.'.$connection.'.driver'), ['database', 'redis'], true)
            && (int) config('queue.connections.'.$connection.'.retry_after') > 1900,
            422, 'Configure a dedicated database or Redis queue with retry_after above 1900 seconds.');
        if (app()->environment('production') && !RemediationHistorySchema::compatible()) {
            $this->addError('audit', RemediationHistorySchema::HINT);
            return;
        }
        abort_unless($this->previewUser === (string) auth()->id() && ($this->previewExpiresAt ?? 0) >= time()
            && $this->previewScope && $this->previewFingerprint
            && $this->previewFingerprint === \Simplydigital\SecurityAuditor\Jobs\RemediateComposer::fingerprint(),
            422, 'Approval is invalid, expired or the Composer inputs changed. Run a fresh preview.');
        try {
            (new \Simplydigital\SecurityAuditor\Reporting\PreviewApproval(Cache::store()))->consume($this->previewNonce,[$this->previewUser,$this->previewFingerprint,$this->previewScope,$this->resolutionPlan,$this->previewExpiresAt],(string)auth()->id(),\Simplydigital\SecurityAuditor\Jobs\RemediateComposer::fingerprint());
        } catch (\Throwable) {
            abort(422, 'The preview could not be verified or was already used. Run a fresh preview.');
        }
        $id = (string) \Illuminate\Support\Str::uuid();
        try {
            Remediation::enqueue($id, (string) auth()->id());
        } catch (\Throwable) {
            $this->addError('audit', 'Cannot submit remediation. Check history for unresolved work and verify the database with security:doctor.');
            return;
        }
        $this->remediationId = $id;
        $job = new \Simplydigital\SecurityAuditor\Jobs\RemediateComposer($id, (string) auth()->id(), $this->previewFingerprint, $this->previewScope, $this->resolutionPlan);
        $this->previewFingerprint = null;
        $this->previewNonce = null;
        try {
            Cache::put('security-auditor:job:'.$id, 'Queued; waiting for dedicated worker.', 86400);
            \Illuminate\Support\Facades\Bus::dispatch($job->onConnection($connection)->onQueue('security-remediation'));
        } catch (\Throwable) {
            try {
                Remediation::finish($id, 'dispatch_failed', 'Queue submission failed.');
                $message = 'Queue submission failed. Verify the dedicated queue and history before running a fresh preview.';
            } catch (HistoryPersistenceFailure) {
                $message = HistoryPersistenceFailure::MESSAGE;
            }
            $this->addError('audit', $message);
            try {
                Cache::put('security-auditor:job:'.$id, $message, 86400);
            } catch (\Throwable) {
                // History remains authoritative.
            }
        }
    }

    private function submitOrchestration(): void
    {
        abort_unless(app(\Simplydigital\SecurityAuditor\Reporting\OrchestrationServiceReadiness::class)->inspect() === 'recently_verified', 422, 'Automated service unavailable; no manual fallback was submitted.');
        abort_unless($this->previewUser === (string) auth()->id()
            && $this->previewFingerprint && $this->previewScope && $this->resolutionPlan
            && $this->previewExpiresAt && $this->previewNonce, 422, 'Run a fresh preview.');
        try {
            $approval = new \Simplydigital\SecurityAuditor\Reporting\ApprovedOrchestrationPayload(
                $this->previewFingerprint, $this->previewScope, $this->resolutionPlan, $this->previewExpiresAt
            );
            $this->remediationId = app(\Simplydigital\SecurityAuditor\Reporting\OrchestrationSubmission::class)->submit($this->previewNonce, $approval);
        } catch (\Throwable) {
            $this->addError('audit', 'Submission could not be confirmed. Check remediation history before running a fresh preview.');
        } finally {
            $this->previewFingerprint = null;
            $this->previewNonce = null;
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
