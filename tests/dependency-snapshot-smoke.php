<?php
require_once __DIR__.'/../src/Reporting/WorkerPermissions.php';
require_once __DIR__.'/../src/Reporting/DependencySnapshot.php';
use Simplydigital\SecurityAuditor\Reporting\DependencySnapshot;

$root = realpath(sys_get_temp_dir()).'/security-snapshot-'.bin2hex(random_bytes(8));
mkdir($root,0700);
$reject = static function(callable $fn): void {
    try { $fn(); } catch (RuntimeException) { return; }
    throw new RuntimeException('Invalid snapshot accepted');
};
try {
    mkdir($root.'/source',0700);
    mkdir($root.'/source/empty',0700);
    mkdir($root.'/backup',0700);
    file_put_contents($root.'/source/file.php','original');
    chmod($root.'/source/file.php',0755);
    $snapshot = new DependencySnapshot();
    $snapshot->create($root.'/source',$root.'/backup');
    $snapshot->verify($root.'/backup');
    $file = $root.'/backup/vendor/file.php';
    file_put_contents($file,'corrupt!');
    $reject(fn() => $snapshot->verify($root.'/backup'));
    file_put_contents($file,'original');
    $snapshot->verify($root.'/backup');
    unlink($file);
    $reject(fn() => $snapshot->verify($root.'/backup'));
    symlink($root.'/source/file.php',$root.'/source/link');
    mkdir($root.'/second',0700);
    $reject(fn() => $snapshot->create($root.'/source',$root.'/second'));
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) {
        if ($entry->isLink() || !$entry->isDir()) unlink($entry->getPathname());
        else rmdir($entry->getPathname());
    }
    rmdir($root);
}
echo "Dependency snapshot smoke checks passed\n";
