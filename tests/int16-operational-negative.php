<?php
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('local') || !$app->isDownForMaintenance() || config('security-auditor.remediation.enabled')!==false || config('database.default')!=='sqlite') throw new RuntimeException('Requires disposable local maintenance-mode SQLite host.');
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label.PHP_EOL;
}
$p=new Process([PHP_BINARY,'-r','sleep(30);'],null,null,null,1);
$start=microtime(true); $timed=false;
try { $p->run(); } catch (ProcessTimedOutException) { $timed=true; }
check($timed && !$p->isRunning() && microtime(true)-$start<10,'Actual subprocess timeout and termination');
$original=base_path(); $storage=storage_path();
$before=hash_file('sha256',$original.'/composer.json').hash_file('sha256',$original.'/composer.lock');
$root=$storage.'/app/security-auditor/int16-backup-fixture-'.bin2hex(random_bytes(8));
mkdir($root,0700);
try {
    foreach (['vendor','storage','storage/app','storage/app/security-auditor','storage/app/security-auditor/backups'] as $dir) mkdir($root.'/'.$dir,0700);
    file_put_contents($root.'/composer.json','{}');
    file_put_contents($root.'/composer.lock','{"packages":[]}');
    file_put_contents($root.'/vendor/auth.json','{"synthetic":"INT16_NOT_A_REAL_SECRET"}');
    $lock=$root.'/storage/app/security-auditor/deployment.lock';
    touch($lock); chmod($lock,0600);
    $app->setBasePath($root);
    $app->useStoragePath($root.'/storage');
    $backups=$root.'/storage/app/security-auditor/backups';
    check(Artisan::call('security:backup-check')===1 && str_contains(Artisan::output(),'Potential credential filename detected') && count(scandir($backups))===2,'Negative preflight creates no backup');
    check(Artisan::call('security:backup-create')===1 && str_contains(Artisan::output(),'Partial backup retained') && !str_contains(Artisan::output(),'INT16_NOT_A_REAL_SECRET'),'Partial backup failure safely reported');
    $entries=array_values(array_diff(scandir($backups),['.','..']));
    check(count($entries)===1 && str_starts_with($entries[0],'.partial-') && !file_exists($backups.'/'.$entries[0].'/vendor'),'Only incomplete private backup retained');
    check(hash_file('sha256',$original.'/composer.json').hash_file('sha256',$original.'/composer.lock')===$before,'Live manifests unchanged');
} finally {
    $app->setBasePath($original); $app->useStoragePath($storage);
    (new \Illuminate\Filesystem\Filesystem())->deleteDirectory($root);
}
