<?php

namespace Simplydigital\SecurityAuditor\Reporting {
    function stat(string $path): array|false
    {
        $stat = \stat($path);
        // Simulate different owners/devices without elevated privileges or extra mounts.
        return $stat === false ? false : array_replace($stat, $GLOBALS['fixtureStatOverrides'][$path] ?? []);
    }
}

namespace {
    require __DIR__.'/../vendor/autoload.php';

    use Simplydigital\SecurityAuditor\Reporting\{BackupFailure, DependencySnapshot};

    function check(bool $ok, string $message): void
    {
        if (!$ok) throw new RuntimeException($message);
    }

    function rejects(callable $callback, string $reason, string $hint): void
    {
        try {
            $callback();
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== $reason) throw $e;
            $message = BackupFailure::runtimeStopMessage($e);
            check(str_contains($message, $hint) && str_contains($message, 'fresh preview and approval')
                && !str_contains($message, 'private-fixture'), 'Wrong or unsafe runtime failure diagnostic.');
            return;
        }
        throw new LogicException('Unsafe runtime permissions accepted.');
    }

    $root = realpath(sys_get_temp_dir()).'/auditor-runtime-'.bin2hex(random_bytes(12));
    $GLOBALS['fixtureStatOverrides'] = [];
    check(mkdir($root, 0700), 'Fixture unavailable.');
    try {
        foreach (['vendor/fixture', 'packages/private-fixture', 'backup', 'recovery'] as $dir) {
            mkdir($root.'/'.$dir, 0700, true);
        }
        file_put_contents($root.'/composer.json', json_encode(['repositories'=>[
            ['type'=>'path', 'url'=>'packages/private-fixture'],
        ]], JSON_THROW_ON_ERROR));
        file_put_contents($root.'/composer.lock', json_encode(['packages'=>[
            ['name'=>'fixture/package', 'dist'=>['type'=>'path', 'url'=>'packages/private-fixture']],
        ]], JSON_THROW_ON_ERROR));
        file_put_contents($root.'/packages/private-fixture/composer.json', '{"name":"fixture/package"}');
        $file = $root.'/packages/private-fixture/source.php';
        file_put_contents($file, 'fixture');
        chmod($file, 0640);
        symlink('../../packages/private-fixture', $root.'/vendor/fixture/package');

        $snapshot = new DependencySnapshot();
        [$entries, $linked] = $snapshot->preflight($root.'/vendor', $root.'/backup');
        $snapshot->create($root.'/vendor', $root.'/backup');
        $inspect = fn () => $snapshot->runtimePermissions($root, $entries, $linked, $root.'/recovery');
        $capture = fn () => $snapshot->captureRuntimePermissions($root, $root.'/backup', $root.'/recovery');
        $permissions = $inspect();
        check($permissions === $capture() && $permissions['packages/private-fixture/source.php'][1] === 0640
            && !isset($permissions['vendor/fixture/package']), 'Live and worker runtime permissions differ.');

        foreach (['composer.lock', 'vendor/fixture', 'packages/private-fixture/source.php'] as $relative) {
            $path = $root.'/'.$relative;
            $mode = fileperms($path) & 0777;
            foreach ([0020, 0002] as $bit) {
                chmod($path, $mode | $bit);
                rejects($inspect, 'Runtime dependency unsafe mode', 'group or other write');
                rejects($capture, 'Runtime dependency unsafe mode', 'group or other write');
                check((fileperms($path) & 0777) === ($mode | $bit), 'Permission check changed a file mode.');
            }
            chmod($path, $mode);
        }

        check(link($file, $root.'/hard-link'), 'Hard-link fixture unavailable.');
        rejects($inspect, 'Runtime dependency hard link', 'multiple hard links');
        rejects($capture, 'Runtime dependency hard link', 'multiple hard links');
        unlink($root.'/hard-link');

        $stat = \stat($file);
        foreach ([
            ['uid', $stat['uid'] + 1, 'Runtime dependency owner mismatch', 'another account'],
            ['dev', $stat['dev'] + 1, 'Runtime dependency device mismatch', 'different filesystem'],
        ] as [$field, $value, $reason, $hint]) {
            $GLOBALS['fixtureStatOverrides'][$file] = [$field => $value];
            rejects($inspect, $reason, $hint);
            rejects($capture, $reason, $hint);
        }
        unset($GLOBALS['fixtureStatOverrides'][$file]);
        rejects(fn () => $snapshot->runtimePermissions($root, $entries, $linked, $root.'/missing'),
            'Runtime recovery filesystem unavailable', 'recovery workspace');
        check($inspect() === $permissions && $capture() === $permissions, 'Corrected fixture did not pass.');
        $snapshot->verify($root.'/backup');
        echo "Runtime dependency mode, owner, filesystem, link and shared preflight checks passed.\n";
    } finally {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $entry) {
            $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($root);
    }
}
