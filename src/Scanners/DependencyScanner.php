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
        $runtime = null;
        $versions = [];
        if ($name === 'npm') {
            try {
                $resolver = new NpmRuntime();
                $runtime = $resolver->resolve();
                $versions = $resolver->versions($runtime, $directory);
            } catch (\RuntimeException $e) {
                return $error('Node/npm preflight failed. Check configured absolute paths, PATH and service permissions.');
            } catch (\Throwable $e) {
                return $error('Node/npm preflight execution failed: '.get_class($e));
            }
        }
        $configured = config('security-auditor.executables.'.$name);
        $binary = $runtime['binary'] ?? ($configured ?: (new ExecutableFinder())->find($name));
        if (!is_string($binary) || !is_file($binary) || !is_executable($binary)) {
            return $error($name.' executable unavailable. Check the web process PATH or configure an absolute executable path.');
        }
        $args[0] = $binary;
        try {
            $defaults = $name === 'composer'
                ? ['COMPOSER_HOME' => storage_path('app/security-auditor/composer'),
                   'COMPOSER_CACHE_DIR' => storage_path('app/security-auditor/composer-cache')]
                : ['npm_config_cache' => storage_path('app/security-auditor/npm-cache')];
            $environment = $name === 'composer'
                ? \Simplydigital\SecurityAuditor\Reporting\ComposerEnvironment::sanitized()
                : ($runtime['environment'] ?? []);
            foreach ($defaults as $key => $default) {
                $value = config('security-auditor.environment.'.$key) ?: $default;
                if (!is_string($value) || !str_starts_with($value, DIRECTORY_SEPARATOR)) {
                    return $error('Invalid absolute directory for '.$key);
                }
                if (!is_dir($value) && !@mkdir($value, 0700, true) && !is_dir($value)) {
                    return $error('Cannot create audit directory for '.$key);
                }
                if (!is_writable($value)) {
                    return $error('Audit directory is not writable for '.$key);
                }
                $environment[$key] = $value;
            }
            if ($name === 'composer' && !in_array(
                \Simplydigital\SecurityAuditor\Reporting\ComposerAuthentication::inspect($environment['COMPOSER_HOME']),
                ['absent', 'configured'], true
            )) {
                return $error('Composer authentication configuration unsafe. Check dedicated file permissions and JSON format.');
            }
            $process = new Process($args, $directory, $environment, null, 180);
            $process->run();
        } catch (\Throwable $e) {
            return $error('Audit process failed: '.get_class($e));
        }
        $output = $process->getOutput();
        try {
            $data = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $stderr = $process->getErrorOutput();
            $category = $name === 'composer'
                ? \Simplydigital\SecurityAuditor\Reporting\ComposerFailure::classify($stderr)
                : 'unknown';
            $hint = match (true) {
                $category !== 'unknown' => \Simplydigital\SecurityAuditor\Reporting\ComposerFailure::message($category),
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
            // npm reports one entry per affected package. Never coerce malformed totals to zero.
            if ($data['metadata']['vulnerabilities']['total'] !== count($findings)) {
                return $error('Inconsistent vulnerability data');
            }
            foreach ($findings as $package => $finding) {
                if (!is_array($finding) || ($finding['name'] ?? null) !== (string) $package || $package === '') {
                    return $error('Invalid npm package record');
                }
            }
        }
        if (!$process->isSuccessful() && !$findings) {
            return $error('Audit returned a nonzero exit code without findings');
        }
        return [
            'status' => $findings ? 'issues found' : 'passed',
            'code' => $findings ? 1 : 0,
            'findings' => $findings,
            'versions' => $versions,
        ];
    }
}
