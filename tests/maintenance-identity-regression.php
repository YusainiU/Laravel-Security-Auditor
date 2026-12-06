<?php

require_once __DIR__.'/../src/Reporting/WorkerPermissions.php';
require_once __DIR__.'/../src/Reporting/MaintenanceIdentity.php';

use Simplydigital\SecurityAuditor\Reporting\MaintenanceIdentity;

$dir = rtrim(sys_get_temp_dir(), '/').'/auditor-maintenance-'.bin2hex(random_bytes(16));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create test directory');
$path = $dir.'/down';
$count = 0;
$check = function (bool $ok, string $message) use (&$count): void {
    if (!$ok) throw new RuntimeException($message);
    $count++;
};
try {
    file_put_contents($path, '{"retry":60}');
    chmod($path, 0600);
    $digest = MaintenanceIdentity::capture($path);
    $check(strlen($digest) === 64, 'Invalid digest');
    $check(MaintenanceIdentity::matches($path, $digest), 'Stable identity rejected');
    $check(!MaintenanceIdentity::matches($path, 'invalid'), 'Invalid digest accepted');
    file_put_contents($path, '{"retry":61}');
    $check(!MaintenanceIdentity::matches($path, $digest), 'Changed content accepted');
    $digest = MaintenanceIdentity::capture($path);
    rename($path, $dir.'/original');
    file_put_contents($path, '{"retry":61}');
    chmod($path, 0600);
    $check(!MaintenanceIdentity::matches($path, $digest), 'Replacement accepted');
    unlink($path);
    $check(!MaintenanceIdentity::matches($path, $digest), 'Missing file accepted');
    symlink($dir.'/original', $path);
    $check(!MaintenanceIdentity::matches($path, $digest), 'Symlink accepted');
    unlink($path);
    link($dir.'/original', $path);
    $check(!MaintenanceIdentity::matches($path, $digest), 'Hard link accepted');
    unlink($path);
    file_put_contents($path, str_repeat('x', 65537));
    $check(!MaintenanceIdentity::matches($path, $digest), 'Oversized file accepted');
    file_put_contents($path, '');
    $check(!MaintenanceIdentity::matches($path, $digest), 'Empty file accepted');
    unlink($path);
    mkdir($path, 0700);
    $check(!MaintenanceIdentity::matches($path, $digest), 'Directory accepted');
} finally {
    foreach ([$path, $dir.'/original'] as $entry) {
        if (is_link($entry) || is_file($entry)) unlink($entry);
        elseif (is_dir($entry)) rmdir($entry);
    }
    rmdir($dir);
}
echo "PASS: ".$count." maintenance identity assertions\n";
