<?php
require __DIR__.'/../src/Reporting/WorkerPermissions.php';
require __DIR__.'/../src/Reporting/DeploymentLock.php';

use Simplydigital\SecurityAuditor\Reporting\DeploymentLock;

$dir = sys_get_temp_dir().'/auditor-lock-'.bin2hex(random_bytes(16));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create test directory');
$path = $dir.'/lock';
$a = new DeploymentLock();
$b = new DeploymentLock();
$count = 0;
$check = function (bool $ok, string $message) use (&$count): void {
    if (!$ok) throw new RuntimeException($message);
    $count++;
};
try {
    touch($path);
    $check(!$a->held($path), 'Unacquired lock reported held');
    $check($a->acquire($path), 'Acquire failed');
    $check($a->held($path), 'Retained lock not recognized');
    $check(!$b->acquire($path), 'Competing lock accepted');
    $check(!$a->held($dir.'/other'), 'Wrong path accepted');
    rename($path, $dir.'/original');
    touch($path);
    $check(!$a->held($path), 'Replacement accepted');
    unlink($path);
    $check(!$a->held($path), 'Missing path accepted');
    rename($dir.'/original', $path);
    $check($a->held($path), 'Original identity not recognized');
    $a->release();
    $check(!$a->held($path), 'Released lock reported held');
    $check($b->acquire($path), 'Lock not available after release');
} finally {
    $a->release();
    $b->release();
    foreach ([$path, $dir.'/original'] as $file) {
        if (is_file($file)) unlink($file);
    }
    rmdir($dir);
}
echo "PASS: ".$count." deployment lock identity assertions\n";
