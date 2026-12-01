<?php
require dirname(__DIR__).'/src/Reporting/BackupInventory.php';
require dirname(__DIR__).'/src/Reporting/ManifestRestore.php';
use Simplydigital\SecurityAuditor\Reporting\ManifestRestore as Restore;
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Restore assertion failed'); }
function rejects(callable $fn): void { try { $fn(); } catch (RuntimeException $e) { return; } throw new RuntimeException('Expected rejection'); }
$root = sys_get_temp_dir().'/lsa-restore-'.bin2hex(random_bytes(8));
mkdir($root,0700);
foreach (['source','safety','app'] as $dir) mkdir($root.'/'.$dir,0700);
$old = ['composer.json'=>'{"require":{"example/package":"1"}}','composer.lock'=>'{"packages":[{"name":"example/package","version":"1"}]}'];
$new = ['composer.json'=>'{"require":{"example/package":"2"}}','composer.lock'=>'{"packages":[{"name":"example/package","version":"2"}]}'];
function fixture(string $dir,array $data): array {
    $hashes = [];
    foreach ($data as $name=>$raw) { file_put_contents($dir.'/'.$name,$raw); $hashes[$name]=hash('sha256',$raw); }
    file_put_contents($dir.'/checksums.json',json_encode($hashes));
    return array_values($hashes);
}
try {
    $source = fixture($root.'/source',$old);
    $safety = fixture($root.'/safety',$new);
    fixture($root.'/app',$new);
    Restore::write($root.'/app',Restore::readVerified($root,'source',$source));
    foreach ($old as $name=>$raw) check(file_get_contents($root.'/app/'.$name)===$raw);
    // Simulate an install failure by exercising the same recovery helper.
    Restore::write($root.'/app',Restore::readVerified($root,'safety',$safety));
    foreach ($new as $name=>$raw) check(file_get_contents($root.'/app/'.$name)===$raw);
    fixture($root.'/source',$new);
    rejects(fn()=>Restore::readVerified($root,'source',$source));
    rejects(fn()=>Restore::readVerified($root,'../source',$source));
    unlink($root.'/app/composer.lock');
    symlink($root.'/safety/composer.lock',$root.'/app/composer.lock');
    rejects(fn()=>Restore::write($root.'/app',$old));
    check(file_get_contents($root.'/app/composer.json')===$new['composer.json']);
    check(file_get_contents($root.'/safety/composer.lock')===$new['composer.lock']);
    echo "Manifest restore smoke checks passed\n";
} finally {
    foreach (['source','safety','app'] as $dir) {
        foreach (glob($root.'/'.$dir.'/*') as $file) unlink($file);
        rmdir($root.'/'.$dir);
    }
    rmdir($root);
}
