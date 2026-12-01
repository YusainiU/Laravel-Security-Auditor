<?php

namespace Simplydigital\SecurityAuditor\Scanners;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class NpmRuntime
{
    public function resolve(): array
    {
        $finder = new ExecutableFinder();
        $npm = config('security-auditor.executables.npm') ?: $finder->find('npm');
        $this->validate($npm, 'npm');
        $node = config('security-auditor.executables.node');
        if (!$node) {
            $sibling = dirname($npm).'/node';
            $node = is_file($sibling) && is_executable($sibling) ? $sibling : $finder->find('node');
        }
        $this->validate($node, 'Node.js');
        if (basename($node) !== 'node') {
            throw new \RuntimeException('Configure the Node.js executable named node.');
        }
        $path = implode(PATH_SEPARATOR, array_unique([dirname($node), dirname($npm), '/usr/bin', '/bin']));
        return ['node' => $node, 'binary' => $npm, 'environment' => ['PATH' => $path, 'NODE_OPTIONS' => false, 'NODE_PATH' => false]];
    }

    private function validate(mixed $path, string $name): void
    {
        if (!is_string($path) || !str_starts_with($path, '/') || str_contains($path, PATH_SEPARATOR)
            || !is_file($path) || !is_executable($path)) {
            throw new \RuntimeException($name.' executable unavailable. Configure an accessible absolute path in security-auditor.executables.');
        }
    }

    public function versions(array $runtime, string $directory): array
    {
        $versions = [];
        foreach (['node' => $runtime['node'], 'npm' => $runtime['binary']] as $name => $binary) {
            $process = new Process([$binary, '--version'], $directory, $runtime['environment'], null, 10);
            $process->run();
            $version = trim($process->getOutput());
            if (!$process->isSuccessful() || !preg_match('/^v?\d+\.\d+\.\d+(?:[-+][a-zA-Z0-9.+-]+)?$/D', $version)) {
                throw new \RuntimeException($name.' version preflight failed. Check executable paths and service permissions.');
            }
            $versions[$name] = $version;
        }
        return $versions;
    }
}
