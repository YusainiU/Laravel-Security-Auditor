<?php
require $argv[1] ?? __DIR__.'/../vendor/autoload.php';
foreach (['WorkerPermissions','DependencySnapshot'] as $class) {
    require_once __DIR__.'/../src/Reporting/'.$class.'.php';
}
use Simplydigital\SecurityAuditor\Reporting\DependencySnapshot;

$root = sys_get_temp_dir().'/auditor-snapshot-'.bin2hex(random_bytes(12));
mkdir($root,0700);
try {
    mkdir($root.'/source',0700);
    mkdir($root.'/backup',0700);
    file_put_contents($root.'/source/auth.json','synthetic-test-only');
    $snapshot = new DependencySnapshot();
    $rejected = false;
    try {
        $snapshot->create($root.'/source',$root.'/backup');
    } catch (RuntimeException $e) {
        $rejected = str_contains($e->getMessage(),'Potential credential file');
    }
    if (!$rejected || file_exists($root.'/backup/vendor')) {
        throw new RuntimeException('Credential snapshot was not safely rejected.');
    }
    mkdir($root.'/backup/vendor',0700);
    $file = $root.'/backup/vendor/auth.json';
    file_put_contents($file,'synthetic-test-only');
    chmod($file,0600);
    file_put_contents($root.'/backup/vendor-inventory.json',json_encode([
        'version'=>2,'entries'=>['auth.json'=>['type'=>'file','mode'=>0600,'bytes'=>filesize($file),'sha256'=>hash_file('sha256',$file)]],'linked'=>[],
    ],JSON_THROW_ON_ERROR));
    $snapshot->verify($root.'/backup');
    echo "Snapshot credential rejection and legacy verification passed.\n";
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) {
        if ($entry->isDir() && !$entry->isLink()) rmdir($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($root);
}
