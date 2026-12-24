<?php
namespace Simplydigital\SecurityAuditor\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Simplydigital\SecurityAuditor\Reporting\ProductionRemediation;
use Simplydigital\SecurityAuditor\Reporting\HistoryPersistenceFailure;
use Simplydigital\SecurityAuditor\Reporting\BackupFailure;
use Simplydigital\SecurityAuditor\Reporting\ComposerInstallMode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\BackupInventory;
use Simplydigital\SecurityAuditor\Reporting\ManifestRestore;
use Simplydigital\SecurityAuditor\Reporting\RemediationSnapshot;
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\ExecutableFinder;

final class RollbackComposer implements ShouldQueue
{
    use \Illuminate\Bus\Queueable;
    public int $tries = 1;
    public int $timeout = 1800;
    public bool $failOnTimeout = true;
    public function __construct(public string $id, public string $userId, public string $source, public string $fingerprint, public array $digests) {}

    public function handle(BackupInventory $inventory, DependencyScanner $scanner): void
    {
        if (!Remediation::claim($this->id,$this->userId,false,true)) return;
        $finish = fn($state,$message) => Remediation::finish($this->id,$state,$message);
        if (app()->environment('production')) {
            try {
                app(ProductionRemediation::class)->assertActive($this->id);
            } catch (\Throwable) {
                $finish('refused', 'Use the production remediation worker in an approved maintenance window.');
                return;
            }
        }
        $user = auth()->guard()->getProvider()->retrieveById($this->userId);
        if (!app()->runningInConsole() || !(new \Simplydigital\SecurityAuditor\Authorization\RollbackAuthorization())->allows($user)) {
            $finish('refused','Rollback disabled or authorization revoked.'); return;
        }
        $lock = Cache::lock('security-auditor:web-audit',1900);
        if (!$lock->get()) { $finish('busy','Another operation is running.'); return; }
        $root = storage_path('app/security-auditor/backups');
        $safety = $root.'/'.$this->id;
        $changed = false;
        $completed = false;
        $runtimePermissions = [];
        $stage = 'preflight';
        $deployment = new \Simplydigital\SecurityAuditor\Reporting\DeploymentLock();
        try {
            try {
                $acquired = $deployment->acquire($deployment::path());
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
            $stage = 'baseline tests';
            $baseline = $verification->run();
            Remediation::record($this->id,['verification'=>['baseline'=>$baseline]]);
            if (!$verification::acceptable($baseline)) throw new \RuntimeException('Baseline verification failed');
            $stage = 'preview validation';
            $row = $inventory->inspect($root,$this->source);
            if (($row['status'] ?? null) !== 'verified' || array_column($row['files'],'sha256') !== $this->digests || RemediateComposer::fingerprint() !== $this->fingerprint) throw new \RuntimeException('Stale preview');
            $binary = config('security-auditor.executables.composer') ?: (new ExecutableFinder())->find('composer');
            if (!is_string($binary) || !is_executable($binary)) throw new \RuntimeException('Composer unavailable');
            $run = function(array $args) use ($binary,$composerEnvironment): void {
                $p = new Process([$binary,'--no-plugins','--no-scripts',...$args],base_path(),$composerEnvironment,null,300);
                $p->disableOutput(); $p->mustRun();
            };
            $auditorEntry = \Simplydigital\SecurityAuditor\Reporting\AuditorPackageGuard::entry(base_path('composer.lock'));
            \Simplydigital\SecurityAuditor\Reporting\AuditorPackageGuard::assertUnchanged($auditorEntry, $root.'/'.$this->source.'/composer.lock');
            $stage = 'safety backup';
            $before = RemediationSnapshot::versions(base_path('composer.lock'));
            $audit = $scanner->scan('composer',base_path());
            Remediation::record($this->id,['before_count'=>RemediationSnapshot::count($audit)]);
            if ($audit['code'] === 2 || is_link($root) || !mkdir($safety,0700)) throw new \RuntimeException('Safety backup unavailable');
            $hashes = []; $target = ManifestRestore::readVerified($root,$this->source,$this->digests);
            foreach (['composer.json','composer.lock'] as $i=>$name) {
                if (is_link(base_path($name)) || is_link($root.'/'.$this->source.'/'.$name)) throw new \RuntimeException('Unsafe manifest');
                if (!copy(base_path($name),$safety.'/'.$name) || !chmod($safety.'/'.$name,0600)) throw new \RuntimeException('Safety copy failed');
                $hashes[$name] = hash_file('sha256',$safety.'/'.$name);
                if (!$hashes[$name] || $hashes[$name] !== hash_file('sha256',base_path($name))) throw new \RuntimeException('Safety checksum failed');
            }
            $json = json_encode($hashes,JSON_THROW_ON_ERROR);
            if (file_put_contents($safety.'/checksums.json',$json,LOCK_EX) !== strlen($json) || !chmod($safety.'/checksums.json',0600)) throw new \RuntimeException('Safety manifest failed');
            try {
                (new \Simplydigital\SecurityAuditor\Reporting\DependencySnapshot())->create(base_path('vendor'), $safety);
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
            if (RemediateComposer::fingerprint() !== $this->fingerprint) throw new \RuntimeException('Current manifests changed');
            $stage = 'manifest restore';
            if (!app()->isDownForMaintenance() || !\Simplydigital\SecurityAuditor\Reporting\WorkerPermissions::safePath(storage_path('framework/down')) || !is_file(storage_path('framework/down'))) {
                throw new \RuntimeException('File-based maintenance mode required; quiesce competing processes before starting worker');
            }
            (new \Simplydigital\SecurityAuditor\Reporting\DependencySnapshot())->verify($safety);
            if (\Simplydigital\SecurityAuditor\Jobs\RemediateComposer::fingerprint() !== $this->fingerprint) {
                throw new \RuntimeException('Manifests changed before mutation');
            }
            // Recheck current permissions after potentially lengthy preflight.
            $currentUser = auth()->guard()->getProvider()->retrieveById($this->userId);
            if (!app(\Simplydigital\SecurityAuditor\Authorization\RollbackAuthorization::class)->allows($currentUser)) {
                $finish('refused', 'Authorization revoked or operation disabled; no dependency changes applied.');
                return;
            }
            if (app()->environment('production')) {
                $runtimePermissions = (new \Simplydigital\SecurityAuditor\Reporting\DependencySnapshot())
                    ->captureRuntimePermissions(base_path(), $safety, $workspace);
            }
            if (app()->environment('production')) {
                app(ProductionRemediation::class)->assertActive($this->id, $deployment);
            }
            $recoveryState->begin($this->id,$this->id);
            $changed = true;
            ManifestRestore::write(base_path(),$target);
            \Simplydigital\SecurityAuditor\Reporting\AuditorPackageGuard::assertUnchanged($auditorEntry, base_path('composer.lock'));
            $stage = 'dependency install';
            if (app()->environment('production')) {
                app(ProductionRemediation::class)->assertActive($this->id, $deployment);
            }
            $run(['install','--no-interaction']);
            if (app()->environment('production')) {
                ComposerInstallMode::assertMatchesLock(base_path(), $devMode);
            } else {
                ComposerInstallMode::assertPreserved(base_path(), $devMode);
            }
            $stage = 'platform requirements';
            $run(['check-platform-reqs']);
            $stage = 'post-rollback audit';
            $after = $scanner->scan('composer',base_path());
            Remediation::record($this->id,['after_count'=>RemediationSnapshot::count($after),'package_changes'=>RemediationSnapshot::changes($before,RemediationSnapshot::versions(base_path('composer.lock')))]);
            if ($after['code'] === 2) throw new \RuntimeException('Audit incomplete');
            $stage = 'post-rollback tests';
            $test = $verification->run();
            Remediation::record($this->id,['verification'=>['baseline'=>$baseline,'after'=>$test]]);
            if (!$verification::acceptable($test)) throw new \RuntimeException('Application verification failed');
            if (app()->environment('production')) {
                app(ProductionRemediation::class)->assertActive($this->id, $deployment);
            }
            $changed = false;
            $finish('completed',$after['code'] === 0 ? 'Rollback installed; audit clean. Review application verification status.' : 'Rollback installed; audit findings remain. Do not deploy.');
            $completed = true;
            try {
                $recoveryState->complete($this->id);
            } catch (\Throwable) {
                Remediation::completionUncertain($this->id);
                throw new \RuntimeException('Recovery marker clearance could not be verified. Keep traffic held.');
            }
        } catch (HistoryPersistenceFailure $error) {
            throw $error;
        } catch (\Throwable $e) {
            if ($completed) {
                throw $e;
            }
            // Do not report raw process exceptions or repository diagnostics.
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
                $restore->restore(base_path(), $workspace, $safety, $marker, runtimePermissions: $runtimePermissions);
                ComposerInstallMode::assertPreserved(base_path(), $devMode);
                $run(['check-platform-reqs']);
                $recovered = $verification->run();
                if (!$verification::acceptable($recovered)) throw new \RuntimeException('Restored application verification failed');
                $restore->restore(base_path(), $workspace, $safety, $marker, true);
                if (app()->environment('production')) {
                    $history = Remediation::query()->useWritePdo()->findOrFail($this->id)->verification ?? [];
                    $history['recovery'] = $recovered;
                    Remediation::record($this->id, ['verification' => $history]);
                }
                $finish(app()->environment('production') ? 'recovered' : 'rolled_back',
                    'Verified snapshot restored. Application remains offline; review recovery evidence before returning to service.');
                // Retain marker for independent operator review and finalization.
            } catch (HistoryPersistenceFailure $error) {
                throw $error;
            } catch (\Throwable $recovery) {
                $finish('recovery_failed','Rollback failed at '.$stage.' and recovery failed. Stop application and inspect safety backup.');
            }
        } finally { try { $deployment->release(); } finally { $lock->release(); } }
    }
    public function failed(?\Throwable $e): void {
        if (!$e instanceof HistoryPersistenceFailure) {
            try {
                Remediation::interruptIfActive($this->id, 'Rollback interrupted. Keep traffic held and inspect the safety backup.');
            } catch (HistoryPersistenceFailure $error) {
                report($error);
            }
        }
    }
}
