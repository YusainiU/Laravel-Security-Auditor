<?php
declare(strict_types=1);

use Simplydigital\SecurityAuditor\Reporting\{WorkerPermissions,DeploymentLock,DependencySnapshot,BackupInventory};

if (PHP_SAPI!=='cli') { http_response_code(404); exit(2); }
if ($argc===2 && $argv[1]==='--help') {
    echo "Usage: php bin/live-recovery.php inspect|stage /canonical/application/path\n       php bin/live-recovery.php restore|finalize /canonical/application/path --confirm-quiesced\n";
    echo "Experimental restore requires file maintenance mode and explicit quiescence confirmation.\n";
    exit(0);
}
if (!(($argc===3 && in_array($argv[1],['inspect','stage'],true)) || ($argc===4 && in_array($argv[1],['restore','finalize'],true) && $argv[3]==='--confirm-quiesced'))) exit(2);
try {
    foreach (['WorkerPermissions','DeploymentLock','ComposerPathLinks','BackupInventory','DependencySnapshot','RecoveryIdentity','RecoveryComponents','LinkedRecoveryInventory','LiveDependencyRestore','LiveRecoveryState'] as $class) require __DIR__.'/../src/Reporting/'.$class.'.php';
    $app=$argv[2];
    $uid=function_exists('posix_geteuid')?posix_geteuid():null;
    $root=$app.'/storage/app/security-auditor';
    $workspace=$root.'/live-recovery';
    if (!$uid || realpath($app)!==$app || !WorkerPermissions::safePath($app)
        || !WorkerPermissions::privateDirectory($workspace,$uid)) throw new RuntimeException('Unsafe application or workspace');
    $lock=new DeploymentLock();
    if (!$lock->acquire($root.'/deployment.lock')) throw new RuntimeException('Deployment lock occupied');
    try {
        $path=$workspace.'/pending.json';
        if (!WorkerPermissions::safePath($path) || !is_file($path) || fileowner($path)!==$uid
            || (fileperms($path)&0077)!==0 || filesize($path)>8192 || stat($path)['nlink']!==1) throw new RuntimeException('Unsafe or missing recovery marker');
        $data=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        $identity=stat($app);
        if (($data['version']??null)!==1 || ($data['app']??null)!==$app
            || ($data['device']??null)!==$identity['dev'] || ($data['inode']??null)!==$identity['ino']
            || !is_string($data['id']??null) || !is_string($data['backup']??null)
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,95}$/D',$data['id'])
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,95}$/D',$data['backup'])) throw new RuntimeException('Invalid marker identity');
        $backup=$root.'/backups/'.$data['backup'];
        if (!WorkerPermissions::privateDirectory($backup,$uid)) throw new RuntimeException('Unsafe backup');
        if (((new BackupInventory())->inspect($root.'/backups',$data['backup'])['status']??null)!=='verified') throw new RuntimeException('Manifest verification failed');
        $snapshot=new DependencySnapshot();
        $snapshot->verify($backup);
        $result=['status'=>'verified_backup','transaction'=>$data['id'],'backup'=>$data['backup'],'live_changed'=>false];
        if ($argv[1]==='stage') {
            $destination=$workspace.'/restore-'.bin2hex(random_bytes(16));
            $snapshot->stage($backup,$destination);
            $result['stage']=$destination;
        }
        if (in_array($argv[1],['restore','finalize'],true)) {
            $result=array_merge($result,(new \Simplydigital\SecurityAuditor\Reporting\LiveDependencyRestore())->restore($app,$workspace,$backup,$data,$argv[1]==='finalize'));
            if ($argv[1]==='finalize') {
                (new \Simplydigital\SecurityAuditor\Reporting\LiveRecoveryState($workspace,$app))->complete($data['id']);
                $result['status']='restored_marker_cleared';
            }
        }
        echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
    } finally { $lock->release(); }
} catch (Throwable $e) {
    fwrite(STDERR,"Offline recovery refused: ".$e->getMessage()."\n");
    exit(1);
}
