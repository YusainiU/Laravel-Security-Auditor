<?php
declare(strict_types=1);
use Simplydigital\SecurityAuditor\Reporting\{LiveRecoveryState,DependencySnapshot,DeploymentLock,LiveDependencyRestore};
foreach (['WorkerPermissions','DeploymentLock','ComposerPathLinks','BackupInventory','DependencySnapshot','RecoveryIdentity','RecoveryComponents','LinkedRecoveryInventory','LiveDependencyRestore','LiveRecoveryState'] as $class) require __DIR__.'/../src/Reporting/'.$class.'.php';
if (!function_exists('posix_geteuid') || !posix_geteuid()) exit(1);
umask(0077);
$root=realpath(sys_get_temp_dir()).'/security-auditor-live-test-'.bin2hex(random_bytes(16));
function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    echo "PASS: $label\n";
}
function removeTree(string $path): void {
    if (is_link($path)||is_file($path)) { unlink($path); return; }
    if (!is_dir($path)) return;
    foreach (new FilesystemIterator($path,FilesystemIterator::SKIP_DOTS) as $entry) removeTree($entry->getPathname());
    rmdir($path);
}
try {
    mkdir($root,0700);
    $app=$root.'/app';
    $storage=$app.'/storage/app/security-auditor';
    $workspace=$storage.'/live-recovery';
    $backup=$storage.'/backups/test-backup';
    mkdir($workspace,0700,true);
    mkdir($backup,0700,true);
    mkdir($app.'/vendor',0700);
    file_put_contents($app.'/composer.json','{"name":"test/app"}');
    file_put_contents($app.'/composer.lock','{"packages":[]}');
    file_put_contents($app.'/vendor/test.php','original');
    file_put_contents($storage.'/deployment.lock','');
    $hashes=[];
    foreach (['composer.json','composer.lock'] as $name) {
        copy($app.'/'.$name,$backup.'/'.$name);
        $hashes[$name]=hash_file('sha256',$backup.'/'.$name);
    }
    file_put_contents($backup.'/checksums.json',json_encode($hashes,JSON_THROW_ON_ERROR));
    (new DependencySnapshot())->create($app.'/vendor',$backup);
    $lock=new DeploymentLock();
    check($lock->acquire($storage.'/deployment.lock'),'Lock acquired');
    $state=new LiveRecoveryState($workspace,$app);
    $state->assertClear();
    $state->begin('test-job','test-backup');
    check(is_file($workspace.'/pending.json'),'Marker persisted');
    $blocked=false;
    try { $state->assertClear(); } catch (RuntimeException) { $blocked=true; }
    check($blocked,'Pending marker blocks mutation');
    $lock->release();
    file_put_contents($app.'/vendor/test.php','changed');
    $launcher=getenv('SECURITY_AUDITOR_EXTERNAL_LAUNCHER');
    $run=function(string $action) use ($app,$launcher): array {
        $args=$launcher?['bash',$launcher,'live',$action,$app]:[PHP_BINARY,__DIR__.'/../bin/live-recovery.php',$action,$app];
        if (in_array($action,['restore','finalize'],true)) $args[]='--confirm-quiesced';
        $proc=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,sys_get_temp_dir());
        if (!is_resource($proc)) throw new RuntimeException('Process unavailable');
        fclose($pipes[0]); $out=stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err=stream_get_contents($pipes[2]); fclose($pipes[2]);
        $code=proc_close($proc);
        return [$code,$out,$err];
    };
    [$code,$out]=$run('inspect');
    check($code===0 && json_decode($out,true)['status']==='verified_backup','Offline inspection');
    [$code,$out]=$run('stage');
    $result=json_decode($out,true);
    check($code===0 && file_get_contents($result['stage'].'/vendor/test.php')==='original','Offline staging restores backup content');
    check(file_get_contents($app.'/vendor/test.php')==='changed' && is_file($workspace.'/pending.json'),'Live content and marker preserved');
    [$code]=$run('restore');
    check($code!==0,'Restore refused without maintenance mode');
    mkdir($app.'/storage/framework',0700,true);
    file_put_contents($app.'/storage/framework/down','{}');
    [$code]=$run('finalize');
    check($code!==0,'Premature finalization refused');
    [$code,$out,$err]=$run('restore');
    check($code===0,'Offline restore: '.$err);
    $restored=json_decode($out,true);
    check(file_get_contents($app.'/vendor/test.php')==='original' && file_get_contents($restored['preserved'].'/vendor/test.php')==='changed','Restored and preserved content');
    check(is_file($workspace.'/pending.json'),'Restore retains marker');
    [$code]=$run('restore');
    check($code===0,'Completed restore can be rechecked');
    [$code]=$run('finalize');
    check($code===0 && !file_exists($workspace.'/pending.json'),'Verified finalization clears marker');
    chmod($app.'/composer.json',0640);
    chmod($app.'/composer.lock',0640);
    $otherGroups=array_unique(array_diff(posix_getgroups(),[posix_getegid()]));
    // User namespaces can expose supplementary groups that cannot own files.
    $restoreGroup=null;
    foreach ($otherGroups as $group) {
        if (@chgrp($app.'/composer.json',$group)) {
            $restoreGroup=$group;
            break;
        }
    }
    if ($restoreGroup !== null) {
        foreach (['composer.lock','vendor','vendor/test.php'] as $name) {
            check(chgrp($app.'/'.$name,$restoreGroup),'Baseline group set for '.$name);
        }
    } else {
        echo "SKIP: no assignable supplementary group; checking baseline ownership and modes.\n";
    }
    chmod($app.'/vendor',02750);
    $snapshot=new DependencySnapshot();
    $permissions=$snapshot->captureRuntimePermissions($app,$backup);
    $state->begin('runtime-restore','test-backup');
    file_put_contents($app.'/vendor/test.php','unusable');
    chmod($app.'/composer.lock',0600);
    $marker=$state->read('runtime-restore');
    $restore=new LiveDependencyRestore();
    $restore->restore($app,$workspace,$backup,$marker,runtimePermissions:$permissions);
    clearstatcache();
    foreach ($permissions as $name=>[$group,$mode]) {
        check((fileperms($app.'/'.$name)&02777)===$mode && filegroup($app.'/'.$name)===$group,
            'Restored runtime permissions for '.$name);
    }
    $restore->restore($app,$workspace,$backup,$marker,true);
    $state->complete('runtime-restore');
    $state->begin('test-job-2','test-backup');
    file_put_contents($backup.'/vendor/test.php','corrupt');
    [$code]=$run('stage');
    check($code!==0,'Corrupted backup refused');
    echo "All live recovery preparation smoke checks passed.\n";
} finally { removeTree($root); }
