<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('local') || !$app->isDownForMaintenance() || config('security-auditor.remediation.enabled') !== false || config('database.default') !== 'sqlite') {
    throw new RuntimeException('Requires disposable local maintenance-mode SQLite host.');
}
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Simplydigital\SecurityAuditor\Reporting\PreviewApproval;
function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label.PHP_EOL;
}
function rejected(callable $fn): bool {
    try { $fn(); } catch (RuntimeException) { return true; }
    return false;
}
$root=storage_path('app/security-auditor/int16-final-'.bin2hex(random_bytes(8)));
mkdir($root,0700); mkdir($root.'/home',0700); mkdir($root.'/cache',0700);
$file=$root.'/home/composer.json'; $binary=$root.'/composer';
$before=array_map('hash_file',['sha256','sha256'],[base_path('composer.json'),base_path('composer.lock')]);
try {
    config(['security-auditor.environment.COMPOSER_HOME'=>$root.'/home','security-auditor.environment.COMPOSER_CACHE_DIR'=>$root.'/cache','security-auditor.executables.composer'=>$binary,'cache.default'=>'array']);
    $run=fn(array $args)=>Artisan::call('security:composer-repository',$args);
    check($run(['--initialize'=>true])===0 && file_get_contents($file)==="{}\n" && (fileperms($file)&0777)===0600,'Private configuration creation');
    file_put_contents($file,'{"config":{}}');
    check($run(['--initialize'=>true])===0 && file_get_contents($file)==='{"config":{}}','Existing configuration preserved');
    unlink($file); file_put_contents($root.'/target','{}'); symlink($root.'/target',$file);
    check($run(['--initialize'=>true])===1 && is_link($file) && file_get_contents($root.'/target')==='{}','Configuration symlink rejected');
    unlink($file);
    check($run(['package'=>'invalid'])===1,'Invalid package rejected');
    check($run(['package'=>'int16/nonexistent-package'])===1,'Unlocked package rejected');
    $lock=json_decode(file_get_contents(base_path('composer.lock')),true,512,JSON_THROW_ON_ERROR);
    $package=$lock['packages'][0]['name'];
    foreach (['Could not resolve host'=>'connectivity failed','Process exceeded the timeout'=>'timed out','HTTP 429'=>'rate limit','HTTP 403'=>'access denied'] as $failure=>$expected) {
        file_put_contents($binary,"#!/bin/sh\nprintf '%s\\n' ".escapeshellarg($failure.' INT16_SYNTHETIC_SECRET')." >&2\nexit 1\n");
        chmod($binary,0700);
        check($run(['package'=>$package])===1 && str_contains(Artisan::output(),$expected) && !str_contains(Artisan::output(),'INT16_SYNTHETIC_SECRET'),'Sanitized '.$expected);
    }
    $approval=new PreviewApproval(Cache::store('array'));
    $binding=['user','fingerprint','scope','plan',time()+300];
    $nonce=$approval->issue($binding);
    foreach ([0,1,2,3,4] as $index) {
        $changed=$binding; $changed[$index]=$index===4?time()+301:'changed';
        check(rejected(fn()=>$approval->consume($nonce,$changed,'user','fingerprint')),'Approval binding tampering '.$index);
    }
    $approval->consume($nonce,$binding,'user','fingerprint');
    check(rejected(fn()=>$approval->consume($nonce,$binding,'user','fingerprint')),'Approval replay rejected');
    $expired=$binding; $expired[4]=time()-1;
    check(rejected(fn()=>$approval->consume($approval->issue($expired),$expired,'user','fingerprint')),'Expired approval rejected');
    check($before===array_map('hash_file',['sha256','sha256'],[base_path('composer.json'),base_path('composer.lock')]),'Live manifests unchanged');
} finally {
    foreach ([$file,$binary,$root.'/target'] as $p) if(is_link($p)||is_file($p)) unlink($p);
    rmdir($root.'/home'); rmdir($root.'/cache'); rmdir($root);
}
