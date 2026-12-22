<?php
declare(strict_types=1);

use Simplydigital\SecurityAuditor\Reporting\{DependencyReplacement,DependencySnapshot,DeploymentLock};

foreach (['WorkerPermissions','ComposerPathLinks','BackupInventory','DependencySnapshot','DeploymentLock','RecoveryJournal','RecoveryIdentity','RecoveryComponents','LinkedRecoveryInventory','DependencyReplacement','InterruptedRecovery'] as $class) {
    require __DIR__.'/../src/Reporting/'.$class.'.php';
}
if (!function_exists('posix_geteuid') || posix_geteuid()===0) {
    fwrite(STDERR,"Run as a non-root POSIX user.\n");
    exit(1);
}
umask(0077);
$checks=0;
function check(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
    echo "PASS: $label\n";
}
function removeTree(string $path): void {
    if (is_link($path) || is_file($path)) { unlink($path); return; }
    if (!is_dir($path)) return;
    foreach (new FilesystemIterator($path,FilesystemIterator::SKIP_DOTS) as $entry) removeTree($entry->getPathname());
    rmdir($path);
}
function put(string $path,string $contents): void {
    if (file_put_contents($path,$contents)!==strlen($contents)) throw new RuntimeException('Fixture write failed');
}
function fixture(bool $linked=false): array {
    $root=realpath(sys_get_temp_dir()).'/security-auditor-fixture-'.bin2hex(random_bytes(16));
    if (!mkdir($root,0700)) throw new RuntimeException('Fixture creation failed');
    try {
        foreach (['app','app/vendor','app/vendor/empty','source','source/vendor','source/vendor/empty','backups','backups/test-backup'] as $dir) {
            if (!mkdir($root.'/'.$dir,0700)) throw new RuntimeException('Fixture directory failed');
        }
        put($root.'/deployment.lock','');
        foreach (['app'=>'original','source'=>'replacement'] as $dir=>$value) {
            put($root.'/'.$dir.'/composer.json',json_encode(['name'=>'test/'.$value],JSON_THROW_ON_ERROR));
            put($root.'/'.$dir.'/composer.lock',json_encode(['packages'=>[],'fixture'=>$value],JSON_THROW_ON_ERROR));
            put($root.'/'.$dir.'/vendor/file.php',$value);
            chmod($root.'/'.$dir.'/vendor/file.php',0700);
        }
        if ($linked) foreach (['app'=>'original','source'=>'replacement'] as $dir=>$value) {
            $base=$root.'/'.$dir;
            mkdir($base.'/packages/demo',0700,true);
            mkdir($base.'/vendor/acme',0700);
            put($base.'/packages/demo/composer.json','{"name":"acme/demo"}');
            put($base.'/packages/demo/value.php',$value);
            put($base.'/composer.json',json_encode(['name'=>'test/'.$value,'repositories'=>[['type'=>'path','url'=>'packages/demo']]],JSON_THROW_ON_ERROR));
            put($base.'/composer.lock',json_encode(['packages'=>[['name'=>'acme/demo','dist'=>['type'=>'path','url'=>'packages/demo'],'transport-options'=>['relative'=>true]]]],JSON_THROW_ON_ERROR));
            symlink('../../packages/demo/',$base.'/vendor/acme/demo');
        }
        $backup=$root.'/backups/test-backup';
        $hashes=[];
        foreach (['composer.json','composer.lock'] as $name) {
            if (!copy($root.'/source/'.$name,$backup.'/'.$name)) throw new RuntimeException('Fixture copy failed');
            $hashes[$name]=hash_file('sha256',$backup.'/'.$name);
        }
        put($backup.'/checksums.json',json_encode($hashes,JSON_THROW_ON_ERROR));
        (new DependencySnapshot())->create($root.'/source/vendor',$backup);
        return [$root,$backup];
    } catch (Throwable $e) { removeTree($root); throw $e; }
}
function state(string $root): array {
    clearstatcache(true);
    $rows=[];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $entry) {
        $path=$entry->getPathname();
        $name=substr($path,strlen($root)+1);
        $rows[$name]=[$entry->isLink()?'link':($entry->isDir()?'dir':'file'),$entry->getPerms() & 0777,$entry->isLink()?readlink($path):($entry->isFile()?hash_file('sha256',$path):null)];
    }
    ksort($rows);
    return $rows;
}
function events(string $transaction): array {
    return array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR)['event'],file($transaction.'/journal.jsonl',FILE_IGNORE_NEW_LINES));
}
function refused(callable $run,string $expected): bool {
    try { $run(); } catch (RuntimeException $e) { return str_contains($e->getMessage(),$expected); }
    return false;
}
use Simplydigital\SecurityAuditor\Reporting\InterruptedRecovery;
if (!function_exists('pcntl_fork') || !function_exists('posix_kill') || !function_exists('pcntl_waitpid')) {
    fwrite(STDERR,"PCNTL and POSIX required.\n");
    exit(1);
}
function interrupt(string $root,string $backup,int $boundary,string $phase): string {
    $pid=pcntl_fork();
    if ($pid===-1) throw new RuntimeException('Fork failed');
    if ($pid===0) {
        try {
            $kill=static function() { posix_kill(posix_getpid(),SIGKILL); throw new RuntimeException('SIGKILL failed'); };
            (new DependencyReplacement())->replaceFixture($root,$backup,
                static function(int $n) use ($boundary,$phase,$kill) { if ($n===$boundary && $phase==='after_done') $kill(); },
                static function(int $n,string $at) use ($boundary,$phase,$kill) { if ($n===$boundary && $at===$phase) $kill(); });
        } catch (Throwable $e) { fwrite(STDERR,$e->getMessage()."\n"); }
        exit(2);
    }
    $wait=pcntl_waitpid($pid,$status);
    if ($wait!==$pid || !pcntl_wifsignaled($status) || pcntl_wtermsig($status)!==SIGKILL) throw new RuntimeException('Child did not terminate with SIGKILL');
    $dirs=glob($root.'/transaction-*',GLOB_ONLYDIR);
    if (count($dirs)!==1) throw new RuntimeException('Expected exactly one transaction');
    return basename($dirs[0]);
}
try {
    $recovery=new InterruptedRecovery();
    foreach (['before_rename','after_rename','after_done'] as $phase) {
        for ($n=1;$n<=6;$n++) {
            [$root,$backup]=fixture();
            try {
                $before=state($root.'/app');
                $id=interrupt($root,$backup,$n,$phase);
                $observed=$phase==='before_rename'?$n-1:$n;
                $confirmed=$phase==='after_done'?$n:$n-1;
                $expected=['before_rename'=>'pending_not_applied','after_rename'=>'pending_applied','after_done'=>'consistent'][$phase];
                $result=$recovery->inspectFixture($root,$id);
                check($result['status']==='interrupted' && $result['identity_status']==='verified' && $result['observed_moves']===$observed && $result['confirmed_moves']===$confirmed && $result['reconciliation']===$expected,"Inspect $phase move $n");
                $result=$recovery->reverseFixture($root,$id);
                check($result['status']==='reversed' && $result['reversed_moves']===$observed && state($root.'/app')===$before,"Recover $phase move $n");
                $resultEvents=events($root.'/'.$id);
                check(end($resultEvents)==='reversed',"Journal $phase move $n");
            } finally { removeTree($root); }
        }
    }
    foreach (['modified','truncated','lock'] as $scenario) {
        [$root,$backup]=fixture();
        try {
            $id=interrupt($root,$backup,5,'after_rename');
            $lock=null;
            if ($scenario==='modified') put($root.'/'.$id.'/original/vendor/file.php','tampered');
            if ($scenario==='truncated') file_put_contents($root.'/'.$id.'/journal.jsonl','{',FILE_APPEND);
            if ($scenario==='lock') {
                $lock=new DeploymentLock();
                if (!$lock->acquire($root.'/deployment.lock')) throw new RuntimeException('Cannot acquire test lock');
            }
            $before=state($root);
            try {
                $message=['modified'=>'Transaction not eligible','truncated'=>'Incomplete journal','lock'=>'Fixture lock occupied'][$scenario];
                check(refused(fn()=>$recovery->reverseFixture($root,$id),$message),"Refuse $scenario");
                check(state($root)===$before,"No mutation for $scenario");
            } finally { if ($lock) $lock->release(); }
        } finally { removeTree($root); }
    }
    foreach (['before_rename','after_rename','after_done'] as $phase) {
        for ($index=0;$index<6;$index++) {
            [$root,$backup]=fixture();
            try {
                $before=state($root.'/app');
                $id=interrupt($root,$backup,6,'after_done');
                $pid=pcntl_fork();
                if ($pid===-1) throw new RuntimeException('Fork failed');
                if ($pid===0) {
                    $recovery->reverseFixture($root,$id,static function(int $i,string $at) use ($index,$phase) {
                        if ($i===$index && $at===$phase) posix_kill(posix_getpid(),SIGKILL);
                    });
                    exit(2);
                }
                check(pcntl_waitpid($pid,$status)===$pid && pcntl_wifsignaled($status) && pcntl_wtermsig($status)===SIGKILL,"Reversal interrupted $phase $index");
                $result=$recovery->inspectFixture($root,$id);
                check($result['status']==='interrupted' && $result['identity_status']==='verified',"Reversal reconciled $phase $index");
                $result=$recovery->reverseFixture($root,$id);
                check($result['status']==='reversed' && state($root.'/app')===$before,"Reversal resumed $phase $index");
                $result=$recovery->inspectFixture($root,$id);
                check($result['status']==='reversed' && $result['identity_status']==='verified',"Terminal reversal verified $phase $index");
            } finally { removeTree($root); }
        }
    }
    [$root,$backup]=fixture(true);
    try {
        $transaction=(new DependencyReplacement())->replaceFixture($root,$backup);
        check(state($root.'/app')===state($root.'/source'),'Linked replacement content');
        check($recovery->inspectFixture($root,basename($transaction))['status']==='completed','Linked completed journal');
    } finally { removeTree($root); }
    foreach (['before_rename','after_rename','after_done'] as $phase) {
        for ($n=1;$n<=8;$n++) {
            [$root,$backup]=fixture(true);
            try {
                $before=state($root.'/app');
                $id=interrupt($root,$backup,$n,$phase);
                $result=$recovery->inspectFixture($root,$id);
                check($result['status']==='interrupted' && $result['identity_status']==='verified',"Linked inspect $phase $n");
                $result=$recovery->reverseFixture($root,$id);
                check($result['status']==='reversed' && state($root.'/app')===$before,"Linked reverse $phase $n");
            } finally { removeTree($root); }
        }
    }
    foreach (['before_rename','after_rename','after_done'] as $phase) {
        for ($index=0;$index<8;$index++) {
            [$root,$backup]=fixture(true);
            try {
                $before=state($root.'/app');
                $id=interrupt($root,$backup,8,'after_done');
                $pid=pcntl_fork();
                if ($pid===-1) throw new RuntimeException('Fork failed');
                if ($pid===0) {
                    $recovery->reverseFixture($root,$id,static function(int $i,string $at) use ($index,$phase) {
                        if ($i===$index && $at===$phase) posix_kill(posix_getpid(),SIGKILL);
                    });
                    exit(2);
                }
                check(pcntl_waitpid($pid,$status)===$pid && pcntl_wifsignaled($status) && pcntl_wtermsig($status)===SIGKILL,"Linked reversal interrupted $phase $index");
                check($recovery->coordinateFixture($root)['status']==='blocked',"Linked coordinator blocks $phase $index");
                check($recovery->coordinateFixture($root,true)['status']==='clear' && state($root.'/app')===$before,"Linked coordinator resumes $phase $index");
            } finally { removeTree($root); }
        }
    }
    [$root,$backup]=fixture(true);
    try {
        $id=interrupt($root,$backup,8,'after_done');
        $before=state($root);
        check(refused(fn()=>(new DependencyReplacement())->replaceFixture($root,$backup),'Existing fixture transaction'), 'Unresolved transaction blocks replacement');
        check(state($root)===$before,'Blocked replacement leaves fixture unchanged');
        put($root.'/'.$id.'/original/packages/demo/value.php','tampered');
        $before=state($root);
        check($recovery->coordinateFixture($root,true)['status']==='blocked','Tampered transaction escalated');
        check(state($root)===$before,'Escalation does not mutate fixture');
    } finally { removeTree($root); }
    $external=getenv('SECURITY_AUDITOR_EXTERNAL_LAUNCHER');
    if ($external!==false && $external!=='') {
        if (!is_file($external) || !is_readable($external)) throw new RuntimeException('External launcher unavailable');
        foreach ([false,true] as $linked) foreach (['before_rename','after_rename','after_done'] as $phase) {
            [$root,$backup]=fixture($linked);
            try {
                $before=state($root.'/app');
                $id=interrupt($root,$backup,$linked?8:5,$phase);
                $run=static function(array $args) use ($external): array {
                    $process=proc_open(['bash',$external,...$args],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,sys_get_temp_dir());
                    if (!is_resource($process)) throw new RuntimeException('Cannot start external recovery');
                    fclose($pipes[0]);
                    $out=stream_get_contents($pipes[1]); fclose($pipes[1]);
                    $err=stream_get_contents($pipes[2]); fclose($pipes[2]);
                    if (proc_close($process)!==0) throw new RuntimeException('External recovery failed: '.$err);
                    return json_decode($out,true,512,JSON_THROW_ON_ERROR);
                };
                $result=$run(['inspect',$root,$id]);
                check($result['status']==='interrupted' && $result['identity_status']==='verified',"External inspect $phase");
                $result=$run(['reverse',$root,$id,'--confirm']);
                check($result['status']==='reversed' && state($root.'/app')===$before,"External reversal $phase");
            } finally { removeTree($root); }
        }
    }
    echo "All $checks interrupted recovery checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR,$e->getMessage()."\n");
    exit(1);
}
