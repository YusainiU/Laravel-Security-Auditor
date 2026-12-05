<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\{ComposerInstallMode,ComposerFailure};
use Symfony\Component\Process\{Process,ExecutableFinder};
use Symfony\Component\Process\Exception\ProcessTimedOutException;

final class ComposerRepositoryCommand extends Command
{
    protected $signature = 'security:composer-repository {package? : Locked package to preview} {--initialize : Create missing minimal isolated composer.json only}';
    protected $description = 'Explicitly initialize isolated Composer configuration or check repository resolution without applying updates';

    public function handle(): int
    {
        try {
            $environment = ComposerInstallMode::environment(ComposerInstallMode::detect(base_path()));
            if ($this->option('initialize')) {
                if ($this->argument('package')) return 1;
                $path = $environment['COMPOSER_HOME'].'/composer.json';
                if (is_link($path)) throw new \RuntimeException('Unsafe configuration');
                if (file_exists($path)) {
                    if (!is_file($path)) throw new \RuntimeException('Unsafe configuration');
                    $this->info('Existing isolated Composer configuration preserved.');
                    return 0;
                }
                $old = umask(0077);
                try { $file = @fopen($path,'x'); } finally { umask($old); }
                if (!$file) throw new \RuntimeException('Cannot initialize configuration');
                try { if (fwrite($file,"{}\n") !== 3) throw new \RuntimeException('Incomplete configuration'); }
                finally { fclose($file); }
                $this->info('Minimal isolated Composer configuration created.');
                return 0;
            }
            $package = $this->argument('package');
            if (!is_string($package) || !preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D',$package)) {
                $this->error('Specify one locked Composer package.');
                return 1;
            }
            $lock = json_decode(file_get_contents(base_path('composer.lock')),true,512,JSON_THROW_ON_ERROR);
            if (!in_array($package,array_column(array_merge($lock['packages']??[],$lock['packages-dev']??[]),'name'),true)) {
                $this->error('Package is not present in composer.lock.');
                return 1;
            }
            $binary = config('security-auditor.executables.composer') ?: (new ExecutableFinder())->find('composer');
            if (!is_string($binary) || !is_file($binary) || !is_executable($binary)) throw new \RuntimeException('Executable unavailable');
            $this->line('Repository resolution check; maximum 180 seconds. No dependency update will be applied.');
            $process = new Process([$binary,'--no-plugins','--no-scripts','update',$package,'--with-all-dependencies','--minimal-changes','--no-interaction','--dry-run'],base_path(),$environment,null,180);
            $process->run();
            if (!$process->isSuccessful()) {
                $this->error(ComposerFailure::message(ComposerFailure::classify($process->getErrorOutput()."\n".$process->getOutput())));
                return 1;
            }
            $this->info('Repository resolution dry-run passed. This is not remediation approval or proof of fresh remote authentication.');
            return 0;
        } catch (ProcessTimedOutException) {
            $this->error(ComposerFailure::message('timeout'));
            return 1;
        } catch (\Throwable) {
            $this->error('Repository check unavailable. Review isolated configuration privately.');
            return 1;
        }
    }
}
