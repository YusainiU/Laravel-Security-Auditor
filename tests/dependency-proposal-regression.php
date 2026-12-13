<?php

// Real filesystem, locking, scanner and command with deterministic offline executables.
require __DIR__.'/../vendor/autoload.php';

use Illuminate\Container\Container;
use Simplydigital\SecurityAuditor\Commands\ProposeUpdatesCommand;
use Simplydigital\SecurityAuditor\Reporting\DeploymentLock;
use Symfony\Component\Console\Tester\CommandTester;

$root = sys_get_temp_dir().'/proposal-'.bin2hex(random_bytes(12));
if (!mkdir($root, 0700)) throw new RuntimeException();
$production = false;
$container = new class extends Container {
    public function runningUnitTests(): bool { return true; }
    public function runningInConsole(): bool { return true; }
    public function environment(string $name): bool { return $GLOBALS['production']; }
};
function app(): object { return $GLOBALS['container']; }
function base_path(string $file = ''): string { return $GLOBALS['root'].($file === '' ? '' : '/'.$file); }
function storage_path(string $file): string { return base_path('storage/'.$file); }
function config(string $key): mixed {
    return match ($key) {
        'security-auditor.executables.composer'=>base_path('composer'),
        'security-auditor.executables.npm'=>base_path('npm'),
        default=>null,
    };
}
$count = 0;
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    ++$GLOBALS['count'];
}
function propose(int $expected, bool $confirm = true): ?array {
    $cmd = new ProposeUpdatesCommand();
    $cmd->setLaravel(app());
    $tester = new CommandTester($cmd);
    $code = $tester->execute(['--isolated'=>$confirm]);
    check($code === $expected, 'Unexpected proposal result at line '.debug_backtrace()[0]['line'].' '.$tester->getDisplay());
    check(!str_contains($tester->getDisplay(), 'PRIVATE_DIAGNOSTIC'), 'Solver output disclosed');
    return $code === 0 ? json_decode($tester->getDisplay(), true, 16, JSON_THROW_ON_ERROR) : null;
}
try {
    $storage = storage_path('app/security-auditor');
    mkdir($storage.'/proposals', 0700, true);
    touch(DeploymentLock::path());
    $sources = [
        'composer.json'=>'{"name":"example/app"}',
        'composer.lock'=>'{"packages":[{"name":"simplydigital/laravel-security-auditor","version":"1.0.0"},{"name":"demo/library","version":"1.0.0"}]}',
        'package.json'=>'{"name":"demo"}',
        'package-lock.json'=>'{"lockfileVersion":3,"packages":{"node_modules/example":{"version":"1.0.0"}}}',
    ];
    foreach ($sources as $name=>$raw) file_put_contents(base_path($name), $raw);
    foreach (['node','npm','composer'] as $name) {
        file_put_contents(base_path($name), <<<'SH'
#!/bin/sh
set -eu
source_dir=$(dirname "$0")
test "$PWD" != "$source_dir" || exit 99
if [ "$1" = "--version" ]; then echo 11.19.1; exit 0; fi
echo PRIVATE_DIAGNOSTIC >&2
mode=$(cat "$source_dir/mode")
case "$*" in
    '--no-plugins --no-scripts audit --locked --format=json --no-interaction')
        if [ "$mode" = incomplete ]; then echo '{}'; exit 2; fi
        if [ "$mode" = clean ] || grep -q '1.0.1' composer.lock; then echo '{"advisories":{}}'; exit; fi
        echo '{"advisories":{"demo/library":[{"title":"Test"}]}}'; exit 1;;
    '--no-plugins --no-scripts --no-interaction update demo/library --with-all-dependencies --minimal-changes --no-install --no-audit')
        [ -z "${COMPOSER_AUTH+x}" ] || exit 92
        sed -i 's/"demo\/library","version":"1.0.0"/"demo\/library","version":"1.0.1"/' composer.lock
        if [ "$mode" = local-change ]; then sed -i 's/dev-main/dev-other/g' composer.lock; fi
        if [ "$mode" = local-drift ]; then echo '{}' >packages/Example/demo/composer.json; fi
        if [ -f packages/Example/demo/composer.json ]; then
            test "$GIT_CEILING_DIRECTORIES" = "$(dirname "$PWD")" || exit 93
        fi
        if [ "$mode" = auditor ]; then sed -i 's/1.0.0/2.0.0/g' composer.lock; fi
        if [ "$mode" = manifest ]; then echo '{}' >composer.json; fi
        if [ "$mode" = drift ]; then echo '{}' >"$source_dir/composer.json"; fi;;
    'audit --json --ignore-scripts')
        if [ "$mode" = clean ] || { [ "$mode" != remaining ] && grep -q '1.0.1' package-lock.json; }; then
            echo '{"vulnerabilities":{},"metadata":{"vulnerabilities":{"total":0}}}'; exit
        fi
        echo '{"vulnerabilities":{"example":{"name":"example"}},"metadata":{"vulnerabilities":{"total":1}}}'; exit 1;;
    'audit fix --package-lock-only --ignore-scripts --no-force')
        if [ "$mode" = fail ]; then exit 1; fi
        if [ "$mode" != unchanged ]; then sed -i 's/1.0.0/1.0.1/' package-lock.json; fi;;
    *) exit 98;;
esac
SH);
        chmod(base_path($name), 0700);
    }
    file_put_contents(base_path('mode'), 'update');
    propose(1); // No private solver directories.
    foreach (['composer','composer-cache','npm-cache'] as $name) mkdir($storage.'/'.$name, 0700);
    chmod($storage.'/npm-cache', 0755);
    propose(1);
    chmod($storage.'/npm-cache', 0700);
    propose(1, false);
    $production = true;
    propose(1);
    $production = false;
    $lock = new DeploymentLock();
    check($lock->acquire(DeploymentLock::path()), 'Competing lock unavailable');
    propose(1);
    $lock->release();
    touch(base_path('.npmrc'));
    propose(1);
    unlink(base_path('.npmrc'));
    foreach (['incomplete','auditor','manifest','drift','fail','unchanged','remaining'] as $bad) {
        file_put_contents(base_path('mode'), $bad);
        propose(1);
        file_put_contents(base_path('composer.json'), $sources['composer.json']);
    }
    check(glob($storage.'/proposals/*') === [], 'Partial proposal published');
    file_put_contents(base_path('mode'), 'update');
    $result = propose(0);
    check(array_keys($result['changed']) === ['composer.lock','package-lock.json'], 'Missing changes');
    $target = $storage.'/proposals/'.$result['id'];
    foreach ($sources as $name=>$raw) {
        check(file_get_contents(base_path($name)) === $raw && $result['before'][$name] === hash('sha256',$raw), 'Source mismatch');
        check(hash_file('sha256',$target.'/'.$name) === ($result['changed'][$name] ?? $result['before'][$name]), 'Artifact mismatch');
    }
    propose(1); // Never overwrite an earlier result.
    file_put_contents(base_path('mode'), 'clean');
    check(propose(0)['changed'] === [], 'Unexpected changes');
    unlink(base_path('package.json'));
    propose(1);
    unlink(base_path('package-lock.json'));
    file_put_contents(base_path('mode'), 'update');
    check(array_keys(propose(0)['changed']) === ['composer.lock'], 'Composer-only project');
    $path = 'packages/Example/demo';
    $file = $path.'/composer.json';
    mkdir(base_path($path), 0700, true);
    $repository = ['type'=>'path', 'url'=>$path, 'options'=>['symlink'=>true]];
    $manifest = ['repositories'=>[$repository]];
    $lockData = json_decode($sources['composer.lock'], true);
    $lockData['packages'][] = ['name'=>'example/demo','version'=>'dev-main','dist'=>['type'=>'path','url'=>$path]];
    file_put_contents(base_path('composer.lock'), json_encode($lockData, JSON_UNESCAPED_SLASHES));
    propose(1); // Undeclared path lock.
    file_put_contents(base_path('composer.json'), json_encode($manifest));
    propose(1); // Missing manifest.
    symlink(base_path('composer.json'), base_path($file));
    propose(1);
    unlink(base_path($file));
    file_put_contents(base_path($file), '{"name":"example/other"}');
    propose(1);
    file_put_contents(base_path($file), '{"name":"example/demo"}');
    file_put_contents(base_path($path.'/private.txt'), 'fixture');
    foreach (['local-change', 'local-drift'] as $mode) {
        file_put_contents(base_path('mode'), $mode);
        propose(1);
    }
    file_put_contents(base_path('mode'), 'update');
    $result = propose(0);
    $target = $storage.'/proposals/'.$result['id'];
    check($result['before'][$file] === hash_file('sha256', base_path($file)), 'Unbound local metadata');
    check(!file_exists($target.'/'.$path.'/private.txt'), 'Bundled source copied');
    check(array_keys($result['changed']) === ['composer.lock'], 'Unexpected package changes');
    echo "PASS: $count dependency proposal assertions\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
}
