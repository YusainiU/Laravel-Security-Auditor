<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\ComposerInstallMode;
use Simplydigital\SecurityAuditor\Reporting\ComposerRuntime;
use Symfony\Component\Process\ExecutableFinder;

final class ComposerDoctorCommand extends Command
{
    protected $signature = 'security:composer-doctor';
    protected $description = 'Check Composer executable security diagnostics without installing dependencies';

    public function handle(): int
    {
        try {
            $binary = config('security-auditor.executables.composer') ?: (new ExecutableFinder())->find('composer');
            if (!is_string($binary) || !is_file($binary) || !is_executable($binary)) {
                $this->error('Composer executable unavailable.');
                return 1;
            }
            $environment = ComposerInstallMode::environment(true);
            $version = ComposerRuntime::version($binary, base_path(), $environment);
            $result = ComposerRuntime::diagnose($binary, base_path(), $environment);
            $this->line('Composer version: '.($version ?? 'unknown'));
            $this->line('Runtime security: '.$result);
            return $version !== null && $result === 'reported_clean' ? 0 : 1;
        } catch (\Throwable) {
            $this->error('Composer diagnostic unavailable. Review private runtime directories and authentication.');
            return 1;
        }
    }
}
