<?php

require __DIR__.'/../vendor/autoload.php';

use Simplydigital\SecurityAuditor\Reporting\{BackupFailure, BackupInventory, ComposerEnvironment, ComposerPathLinks, DependencySnapshot, InstallationDoctor};
use Symfony\Component\Process\{ExecutableFinder, Process};

function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

function writeJson(string $file, array $data): void
{
    file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR));
}

function refuses(callable $check, string $expected): void
{
    try {
        $check();
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== $expected) throw $error;
        return;
    }
    throw new LogicException('Unsupported dependency configuration accepted.');
}

$root = realpath(sys_get_temp_dir()).'/auditor-path-repo-'.bin2hex(random_bytes(12));
check(mkdir($root, 0700), 'Fixture unavailable.');
try {
    $app = $root.'/app';
    $packages = [
        'fixture/explicit' => 'packages/Explicit',
        'fixture/implicit' => 'packages/Implicit',
        'fixture/wildcard' => 'packages/Wild/Local',
        'fixture/mirrored' => 'packages/Mirrored',
    ];
    foreach ($packages as $name => $path) {
        mkdir($app.'/'.$path, 0700, true);
        writeJson($app.'/'.$path.'/composer.json', ['name' => $name, 'version' => '1.0.0']);
        file_put_contents($app.'/'.$path.'/fixture.txt', 'original');
    }
    $manifest = [
        'name' => 'fixture/app',
        'require' => array_fill_keys(array_keys($packages), '1.0.0'),
        'repositories' => [
            ['type' => 'path', 'url' => 'packages/Explicit', 'options' => ['symlink' => true]],
            ['type' => 'path', 'url' => 'packages/Implicit'],
            ['type' => 'path', 'url' => './packages/Wild/L?c*/', 'only' => ['fixture/*']],
            ['type' => 'path', 'url' => 'packages/Mirrored', 'options' => ['symlink' => false]],
            ['packagist.org' => false],
        ],
    ];
    writeJson($app.'/composer.json', $manifest);
    mkdir($root.'/home', 0700);
    mkdir($root.'/cache', 0700);
    $composer = (new ExecutableFinder())->find('composer');
    check($composer !== null, 'Composer unavailable.');
    $environment = array_replace(ComposerEnvironment::sanitized(), [
        'COMPOSER_HOME' => $root.'/home', 'COMPOSER_CACHE_DIR' => $root.'/cache', 'COMPOSER_DISABLE_NETWORK' => '1',
    ]);
    (new Process([$composer, '--no-plugins', '--no-scripts', '--no-interaction', 'update', '--no-audit'], $app, $environment, null, 60))->mustRun();

    $vendor = $app.'/vendor';
    foreach (['explicit', 'implicit', 'wildcard'] as $name) {
        check(is_link($vendor.'/fixture/'.$name), 'Composer did not symlink fixture/'.$name);
    }
    check(!is_link($vendor.'/fixture/mirrored'), 'Composer symlinked a mirror-only package.');

    $lock = json_decode(file_get_contents($app.'/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
    $entries = array_column($lock['packages'], null, 'name');
    check(($entries['fixture/implicit']['transport-options'] ?? null) === ['relative' => true]
        && $entries['fixture/implicit']['dist']['url'] === 'packages/Implicit', 'Unexpected implicit Composer lock metadata.');
    $links = new ComposerPathLinks();
    check($links->resolve($vendor, 'fixture/explicit')['target'] === 'packages/Explicit', 'Explicit Composer link rejected.');
    check($links->resolve($vendor, 'fixture/implicit')['target'] === 'packages/Implicit', 'Implicit Composer link rejected.');
    check($links->resolve($vendor, 'fixture/wildcard')['target'] === 'packages/Wild/Local', 'Wildcard Composer link rejected.');
    echo "PASS Composer-generated explicit, implicit, wildcard and mirrored installations\n";
    $paths = [$app.'/composer.json', $app.'/composer.lock'];
    $original = array_map('file_get_contents', $paths);
    $fingerprints = array_map(static fn (string $path): string => hash_file('sha256', $path), $paths);
    $backups = $root.'/backups';
    mkdir($backups, 0700);
    $snapshot = new DependencySnapshot();
    $live = $snapshot->liveDigest($vendor);
    check(InstallationDoctor::dependencySnapshot($vendor, $backups, true)['status'] === 'pass', 'Doctor rejected installed fixtures.');
    check(scandir($backups) === ['.', '..'] && $snapshot->liveDigest($vendor) === $live, 'Doctor changed dependency or backup data.');

    foreach ([
        ['packages/Other/*', 'Composer path repository mismatch'],
        ['packages/Wild/*/*', 'Composer path repository mismatch'],
        ['./packages/Wild/L?c*/', 'Composer package link disabled'],
        ['packages/Wild/../Wild/*', 'Composer path repository mismatch'],
        [$app.'/packages/Wild/*', 'Composer path repository mismatch'],
        ['packages/Wild/{Local,Other}', 'Composer path repository mismatch'],
        ['https://user:synthetic-secret@example.test/*', 'Composer path repository mismatch'],
    ] as [$url, $error]) {
        $modified = $manifest;
        $modified['repositories'][2]['url'] = $url;
        if ($error === 'Composer package link disabled') {
            $modified['repositories'][2]['options'] = ['symlink' => false];
            $modified['repositories'][] = ['type' => 'path', 'url' => 'packages/Wild/*'];
        }
        writeJson($paths[0], $modified);
        refuses(fn () => $links->resolve($vendor, 'fixture/wildcard'), $error);
        foreach ([false, true] as $enabled) {
            $doctor = InstallationDoctor::dependencySnapshot($vendor, $backups, $enabled);
            check($doctor['status'] === ($enabled ? 'fail' : 'warning') && $doctor['hint'] === BackupFailure::reason(new RuntimeException($error)),
                'Doctor did not report the expected sanitized snapshot category.');
            check(!str_contains($doctor['hint'], $app) && !str_contains($doctor['hint'], 'synthetic-secret')
                && scandir($backups) === ['.', '..'], 'Doctor exposed private data or wrote a backup.');
        }
    }
    $modified = $manifest;
    $modified['repositories'][2]['exclude'] = ['fixture/wildcard'];
    writeJson($paths[0], $modified);
    refuses(fn () => $links->resolve($vendor, 'fixture/wildcard'), 'Composer path repository mismatch');
    file_put_contents($paths[0], $original[0]);

    $modified = $manifest;
    $modified['repositories'][1]['url'] = './packages//Implicit/.';
    writeJson($paths[0], $modified);
    foreach ([
        ['url' => './packages/Implicit/', 'result' => null],
        ['url' => 'packages/Other', 'result' => 'Composer path lock mismatch'],
        ['url' => 'packages/*', 'result' => 'Composer path lock mismatch'],
        ['url' => 'packages/Other/../Implicit', 'result' => 'Composer path lock mismatch'],
        ['type' => 'zip', 'result' => 'Composer path lock mismatch'],
        ['duplicate' => true, 'result' => 'Composer path lock mismatch'],
        ['transport' => ['relative' => false], 'result' => 'Composer path lock mismatch'],
        ['transport' => ['relative' => true, 'symlink' => false], 'result' => 'Composer package link disabled'],
    ] as $case) {
        $modified = $lock;
        foreach ($modified['packages'] as &$entry) {
            if ($entry['name'] !== 'fixture/implicit') continue;
            foreach (['type', 'url'] as $field) {
                if (isset($case[$field])) $entry['dist'][$field] = $case[$field];
            }
            if (isset($case['transport'])) $entry['transport-options'] = $case['transport'];
        }
        unset($entry);
        if (isset($case['duplicate'])) $modified['packages-dev'][] = $entries['fixture/implicit'];
        writeJson($paths[1], $modified);
        if ($case['result'] === null) {
            check($links->resolve($vendor, 'fixture/implicit')['target'] === 'packages/Implicit', 'Safe relative path rejected.');
        } else {
            refuses(fn () => $links->resolve($vendor, 'fixture/implicit'), $case['result']);
        }
    }
    foreach ($paths as $i => $path) file_put_contents($path, $original[$i]);
    writeJson($app.'/packages/Implicit/composer.json', ['name' => 'fixture/other']);
    refuses(fn () => $links->resolve($vendor, 'fixture/implicit'), 'Package name mismatch');
    writeJson($app.'/packages/Implicit/composer.json', ['name' => 'fixture/implicit', 'version' => '1.0.0']);

    mkdir($root.'/external', 0700);
    symlink('../../../external', $vendor.'/fixture/external');
    refuses(fn () => $snapshot->preflight($vendor, $backups), 'Unsafe local package target');
    unlink($vendor.'/fixture/external');
    symlink('fixture.txt', $app.'/packages/Implicit/internal-link');
    refuses(fn () => $snapshot->preflight($vendor, $backups), 'Nested snapshot link');
    unlink($app.'/packages/Implicit/internal-link');
    check(array_map(static fn (string $path): string => hash_file('sha256', $path), $paths) === $fingerprints
        && $snapshot->liveDigest($vendor) === $live, 'Fixture dependencies changed during preflight.');
    echo "PASS repository, lock, identity, external and nested link refusal and read-only diagnostics\n";

    $backup = $backups.'/test-backup';
    mkdir($backup, 0700);
    $checksums = [];
    foreach ($paths as $i => $path) {
        copy($path, $backup.'/'.basename($path));
        $checksums[basename($path)] = $fingerprints[$i];
    }
    writeJson($backup.'/checksums.json', $checksums);
    $snapshot->create($vendor, $backup);
    $snapshot->verify($backup);
    $snapshot->assertMatchesLive($vendor, $backup);
    check((new BackupInventory())->inspect($backups, 'test-backup')['status'] === 'verified', 'Backup manifests did not verify.');
    $stage = $root.'/restore-'.str_repeat('a', 32);
    $snapshot->stage($backup, $stage);
    check($snapshot->liveDigest($stage.'/vendor') === $live, 'Staged recovery differs from snapshot or link topology.');
    check($snapshot->liveDigest($vendor) === $live, 'Staging changed live dependencies.');
    $linkedFile = $backup.'/linked-packages/'.hash('sha256', $packages['fixture/implicit']).'/fixture.txt';
    file_put_contents($linkedFile, 'changed');
    refuses(fn () => $snapshot->verify($backup), 'Linked backup verification failed');
    echo "PASS verified Composer dependency snapshot, staged recovery and linked checksum refusal\n";
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($root);
}
