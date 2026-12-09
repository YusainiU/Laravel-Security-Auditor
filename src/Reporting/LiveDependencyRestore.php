<?php
namespace Simplydigital\SecurityAuditor\Reporting;

/** Caller holds deployment lock; operator must quiesce all application processes. */
final class LiveDependencyRestore
{
    public function restore(string $app,string $workspace,string $backup,array $marker,bool $verifyOnly=false,array $runtimePermissions=[]): array
    {
        $uid=posix_geteuid();
        if (!$uid || !WorkerPermissions::privateDirectory($workspace,$uid)
            || !WorkerPermissions::safePath($app.'/storage/framework/down')
            || !is_file($app.'/storage/framework/down')) throw new \RuntimeException('File maintenance mode required');
        $dir=$workspace.'/transaction-'.$marker['id'];
        $stage=$dir.'/restore-'.str_repeat('0',32);
        $planFile=$dir.'/plan.json';
        $snapshot=new DependencySnapshot();
        $snapshot->verify($backup);
        $inventory=json_decode(file_get_contents($backup.'/vendor-inventory.json'),true,512,JSON_THROW_ON_ERROR);
        $topology=[];
        foreach ($inventory['entries'] as $name=>$row) if ($row['type']==='link') $topology[$name]=['link'=>$row['link'],'target'=>$row['target']];
        $plan=LinkedRecoveryInventory::journalPlan($topology);
        $names=$plan['names'];
        $capture=static fn(string $path,string $name)=>RecoveryIdentity::capture($path,$name==='vendor'?$plan['links']:[])['digest'];
        $device=stat($workspace)['dev'];
        $safe=static function(string $path,bool $recursive=true) use ($device,$uid): void {
            if (!WorkerPermissions::safePath($path) || stat($path)['dev']!==$device || fileowner($path)!==$uid) throw new \RuntimeException('Unsafe component or filesystem');
            if ($recursive && is_dir($path)) foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST) as $entry) {
                $s=lstat($entry->getPathname());
                if (!$s || $s['dev']!==$device || $s['uid']!==$uid || (!$entry->isLink() && !$entry->isDir() && (!$entry->isFile() || $s['nlink']!==1))) throw new \RuntimeException('Unsafe nested component');
            }
            if (is_file($path) && stat($path)['nlink']!==1) throw new \RuntimeException('Hardlinked component refused');
        };
        if (!file_exists($dir) && !is_link($dir)) {
            if ($verifyOnly) throw new \RuntimeException('No restoration transaction');
            if (!mkdir($dir,0700) || !mkdir($dir.'/original',0700)) throw new \RuntimeException('Cannot create transaction');
            $snapshot->stage($backup,$stage,$runtimePermissions);
            LinkedRecoveryInventory::validate($app,$stage,$inventory);
            $identities=[];
            foreach ($names as $name) {
                $parent=dirname($dir.'/original/'.$name);
                if (!is_dir($parent) && !mkdir($parent,0700,true)) throw new \RuntimeException('Cannot create preservation parent');
                foreach (['original'=>$app,'replacement'=>$stage] as $kind=>$base) {
                    $safe($base.'/'.$name);
                    $identities[$name][$kind]=$capture($base.'/'.$name,$name);
                }
            }
            $data=json_encode(['marker'=>$marker,'names'=>$names,'identities'=>$identities,'inventory_hash'=>hash_file('sha256',$backup.'/vendor-inventory.json')],JSON_THROW_ON_ERROR);
            $h=fopen($planFile,'xb');
            if (!$h) throw new \RuntimeException('Cannot create plan');
            try {
                if (!chmod($planFile,0600) || fwrite($h,$data)!==strlen($data) || !fflush($h) || !fsync($h)) throw new \RuntimeException('Cannot persist plan');
            } finally { fclose($h); }
        }
        if (!WorkerPermissions::privateDirectory($dir,$uid) || !WorkerPermissions::safePath($planFile)
            || !is_file($planFile) || fileowner($planFile)!==$uid || (fileperms($planFile)&0077)!==0
            || filesize($planFile)>1048576 || stat($planFile)['nlink']!==1) throw new \RuntimeException('Unsafe or incomplete plan; manual review required');
        $data=json_decode(file_get_contents($planFile),true,512,JSON_THROW_ON_ERROR);
        if (($data['marker']??null)!==$marker || ($data['names']??null)!==$names || ($data['inventory_hash']??null)!==hash_file('sha256',$backup.'/vendor-inventory.json')) throw new \RuntimeException('Plan evidence changed');
        $moves=[];
        $states=[];
        foreach ($names as $name) {
            $paths=['app'=>$app.'/'.$name,'original'=>$dir.'/original/'.$name,'stage'=>$stage.'/'.$name];
            $actual=[];
            foreach ($paths as $label=>$path) {
                clearstatcache(true);
                $safe(dirname($path),false);
                if (is_link($path)) throw new \RuntimeException('Unsafe component link');
                $actual[$label]=file_exists($path)?$capture($path,$name):null;
                if ($actual[$label]!==null) $safe($path);
            }
            $o=$data['identities'][$name]['original']??null;
            $n=$data['identities'][$name]['replacement']??null;
            if (!is_string($o)||!is_string($n)||$o===$n) throw new \RuntimeException('Invalid component identity');
            $state=match($actual) {
                ['app'=>$o,'original'=>null,'stage'=>$n]=>0,
                ['app'=>null,'original'=>$o,'stage'=>$n]=>1,
                ['app'=>$n,'original'=>$o,'stage'=>null]=>2,
                default=>throw new \RuntimeException('Ambiguous component layout; manual review required')
            };
            $states[]=$state;
            if ($state===0) $moves[]=[$paths['app'],$paths['original'],$name,$o];
            if ($state<2) $moves[]=[$paths['stage'],$paths['app'],$name,$n];
        }
        $sorted=$states; rsort($sorted);
        if ($sorted!==$states || count(array_filter($states,fn($s)=>$s===1))>1) throw new \RuntimeException('Unexpected move order');
        if ($verifyOnly && $moves) throw new \RuntimeException('Restoration incomplete');
        foreach ($moves as [$from,$to,$name,$digest]) {
            clearstatcache(true);
            $safe($from);
            $safe(dirname($to),false);
            if (file_exists($to)||is_link($to)||$capture($from,$name)!==$digest||!rename($from,$to)) throw new \RuntimeException('Restore move refused; retain marker and retry after review');
        }
        foreach ($names as $name) if ($capture($app.'/'.$name,$name)!==$data['identities'][$name]['replacement']) throw new \RuntimeException('Restored identity mismatch');
        $snapshot->verify($backup);
        foreach (['composer.json','composer.lock'] as $name) if (hash_file('sha256',$app.'/'.$name)!==hash_file('sha256',$backup.'/'.$name)) throw new \RuntimeException('Restored manifest mismatch');
        foreach ($topology as $name=>$row) if ((new ComposerPathLinks())->resolve($app.'/vendor',$name)!==$row) throw new \RuntimeException('Restored topology mismatch');
        return ['status'=>'restored_pending_review','preserved'=>$dir.'/original','live_changed'=>count($moves)>0];
    }
}
