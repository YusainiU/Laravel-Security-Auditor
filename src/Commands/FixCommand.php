<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Simplydigital\SecurityAuditor\Reporting\{ComposerInstallMode, ComposerFailure, ResolutionPlan};
use Symfony\Component\Process\ExecutableFinder;

final class FixCommand extends Command
{
    protected $signature = 'security:fix {--composer : Preview Composer remediation} {--npm : Preview npm remediation} {--apply : Reserved; mutation disabled}';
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
            $this->error('Use the reviewed remediation workflow to apply dependency changes.');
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
            ? [$binary, '--no-plugins', '--no-scripts', '--no-ansi', 'update', ...$packages, '--with-all-dependencies', '--minimal-changes', '--no-interaction']
            : [$binary, 'audit', 'fix', '--ignore-scripts', '--package-lock-only'];
        if ($name === 'npm') {
            $runtime['environment']['npm_config_cache'] = config('security-auditor.environment.npm_config_cache')
                ?: storage_path('app/security-auditor/npm-cache');
        } else {
            $runtime['environment']['SHELL_VERBOSITY'] = '0';
        }
        $this->line('Checking dependency resolution in dry-run mode.');
        if (!$this->runProcess([...$args, '--dry-run'], $runtime['environment'] ?? null, $name)) return 2;
        return 0;
    }

    private function runProcess(array $args, ?array $environment, string $name): bool
    {
        try {
            $process = new Process($args, base_path(), $environment, null, 600);
            $process->run();
            $output = $process->getErrorOutput()."\n".$process->getOutput();
            if (!$process->isSuccessful()) {
                $this->error($name === 'composer' ? ComposerFailure::message(ComposerFailure::classify($output)) : 'npm dry-run returned a nonzero exit. Findings may remain or resolution may have failed. No update applied.');
                return false;
            }
            if ($name === 'composer') {
                try {
                    $operations = ResolutionPlan::operationsFromDryRun($output);
                } catch (\RuntimeException $e) {
                    $this->error($e->getMessage().' No update applied.');
                    return false;
                }
                $this->info($operations
                    ? 'Composer dry-run passed. No update applied. Review the lockfile changes in the protected web preview.'
                    : 'No Composer lockfile changes proposed. Review the remaining audit findings.');
            } else {
                $this->info('npm dry-run passed. No update applied. Review fixAvailable in the npm audit results.');
            }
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
