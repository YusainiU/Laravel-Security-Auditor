<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Simplydigital\SecurityAuditor\Reporting\{ComposerInstallMode, ComposerFailure};
use Symfony\Component\Process\ExecutableFinder;

final class FixCommand extends Command
{
    protected $signature = 'security:fix {--composer : Preview or remedy Composer advisories} {--npm : Preview npm remediation} {--apply : Reserved; mutation disabled}';
    protected $description = 'Preview dependency remediation without applying updates';

    public function handle(DependencyScanner $scanner): int
    {
        if ($this->option('composer') === $this->option('npm')) {
            $this->error('Select exactly one of --composer or --npm.');
            return 2;
        }
        $name = $this->option('npm') ? 'npm' : 'composer';
        if ($name === 'npm' && $this->option('apply')) {
            $this->error('NPM apply is not implemented. Use preview only.');
            return 2;
        }
        if ($this->option('apply')) {
            $this->error('Direct CLI mutation disabled during live recovery integration. Use the protected background workflow in non-production.');
            return 2;
        }
        $result = $scanner->scan($name, base_path());
        if ($result['code'] === 2) {
            $this->error('Audit incomplete; remediation refused.');
            return 2;
        }
        $packages = array_keys($result['findings']);
        if ($name === 'composer') {
            $packages = array_values(array_filter($packages, fn ($p) => is_string($p) && preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $p)));
        }
        if (!$packages) {
            $this->info('No actionable vulnerability records. Abandoned packages require manual review.');
            return $result['code'];
        }
        try {
            $runtime = $name === 'npm' ? app(\Simplydigital\SecurityAuditor\Scanners\NpmRuntime::class)->resolve() : ['environment' => ComposerInstallMode::environment(ComposerInstallMode::detect(base_path()))];
        } catch (\Throwable $e) {
            $this->error('Preview runtime unavailable. Check executable paths, installation metadata and private Composer directories.');
            return 2;
        }
        $binary = $runtime['binary'] ?? (config('security-auditor.executables.'.$name) ?: (new ExecutableFinder())->find($name));
        if (!is_string($binary) || !is_executable($binary)) return 2;
        $args = $name === 'composer'
            ? [$binary, '--no-plugins', '--no-scripts', 'update', ...$packages, '--with-all-dependencies', '--minimal-changes', '--no-interaction']
            : [$binary, 'audit', 'fix', '--ignore-scripts'];
        $this->line('Previewing proposed changes:');
        if (!$this->runProcess([...$args, '--dry-run'], $runtime['environment'] ?? null, $name)) return 2;
        return 0;
    }

    private function runProcess(array $args, ?array $environment, string $name): bool
    {
        try {
            $process = new Process($args, base_path(), $environment, null, 600);
            $process->run();
            if (!$process->isSuccessful()) {
                $this->error($name === 'composer' ? ComposerFailure::message(ComposerFailure::classify($process->getOutput().' '.$process->getErrorOutput())) : 'NPM preview failed. Review repository and runtime configuration privately.');
                return false;
            }
            $this->info('Dependency resolution dry-run passed; no update applied. Review a protected web preview for recognized Composer operations.');
            return true;
        } catch (ProcessTimedOutException) {
            $this->error('Dependency preview timed out.');
            return false;
        } catch (\Throwable $e) {
            $this->error('Dependency preview failed. Review configuration privately.');
            return false;
        }
    }
}
