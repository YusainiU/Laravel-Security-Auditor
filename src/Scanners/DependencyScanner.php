<?php

namespace Simplydigital\SecurityAuditor\Scanners;

use Symfony\Component\Process\Process;
use Symfony\Component\Process\ExecutableFinder;

final class DependencyScanner
{
    public function scan(string $name, string $directory): array
    {
        $error = static fn (string $message): array => [
            'status' => 'incomplete', 'code' => 2, 'findings' => [$message],
        ];
        if (!in_array($name, ['composer', 'npm'], true)) {
            return $error('Unknown scanner');
        }
        $lock = $name === 'composer' ? 'composer.lock' : 'package-lock.json';
        if (!is_file($directory.'/'.$lock)) {
            return $error('Missing '.$lock);
        }
        $args = $name === 'composer'
            ? ['composer', '--no-plugins', '--no-scripts', 'audit', '--locked', '--format=json', '--no-interaction']
            : ['npm', 'audit', '--json', '--ignore-scripts'];
        $configured = config('security-auditor.executables.'.$name);
        $binary = $configured ?: (new ExecutableFinder())->find($name);
        if (!is_string($binary) || !is_file($binary) || !is_executable($binary)) {
            return $error($name.' executable unavailable. Check the web process PATH or configure an absolute executable path.');
        }
        $args[0] = $binary;
        try {
            $process = new Process($args, $directory, null, null, 180);
            $process->run();
        } catch (\Throwable $e) {
            return $error('Audit process failed: '.get_class($e));
        }
        $output = $process->getOutput();
        try {
            $data = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $stderr = $process->getErrorOutput();
            $hint = match (true) {
                preg_match('/COMPOSER_HOME|HOME.*(?:not set|must be set)/i', $stderr) === 1 => 'Composer home directory is not configured.',
                preg_match('/permission denied|EACCES|EPERM/i', $stderr) === 1 => 'Process reported a permissions error.',
                preg_match('/not found|No such file/i', $stderr) === 1 => 'A required executable or file may be missing.',
                preg_match('/timed out|ENOTFOUND|ECONN|could not resolve/i', $stderr) === 1 => 'Process reported a possible network error.',
                default => 'Check executable environment and registry connectivity.',
            };
            return $error(sprintf('%s returned %s JSON (exit %s; stdout %d bytes; stderr %d bytes). %s',
                $name, trim($output) === '' ? 'empty' : 'invalid',
                $process->getExitCode() ?? 'unknown', strlen($output), strlen($stderr), $hint));
        }
        if (!is_array($data) || isset($data['error'])) {
            return $error('Invalid audit response');
        }
        if ($name === 'composer') {
            if (!isset($data['advisories']) || !is_array($data['advisories'])) {
                return $error('Missing advisory data');
            }
            $findings = $data['advisories'];
            if (!empty($data['abandoned'])) {
                $findings['abandoned'] = $data['abandoned'];
            }
        } else {
            if (!isset($data['vulnerabilities'], $data['metadata']['vulnerabilities']['total'])
                || !is_array($data['vulnerabilities'])) {
                return $error('Missing vulnerability data');
            }
            $findings = $data['vulnerabilities'];
            if ((int) $data['metadata']['vulnerabilities']['total'] > 0 && !$findings) {
                return $error('Inconsistent vulnerability data');
            }
        }
        if (!$process->isSuccessful() && !$findings) {
            return $error('Audit returned a nonzero exit code without findings');
        }
        return [
            'status' => $findings ? 'issues found' : 'passed',
            'code' => $findings ? 1 : 0,
            'findings' => $findings,
        ];
    }
}
