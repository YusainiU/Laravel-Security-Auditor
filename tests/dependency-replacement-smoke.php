<?php
declare(strict_types=1);

use Simplydigital\SecurityAuditor\Reporting\{DependencyReplacement,DependencySnapshot,DeploymentLock};

foreach (['WorkerPermissions','ComposerPathLinks','BackupInventory','DependencySnapshot','DeploymentLock','RecoveryJournal','RecoveryIdentity','RecoveryComponents','LinkedRecoveryInventory','DependencyReplacement'] as $class) {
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
function fixture(): array {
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
try {
    [$root,$backup]=fixture();
    try {
        $before=state($root.'/app');
        $wanted=state($root.'/source');
        $transaction=(new DependencyReplacement())->replaceFixture($root,$backup);
        check(state($root.'/app')===$wanted,'Successful replacement matches source content and modes');
        check(state($transaction.'/original')===$before,'Original files preserved');
        $events=events($transaction);
        check(count(array_filter($events,fn($e)=>$e==='move_done'))===6 && end($events)==='completed','Six moves and completion journaled');
        check((fileperms($transaction.'/journal.jsonl') & 0777)===0600,'Journal private');
    } finally { removeTree($root); }

    for ($boundary=1;$boundary<=6;$boundary++) {
        [$root,$backup]=fixture();
        try {
            $before=state($root.'/app');
            $seen=0;
            $ok=refused(fn()=>(new DependencyReplacement())->replaceFixture($root,$backup,function(int $move) use ($boundary,&$seen) {
                $seen=$move;
                if ($move===$boundary) throw new RuntimeException('Injected failure');
            }),'Fixture replacement reversed:');
            check($ok,'Failure after move '.$boundary.' triggers reversal');
            check(state($root.'/app')===$before,'Original content and modes restored after move '.$boundary);
            $transactions=glob($root.'/transaction-*',GLOB_ONLYDIR);
            $events=events($transactions[0]);
            check(count(array_filter($events,fn($e)=>$e==='reverse_done'))===$boundary && end($events)==='reversed','Reversal journal complete after move '.$boundary);
        } finally { removeTree($root); }
    }

    [$root,$backup]=fixture();
    try {
        $before=state($root.'/app');
        put($backup.'/vendor/file.php','corrupted');
        check(refused(fn()=>(new DependencyReplacement())->replaceFixture($root,$backup),'Snapshot verification failed'),'Corrupted snapshot refused');
        check(state($root.'/app')===$before,'Corruption leaves original unchanged');
    } finally { removeTree($root); }

    [$root,$backup]=fixture();
    try {
        $before=state($root.'/app');
        $lock=new DeploymentLock();
        if (!$lock->acquire($root.'/deployment.lock')) throw new RuntimeException('Fixture lock setup failed');
        try {
            check(refused(fn()=>(new DependencyReplacement())->replaceFixture($root,$backup),'Fixture lock occupied'),'Occupied lock refused');
            check(state($root.'/app')===$before,'Lock refusal leaves original unchanged');
        } finally { $lock->release(); }
        symlink('/tmp',$root.'/app/vendor/unsafe');
        $before=state($root.'/app');
        check(refused(fn()=>(new DependencyReplacement())->replaceFixture($root,$backup),'Unsafe original vendor entry'),'Original symlink refused');
        check(state($root.'/app')===$before,'Symlink refusal leaves original unchanged');
    } finally { removeTree($root); }
    check(refused(fn()=>(new DependencyReplacement())->replaceFixture(realpath(sys_get_temp_dir()),'/invalid'),'Only private disposable fixtures supported'),'Non-fixture path refused');
    echo "All $checks replacement checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR,$e->getMessage()."\n");
    exit(1);
}
