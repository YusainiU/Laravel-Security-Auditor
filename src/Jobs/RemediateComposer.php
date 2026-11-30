<?php
namespace Simplydigital\SecurityAuditor\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\ExecutableFinder;

final class RemediateComposer implements ShouldQueue
{
    use \Illuminate\Bus\Queueable;

    public int $tries = 1;
    public int $timeout = 1800;
    public bool $failOnTimeout = true;

    public function __construct(public string $id, public string $userId, public string $fingerprint) {}

    public static function fingerprint(): string
    {
        return hash('sha256', hash_file('sha256', base_path('composer.json')).hash_file('sha256', base_path('composer.lock')));
    }

    public function handle(DependencyScanner $scanner): void
    {
        $key = 'security-auditor:job:'.$this->id;
        $status = fn ($message) => Cache::put($key, $message, 86400);
        if (!config('security-auditor.remediation.enabled') || !app()->runningInConsole() || app()->environment('production')) {
            $status('Refused: remediation disabled or production environment.');
            return;
        }
        $provider = auth()->guard()->getProvider();
        $user = $provider->retrieveById($this->userId);
        if (!$user || !Gate::forUser($user)->allows('run-security-remediation') || !Gate::forUser($user)->allows('run-security-audit')) {
            $status('Refused: authorization revoked.');
            return;
        }
        $lock = Cache::lock('security-auditor:web-audit', 1900);
        if (!$lock->get()) { $status('Busy; submit again.'); return; }
        $backup = null;
        $changed = false;
        try {
            $status('Checking dependencies');
            if (self::fingerprint() !== $this->fingerprint) throw new \RuntimeException('Stale manifests');
            $result = $scanner->scan('composer', base_path());
            if ($result['code'] === 2) throw new \RuntimeException('Audit incomplete');
            $packages = array_values(array_filter(array_keys($result['findings']), fn ($p) => is_string($p) && preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $p)));
            if (!$packages) { $status('No actionable advisories.'); return; }
            $binary = config('security-auditor.executables.composer') ?: (new ExecutableFinder())->find('composer');
            if (!is_string($binary) || !is_executable($binary)) throw new \RuntimeException('Composer unavailable');
            $args = [$binary, '--no-plugins', '--no-scripts'];
            $run = function (array $command, int $timeout = 300): void {
                $p = new Process($command, base_path(), null, null, $timeout);
                $p->disableOutput();
                $p->mustRun();
            };
            $update = [...$args, 'update', ...$packages, '--with-all-dependencies', '--minimal-changes', '--no-interaction'];
            $run([...$update, '--dry-run']);
            if (self::fingerprint() !== $this->fingerprint) throw new \RuntimeException('Stale manifests');
            $backup = storage_path('app/security-auditor/backups/'.$this->id);
            if (!mkdir($backup, 0700, true)) throw new \RuntimeException('Backup directory unavailable');
            foreach (['composer.json','composer.lock'] as $file) {
                if (!copy(base_path($file), $backup.'/'.$file) || !chmod($backup.'/'.$file, 0600)) throw new \RuntimeException('Backup failed');
            }
            $status('Applying updates; backup ID '.$this->id);
            $changed = true;
            $run($update);
            $status('Verifying updated dependencies');
            $after = $scanner->scan('composer', base_path());
            if ($after['code'] !== 0) throw new \RuntimeException('Post-update audit not clean');
            $run([...$args, 'check-platform-reqs']);
            $status('Completed: audit clean and platform requirements passed. Run application tests before deployment.');
        } catch (\Throwable $e) {
            if (!$changed) { $status('Stopped before update. Review CLI configuration and audit.'); return; }
            try {
                foreach (['composer.json','composer.lock'] as $file) {
                    if (!copy($backup.'/'.$file, base_path($file))) throw new \RuntimeException('Restore failed');
                }
                $run([...$args, 'install', '--no-interaction']);
                $status('Update failed verification; manifests restored and Composer install completed. Run application tests.');
            } catch (\Throwable $restore) {
                $status('Recovery failed. Stop using application; manually restore backup '.$this->id);
            }
        } finally {
            $lock->release();
        }
    }

    public function failed(?\Throwable $e): void
    {
        Cache::put('security-auditor:job:'.$this->id, 'Worker interrupted. Check backup '.$this->id.' and recover manually before retrying.', 86400);
    }
}
