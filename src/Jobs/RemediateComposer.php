<?php
namespace Simplydigital\SecurityAuditor\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Simplydigital\SecurityAuditor\Reporting\ProductionRemediation;
use Simplydigital\SecurityAuditor\Reporting\HistoryPersistenceFailure;
use Simplydigital\SecurityAuditor\Reporting\BackupFailure;
use Simplydigital\SecurityAuditor\Reporting\ComposerInstallMode;
use Illuminate\Support\Facades\Cache;
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;
use Symfony\Component\Process\Process;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\RemediationSnapshot;
use Symfony\Component\Process\ExecutableFinder;

final class RemediateComposer implements ShouldQueue
{
    use \Illuminate\Bus\Queueable;

    public int $tries = 1;
    public int $timeout = 1800;
    public bool $failOnTimeout = true;

    public function __construct(public string $id, public string $userId, public string $fingerprint, public ?string $previewScope = null, public ?string $resolutionPlan = null) {}

    public static function fingerprint(): string
    {
        return hash('sha256', hash_file('sha256', base_path('composer.json')).hash_file('sha256', base_path('composer.lock')));
    }

    public function handle(DependencyScanner $scanner): void
    {
        $this->execute($scanner);
    }

    // Explicit console-only entry point; never serialize the retained lock or guard.
    public function executeOrchestrated(
        DependencyScanner $scanner,
        \Simplydigital\SecurityAuditor\Reporting\OrchestrationExecutionGuard $guard
    ): void {
        $guard->assertReady($this->id, $this->userId);
        $this->execute($scanner, $guard);
    }

    private function execute(
        DependencyScanner $scanner,
        ?\Simplydigital\SecurityAuditor\Reporting\OrchestrationExecutionGuard $guard = null
    ): void {
        $key = 'security-auditor:job:'.$this->id;
        $status = function ($message) use ($key) {
            try { Cache::put($key, $message, 86400); } catch (\Throwable) { /* History remains authoritative. */ }
        };
        if (!Remediation::claim($this->id, $this->userId, $guard !== null)) return;
        $finish = function (string $state, string $message) use ($status): void {
            try { Remediation::finish($this->id, $state, $message); }
            catch (HistoryPersistenceFailure $error) {
                $status(HistoryPersistenceFailure::MESSAGE);
                throw $error;
            }
            $status($message);
        };
        if (app()->environment('production')) {
            try {
                app(ProductionRemediation::class)->assertActive($this->id);
            } catch (\Throwable) {
                $finish('refused', 'Use the production remediation worker in an approved maintenance window.');
                return;
            }
        }
        if (!app()->runningInConsole()) {
            $finish('refused', 'Refused: worker must run in console.');
            return;
        }
        $provider = auth()->guard()->getProvider();
        $user = $provider->retrieveById($this->userId);
        if (!app(\Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization::class)->allows($user)) {
            $finish('refused', 'Refused: remediation disabled, unauthorized or production restricted.');
            return;
        }
        $lock = Cache::lock('security-auditor:web-audit', 1900);
        if (!$lock->get()) { $finish('busy', 'Busy; submit again.'); return; }
        $backup = null;
        $changed = false;
        $completed = false;
        $runtimePermissions = [];
        $deployment = $guard === null ? new \Simplydigital\SecurityAuditor\Reporting\DeploymentLock() : null;
        try {
            try {
                if ($guard !== null) {
                    $guard->assertReady($this->id, $this->userId);
                    $acquired = true;
                } else {
                    $acquired = $deployment->acquire($deployment::path());
                }
            } catch (\Throwable) {
                $finish('stopped', 'Deployment lock unavailable; no dependency changes applied.');
                return;
            }
            if (!$acquired) {
                $finish('busy', 'Deployment lock occupied; no dependency changes applied.');
                return;
            }
            $workspace=storage_path('app/security-auditor/live-recovery');
            if (!file_exists($workspace) && !is_link($workspace) && !mkdir($workspace,0700)) throw new \RuntimeException('Recovery workspace unavailable');
            $recoveryState=new \Simplydigital\SecurityAuditor\Reporting\LiveRecoveryState($workspace,base_path());
            $recoveryState->assertClear();
            if (!app()->isDownForMaintenance() || !\Simplydigital\SecurityAuditor\Reporting\WorkerPermissions::safePath(storage_path('framework/down')) || !is_file(storage_path('framework/down'))) {
                throw new \RuntimeException('File-based maintenance mode required; quiesce competing processes before starting worker');
            }
            $devMode = ComposerInstallMode::detect(base_path());
            if (app()->environment('production')) {
                ComposerInstallMode::assertMatchesLock(base_path(), $devMode);
            }
            $composerEnvironment = ComposerInstallMode::environment($devMode);
            if (in_array(false, (new \Simplydigital\SecurityAuditor\Reporting\WorkerPermissions())->inspect(), true)) {
                throw new \RuntimeException('Worker permission preflight failed');
            }
            $verification = app(\Simplydigital\SecurityAuditor\Reporting\ApplicationVerification::class);
            $verification->preflight();
            $status('Checking dependencies');
            if (self::fingerprint() !== $this->fingerprint) throw new \RuntimeException('Stale manifests');
            $result = $scanner->scan('composer', base_path());
            Remediation::record($this->id, ['before_count'=>RemediationSnapshot::count($result)]);
            if ($result['code'] === 2) throw new \RuntimeException('Audit incomplete');
            \Simplydigital\SecurityAuditor\Reporting\PreviewScope::assertMatches($this->previewScope ?? null, $result['findings']);
            $before = RemediationSnapshot::versions(base_path('composer.lock'));
            $auditorEntry = \Simplydigital\SecurityAuditor\Reporting\AuditorPackageGuard::entry(base_path('composer.lock'));
            $packages = array_values(array_filter(array_keys($result['findings']), fn ($p) => is_string($p) && preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $p)));
            if (in_array(\Simplydigital\SecurityAuditor\Reporting\AuditorPackageGuard::PACKAGE, $packages, true)) throw new \RuntimeException('Auditor requires separate deployment');
            if (!$packages) { $finish('no_action', 'No actionable advisories.'); return; }
            $binary = config('security-auditor.executables.composer') ?: (new ExecutableFinder())->find('composer');
            if (!is_string($binary) || !is_executable($binary)) throw new \RuntimeException('Composer unavailable');
            $args = [$binary, '--no-plugins', '--no-scripts'];
            $run = function (array $command, ?int $creationMask = null) use ($composerEnvironment): void {
                $p = new Process($command, base_path(), $composerEnvironment, null, 240);
                $p->disableOutput();
                if ($creationMask === null) {
                    $p->mustRun();
                    return;
                }
                $previousMask = umask($creationMask);
                try {
                    $p->start();
                } finally {
                    umask($previousMask);
                }
                if ($p->wait() !== 0) throw new \RuntimeException('Composer mutation failed.');
            };
            $update = [...$args, 'update', ...$packages, '--with-all-dependencies', '--minimal-changes', '--no-interaction'];
            if (!isset($this->resolutionPlan)) throw new \RuntimeException('Fresh resolution preview required');
            $dryRun = new Process([...$update, '--no-ansi', '--dry-run'], base_path(), array_replace($composerEnvironment, ['SHELL_VERBOSITY' => '0']), null, 240);
            try {
                $dryRun->run();
            } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException) {
                $finish('stopped', \Simplydigital\SecurityAuditor\Reporting\ComposerFailure::message('timeout').' No dependency changes applied.');
                return;
            }
            if (!$dryRun->isSuccessful()) {
                $category = \Simplydigital\SecurityAuditor\Reporting\ComposerFailure::classify($dryRun->getErrorOutput()."\n".$dryRun->getOutput());
                $finish('stopped', \Simplydigital\SecurityAuditor\Reporting\ComposerFailure::message($category).' No dependency changes applied.');
                return;
            }
            $freshPlan = \Simplydigital\SecurityAuditor\Reporting\ResolutionPlan::fromDryRun($dryRun->getErrorOutput()."\n".$dryRun->getOutput());
            if (!hash_equals($this->resolutionPlan, $freshPlan)) throw new \RuntimeException('Resolution preview changed');
            $status('Running baseline application verification');
            $baseline = $verification->run();
            Remediation::record($this->id,['verification'=>['baseline'=>$baseline]]);
            if (!$verification::acceptable($baseline)) {
                $finish('stopped','Baseline application verification failed; no dependency changes applied.');
                return;
            }
            if (self::fingerprint() !== $this->fingerprint) throw new \RuntimeException('Stale manifests');
            $creationMask = null;
            if ($guard !== null || app()->environment('production')) {
                $guard?->assertRuntimeDependencyAccess($this->id, $this->userId);
                $vendorMode = fileperms(base_path('vendor'));
                if ($vendorMode === false) throw new \RuntimeException('Vendor permissions unavailable.');
                // Match existing vendor read/traverse scope and deny new group/other writes.
                $creationMask = 0077;
                if (($vendorMode & 0050) === 0050) $creationMask &= ~0050;
                if (($vendorMode & 0005) === 0005) $creationMask &= ~0005;
            }
            $backup = storage_path('app/security-auditor/backups/'.$this->id);
            if (!mkdir($backup, 0700, true)) throw new \RuntimeException('Backup directory unavailable');
            foreach (['composer.json','composer.lock'] as $file) {
                if (!copy(base_path($file), $backup.'/'.$file) || !chmod($backup.'/'.$file, 0600)) throw new \RuntimeException('Backup failed');
            }
            $checksums = [];
            foreach (['composer.json','composer.lock'] as $file) {
                $checksums[$file] = hash_file('sha256', $backup.'/'.$file);
                if ($checksums[$file] === false || $checksums[$file] !== hash_file('sha256', base_path($file))) throw new \RuntimeException('Backup verification failed');
            }
            $manifest = json_encode($checksums, JSON_THROW_ON_ERROR);
            if (file_put_contents($backup.'/checksums.json', $manifest, LOCK_EX) !== strlen($manifest) || !chmod($backup.'/checksums.json',0600)) throw new \RuntimeException('Checksum manifest failed');
            try {
                (new \Simplydigital\SecurityAuditor\Reporting\DependencySnapshot())->create(base_path('vendor'), $backup);
                if ((new \Simplydigital\SecurityAuditor\Reporting\BackupInventory())->inspect(storage_path('app/security-auditor/backups'), $this->id)['status'] !== 'verified') {
                    throw new \RuntimeException('Manifest verification failed');
                }
                if (\Simplydigital\SecurityAuditor\Jobs\RemediateComposer::fingerprint() !== $this->fingerprint) {
                    throw new \RuntimeException('Manifests changed during backup');
                }
            } catch (\Throwable $error) {
                $finish('stopped', BackupFailure::message($error));
                return;
            }
            Remediation::record($this->id, ['backup_id'=>$this->id]);
            $status('Applying updates; backup ID '.$this->id);
            if (!app()->isDownForMaintenance() || !\Simplydigital\SecurityAuditor\Reporting\WorkerPermissions::safePath(storage_path('framework/down')) || !is_file(storage_path('framework/down'))) {
                throw new \RuntimeException('File-based maintenance mode required; quiesce competing processes before starting worker');
            }
            (new \Simplydigital\SecurityAuditor\Reporting\DependencySnapshot())->verify($backup);
            if (\Simplydigital\SecurityAuditor\Jobs\RemediateComposer::fingerprint() !== $this->fingerprint) {
                throw new \RuntimeException('Manifests changed before mutation');
            }
            if (!isset($this->resolutionPlan)) throw new \RuntimeException('Fresh resolution preview required');
            // Recheck current permissions after potentially lengthy preflight.
            $currentUser = auth()->guard()->getProvider()->retrieveById($this->userId);
            if (!app(\Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization::class)->allows($currentUser)) {
                $finish('refused', 'Authorization revoked or operation disabled; no dependency changes applied.');
                return;
            }
            if ($guard !== null || app()->environment('production')) {
                $runtimePermissions = (new \Simplydigital\SecurityAuditor\Reporting\DependencySnapshot())
                    ->captureRuntimePermissions(base_path(), $backup, app()->environment('production') ? $workspace : null);
            }
            $guard?->assertReady($this->id, $this->userId);
            if (app()->environment('production')) {
                app(ProductionRemediation::class)->assertActive($this->id, $deployment);
            }
            $recoveryState->begin($this->id,$this->id);
            $changed = true;
            $run([...$update, '--no-install']);
            \Simplydigital\SecurityAuditor\Reporting\ResolutionPlan::assertMatches($this->resolutionPlan, $before, RemediationSnapshot::versions(base_path('composer.lock')));
            \Simplydigital\SecurityAuditor\Reporting\AuditorPackageGuard::assertUnchanged($auditorEntry, base_path('composer.lock'));
            if (app()->environment('production')) {
                \Simplydigital\SecurityAuditor\Reporting\ResolutionPlan::assertUnchangedEntries(
                    $backup.'/composer.lock', base_path('composer.lock')
                );
                if (hash_file('sha256', $backup.'/composer.json') !== hash_file('sha256', base_path('composer.json'))) {
                    throw new \RuntimeException('Composer manifest changed during resolution.');
                }
                app(ProductionRemediation::class)->assertActive($this->id, $deployment);
            }
            $installFingerprint = self::fingerprint();
            $run([...$args, 'install', '--no-interaction'], $creationMask);
            if ($installFingerprint !== self::fingerprint()) throw new \RuntimeException('Composer inputs changed during installation.');
            \Simplydigital\SecurityAuditor\Reporting\AuditorPackageGuard::assertUnchanged($auditorEntry, base_path('composer.lock'));
            if (app()->environment('production')) {
                ComposerInstallMode::assertMatchesLock(base_path(), $devMode);
            } else {
                ComposerInstallMode::assertPreserved(base_path(), $devMode);
            }
            $status('Verifying updated dependencies');
            $after = $scanner->scan('composer', base_path());
            Remediation::record($this->id, [
                'after_count'=>RemediationSnapshot::count($after),
                'package_changes'=>RemediationSnapshot::changes($before, RemediationSnapshot::versions(base_path('composer.lock'))),
            ]);
            if ($after['code'] !== 0) throw new \RuntimeException('Post-update audit not clean');
            $run([...$args, 'check-platform-reqs']);
            $test = $verification->run();
            Remediation::record($this->id,['verification'=>['baseline'=>$baseline,'after'=>$test]]);
            if (!$verification::acceptable($test)) throw new \RuntimeException('Application verification failed');
            $guard?->assertRuntimeDependencyAccess($this->id, $this->userId);
            if ($guard !== null) {
                Remediation::record($this->id, ['verification'=>[
                    'baseline'=>$baseline, 'after'=>$test,
                    'release_fingerprint'=>self::fingerprint(),
                    'release_vendor_digest'=>(new \Simplydigital\SecurityAuditor\Reporting\DependencySnapshot())->liveDigest(base_path('vendor')),
                ]]);
            }
            if (app()->environment('production')) {
                app(ProductionRemediation::class)->assertActive($this->id, $deployment);
            }
            $changed = false;
            $message = 'Completed: audit and platform checks passed. Review application verification status.';
            Remediation::finish($this->id, 'completed', $message);
            $completed = true;
            try {
                $recoveryState->complete($this->id);
            } catch (\Throwable) {
                Remediation::completionUncertain($this->id);
                throw new \RuntimeException('Recovery marker clearance could not be verified. Keep traffic held.');
            }
            $status($message);
        } catch (HistoryPersistenceFailure $error) {
            $status(HistoryPersistenceFailure::MESSAGE);
            throw $error;
        } catch (\Throwable $e) {
            if ($completed) {
                throw $e;
            }
            // Avoid raw process exceptions containing environment or repository diagnostics.
            if (!$changed) {
                // A completion or marker persistence failure can occur after mutation.
                // Never claim that no changes occurred without checking recovery evidence.
                $pending = storage_path('app/security-auditor/live-recovery/pending.json');
                clearstatcache(true, $pending);
                if (file_exists($pending) || is_link($pending)) {
                    $finish('interrupted', 'Pending recovery evidence exists; keep application offline and inspect independently.');
                    return;
                }
                $finish('stopped', BackupFailure::runtimeStopMessage($e)
                    ?? 'Operation stopped. Review history and application state. A fresh preview and approval are required.');
                return;
            }
            try {
                if (app()->environment('production')) {
                    app(ProductionRemediation::class)->assertActive($this->id, $deployment);
                }
                $marker = $recoveryState->read($this->id);
                if ($marker['backup'] !== $this->id) throw new \RuntimeException('Recovery backup mismatch');
                $restore = new \Simplydigital\SecurityAuditor\Reporting\LiveDependencyRestore();
                $restore->restore(base_path(), $workspace, $backup, $marker, runtimePermissions: $runtimePermissions);
                ComposerInstallMode::assertPreserved(base_path(), $devMode);
                $run([...$args, 'check-platform-reqs']);
                $recovered = $verification->run();
                if (!$verification::acceptable($recovered)) throw new \RuntimeException('Restored application verification failed');
                $guard?->assertRuntimeDependencyAccess($this->id, $this->userId);
                $restore->restore(base_path(), $workspace, $backup, $marker, true);
                $record = Remediation::query()->findOrFail($this->id);
                $history = $record->verification ?? [];
                $history['recovery'] = $recovered;
                $recoveryAudit = $scanner->scan('composer', base_path());
                Remediation::record($this->id, ['verification'=>$history,'recovery_count'=>RemediationSnapshot::count($recoveryAudit)]);
                $finish(app()->environment('production') ? 'recovered' : 'rolled_back',
                    'Verified snapshot restored. Application remains offline; review recovery evidence before returning to service.');
                // Retain marker for independent operator review and finalization.
            } catch (HistoryPersistenceFailure $error) {
                throw $error;
            } catch (\Throwable $restore) {
                $finish('recovery_failed', 'Recovery failed. Keep application offline and inspect the retained backup.');
            }
        } finally {
            try { $deployment?->release(); } finally { $lock->release(); }
        }
    }

    public function failed(?\Throwable $e): void
    {
        if ($e instanceof HistoryPersistenceFailure) {
            return;
        }

        $message = 'Worker interrupted. Keep traffic held and inspect the backup and recovery evidence.';
        try {
            Remediation::interruptIfActive($this->id, $message);
        } catch (HistoryPersistenceFailure $error) {
            report($error);
            $message = HistoryPersistenceFailure::MESSAGE;
        }
        try {
            Cache::put('security-auditor:job:'.$this->id, $message, 86400);
        } catch (\Throwable) {
            // History remains authoritative.
        }
    }
}
