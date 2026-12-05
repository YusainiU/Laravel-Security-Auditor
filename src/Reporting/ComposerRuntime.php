<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Symfony\Component\Process\Process;

final class ComposerRuntime
{
    public static function version(string $binary, string $directory, array $environment): ?string
    {
        try {
            $process = new Process([$binary, '--no-plugins', '--no-scripts', '--no-ansi', '--version'], $directory, $environment, null, 15);
            $process->run();
            if ($process->isSuccessful() && preg_match('/^Composer version ([0-9]+\.[0-9]+\.[0-9]+(?:[-+][a-zA-Z0-9.-]+)?)(?:\s|$)/m', $process->getOutput(), $matches)) {
                return $matches[1];
            }
        } catch (\Throwable) {
            // Never expose process output or environment.
        }
        return null;
    }

    public static function diagnose(string $binary, string $directory, array $environment): string
    {
        try {
            $process = new Process([$binary, '--no-plugins', '--no-scripts', '--no-ansi', '--no-interaction', 'diagnose'], $directory, $environment, null, 120);
            $process->run();
            $output = $process->getOutput()."\n".$process->getErrorOutput();
            if (preg_match('/Checking Composer and its dependencies for vulnerabilities:\s*(?:FAIL|WARNING)/i', $output)) {
                return 'security_review_required';
            }
            if (!$process->hasBeenSignaled() && preg_match('/Checking Composer and its dependencies for vulnerabilities:\s*OK\b/i', $output)) {
                return $process->isSuccessful() ? 'reported_clean' : 'reported_clean_with_warnings';
            }
        } catch (\Throwable) {
            // An unavailable check must never be treated as clean.
        }
        return 'inconclusive';
    }
}
