<?php
require_once __DIR__.'/../src/Reporting/WorkerPermissions.php';
require_once __DIR__.'/../src/Reporting/DependencySnapshot.php';
require_once __DIR__.'/../src/Reporting/ComposerPathLinks.php';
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
    mkdir($root.'/vendor/acme',0700,true);
    mkdir($root.'/packages/demo',0700,true);
    mkdir($root.'/third',0700);
    file_put_contents($root.'/composer.json',json_encode(['repositories'=>[['type'=>'path','url'=>'packages/demo','options'=>['symlink'=>true]]]]));
    file_put_contents($root.'/composer.lock',json_encode(['packages'=>[['name'=>'acme/demo','dist'=>['type'=>'path','url'=>'packages/demo']]]]));
    file_put_contents($root.'/packages/demo/composer.json','{"name":"acme/demo"}');
    symlink('../../packages/demo/',$root.'/vendor/acme/demo');
    $snapshot->create($root.'/vendor',$root.'/third');
    $snapshot->verify($root.'/third');
    if (is_link($root.'/third/vendor/acme/demo') || file_exists($root.'/third/vendor/acme/demo')) throw new RuntimeException('Live link copied');
    $linked = $root.'/third/linked-packages/'.hash('sha256','packages/demo').'/composer.json';
    file_put_contents($linked,'corrupted');
    $reject(fn() => $snapshot->verify($root.'/third'));
    mkdir($root.'/fourth',0700);
    symlink('/tmp',$root.'/vendor/acme/external');
    $reject(fn() => $snapshot->create($root.'/vendor',$root.'/fourth'));
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) {
        if ($entry->isLink() || !$entry->isDir()) unlink($entry->getPathname());
        else rmdir($entry->getPathname());
    }
    rmdir($root);
}
echo "Dependency snapshot smoke checks passed\n";
