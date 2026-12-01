<?php
// Run from package checkout after composer install: php tests/npm-runtime-smoke.php
require dirname(__DIR__).'/vendor/autoload.php';

use Simplydigital\SecurityAuditor\Scanners\NpmRuntime;

function config(string $key): mixed { return $GLOBALS['runtimeConfig'][$key] ?? null; }
function check(bool $condition): void { if (!$condition) throw new RuntimeException('Assertion failed'); }
$dir = sys_get_temp_dir().'/auditor-npm-'.bin2hex(random_bytes(8));
mkdir($dir, 0700);
$oldPath = getenv('PATH');
try {
    file_put_contents($dir.'/node', "#!/bin/sh\nprintf 'v22.21.0\\n'\n");
    file_put_contents($dir.'/npm', "#!/usr/bin/env node\n");
    chmod($dir.'/node', 0700);
    chmod($dir.'/npm', 0700);
    putenv('PATH=/usr/bin:/bin');
    $GLOBALS['runtimeConfig'] = ['security-auditor.executables.npm' => $dir.'/npm'];
    $resolver = new NpmRuntime();
    $runtime = $resolver->resolve();
    check($runtime['node'] === $dir.'/node');
    check(str_starts_with($runtime['environment']['PATH'], $dir.':'));
    check($resolver->versions($runtime, $dir) === ['node'=>'v22.21.0','npm'=>'v22.21.0']);
    $GLOBALS['runtimeConfig']['security-auditor.executables.node'] = $dir.'/missing';
    $rejected = false;
    try { $resolver->resolve(); } catch (RuntimeException $e) { $rejected = true; }
    check($rejected);
    echo "npm runtime smoke test passed\n";
} finally {
    $oldPath === false ? putenv('PATH') : putenv('PATH='.$oldPath);
    unlink($dir.'/node');
    unlink($dir.'/npm');
    rmdir($dir);
}
