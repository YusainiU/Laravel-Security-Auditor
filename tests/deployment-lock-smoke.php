<?php
require_once __DIR__.'/../src/Reporting/WorkerPermissions.php';
require_once __DIR__.'/../src/Reporting/DeploymentLock.php';
use Simplydigital\SecurityAuditor\Reporting\DeploymentLock;

$dir = realpath(sys_get_temp_dir()).'/security-lock-'.bin2hex(random_bytes(8));
mkdir($dir, 0700);
$path = $dir.'/deployment.lock';
touch($path);
$a = new DeploymentLock();
$b = new DeploymentLock();
try {
    if (!$a->acquire($path) || $b->acquire($path)) throw new RuntimeException('Exclusive lock failed');
    $a->release();
    if (!$b->acquire($path)) throw new RuntimeException('Reacquisition failed');
    $b->release();
    symlink($path, $dir.'/link');
    foreach ([$dir.'/link', $dir.'/missing'] as $unsafe) {
        $rejected = false;
        try { $a->acquire($unsafe); } catch (RuntimeException) { $rejected = true; }
        if (!$rejected) throw new RuntimeException('Unsafe lock accepted');
    }
} finally {
    $a->release();
    $b->release();
    if (is_link($dir.'/link')) unlink($dir.'/link');
    unlink($path);
    rmdir($dir);
}
echo "Deployment lock smoke checks passed\n";
