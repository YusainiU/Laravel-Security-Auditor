<?php
require dirname(__DIR__).'/src/Reporting/BackupInventory.php';
use Simplydigital\SecurityAuditor\Reporting\BackupInventory;
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Backup assertion failed'); }
$root = sys_get_temp_dir().'/lsa-backup-'.bin2hex(random_bytes(8));
mkdir($root,0700); mkdir($root.'/test',0700);
try {
    $dir = $root.'/test';
    $inventory = new BackupInventory();
    check($inventory->inspect($root,'../test') === null);
    check($inventory->inspect($root,'test')['status'] === 'incomplete');
    file_put_contents($dir.'/composer.json','{"require":{}}');
    file_put_contents($dir.'/composer.lock','{"packages":[]}');
    check($inventory->inspect($root,'test')['status'] === 'unverified');
    file_put_contents($dir.'/checksums.json',json_encode(['composer.json'=>hash_file('sha256',$dir.'/composer.json'),'composer.lock'=>hash_file('sha256',$dir.'/composer.lock')]));
    check($inventory->inspect($root,'test')['status'] === 'verified');
    file_put_contents($dir.'/composer.json','{"require":{"a/b":"1"}}');
    check($inventory->inspect($root,'test')['status'] === 'mismatch');
    symlink($dir,$root.'/alias');
    check($inventory->inspect($root,'alias') === null);
    check($inventory->ids($root) === ['test']);
    echo "Backup inventory smoke checks passed\n";
} finally {
    if (is_link($root.'/alias')) unlink($root.'/alias');
    foreach (glob($root.'/test/*') as $file) unlink($file);
    rmdir($root.'/test'); rmdir($root);
}
