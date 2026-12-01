<?php
require_once __DIR__.'/../src/Reporting/WorkerPermissions.php';
use Simplydigital\SecurityAuditor\Reporting\WorkerPermissions;

$root = realpath(sys_get_temp_dir()).'/security-auditor-permissions-'.bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) throw new RuntimeException('Fixture creation failed');
try {
    file_put_contents($root.'/manifest', '{}');
    symlink($root.'/manifest', $root.'/link');
    $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
    if (!WorkerPermissions::safePath($root.'/manifest')
        || WorkerPermissions::safePath($root.'/link')
        || WorkerPermissions::safePath($root.'/../missing')
        || WorkerPermissions::safePath('relative')
        || WorkerPermissions::safePath($root.'/missing')) {
        throw new RuntimeException('Safe path checks failed');
    }
    if ($uid !== null && !WorkerPermissions::privateDirectory($root, $uid)) {
        throw new RuntimeException('Private directory rejected');
    }
    chmod($root, 0755);
    clearstatcache(true);
    if (WorkerPermissions::privateDirectory($root, $uid)) {
        throw new RuntimeException('Non-private directory accepted');
    }
} finally {
    unlink($root.'/link');
    unlink($root.'/manifest');
    rmdir($root);
}
echo "Worker permissions smoke checks passed\n";
