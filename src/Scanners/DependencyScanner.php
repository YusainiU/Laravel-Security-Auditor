<?php

namespace Simplydigital\SecurityAuditor\Scanners;

use Symfony\Component\Process\Process;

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
        try {
            $process = new Process($args, $directory, null, null, 180);
            $process->run();
            $data = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            return $error('Audit execution or JSON parsing failed: '.get_class($e));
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
