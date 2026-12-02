<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class DependencyReplacement
{
    // Experimental fixture engine only. No application or worker integration.
    public function replaceFixture(string $root,string $backup,?\Closure $afterMove=null,?\Closure $atBoundary=null): string
    {
        $uid=function_exists('posix_geteuid') ? posix_geteuid() : null;
        if (!$uid || dirname($root)!==realpath(sys_get_temp_dir())
            || !preg_match('/^security-auditor-fixture-[a-f0-9]{32}$/D',basename($root))
            || !WorkerPermissions::privateDirectory($root,$uid)
            || dirname($backup)!==$root.'/backups'
            || !WorkerPermissions::privateDirectory($backup,$uid)) throw new \RuntimeException('Only private disposable fixtures supported');
        $app=$root.'/app';
        if (!WorkerPermissions::privateDirectory($app,$uid)) throw new \RuntimeException('Unsafe fixture application');
        $lock=new DeploymentLock();
        if (!$lock->acquire($root.'/deployment.lock')) throw new \RuntimeException('Fixture lock occupied');
        try {
            // A prior transaction must be explicitly resolved before another replacement.
            // Conservatively block even terminal journals until the fixture is retired.
            foreach (new \FilesystemIterator($root,\FilesystemIterator::SKIP_DOTS) as $entry) {
                if (str_starts_with($entry->getFilename(),'transaction-')) throw new \RuntimeException('Existing fixture transaction blocks replacement');
            }
            $snapshot=new DependencySnapshot();
            $snapshot->verify($backup);
            $data=json_decode(file_get_contents($backup.'/vendor-inventory.json'),true,512,JSON_THROW_ON_ERROR);

            $transaction=$root.'/transaction-'.bin2hex(random_bytes(16));
            if (!mkdir($transaction,0700) || !mkdir($transaction.'/original',0700)) throw new \RuntimeException('Cannot create transaction');
            $journal=new RecoveryJournal($transaction);
            $stage=$transaction.'/restore-'.bin2hex(random_bytes(16));
            $snapshot->stage($backup,$stage);
            // Refuse unapproved original links before topology validation.
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($app.'/vendor',\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST) as $entry) {
                if ($entry->isLink() && empty($data['linked'])) throw new \RuntimeException('Unsafe original vendor entry');
            }
            $plan=LinkedRecoveryInventory::validate($app,$stage,$data);
            $names=$plan['names'];
            foreach (array_slice($names,3) as $name) {
                $parent=dirname($transaction.'/original/'.$name);
                if (!is_dir($parent) && !mkdir($parent,0700,true)) throw new \RuntimeException('Cannot create preservation parent');
            }
            $device=stat($transaction)['dev'];
            foreach ($names as $name) {
                $path=$app.'/'.$name;
                if (!WorkerPermissions::writablePath($path,($name==='vendor' || str_starts_with($name,'packages/'))) || stat($path)['dev']!==$device
                    || stat($stage.'/'.$name)['dev']!==$device) throw new \RuntimeException('Unsafe replacement path or filesystem');
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($app.'/vendor',\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST) as $entry) {
                if ($entry->isLink()) continue;
                if ((!$entry->isFile() && !$entry->isDir()) || stat($entry->getPathname())['dev']!==$device) throw new \RuntimeException('Unsafe original vendor entry');
            }
            $identities=[];
            foreach ($names as $name) {
                foreach (['original'=>$app,'replacement'=>$stage] as $kind=>$directory) {
                    $identities[$name][$kind]=RecoveryIdentity::capture($directory.'/'.$name,$name==='vendor'?$plan['links']:[]);
                }
            }
            $journal->record('prepared',['backup'=>basename($backup),'stage'=>basename($stage),'identities'=>$identities,'components'=>$names,'topology'=>$plan['topology']]);
            $moves=[];
            $move=function(string $from,string $to) use (&$moves,$journal,$afterMove,$atBoundary,$root): void {
                $details=['from'=>substr($from,strlen($root)+1),'to'=>substr($to,strlen($root)+1)];
                $journal->record('move_intent',$details);
                if ($atBoundary) $atBoundary(count($moves)+1,'before_rename');
                if (!WorkerPermissions::safePath($from) || !WorkerPermissions::safePath(dirname($to)) || file_exists($to) || is_link($to) || !rename($from,$to)) throw new \RuntimeException('Replacement move failed');
                $moves[]=[$from,$to];
                if ($atBoundary) $atBoundary(count($moves),'after_rename');
                $journal->record('move_done',$details);
                if ($afterMove) $afterMove(count($moves));
            };
            try {
                foreach ($names as $name) {
                    $move($app.'/'.$name,$transaction.'/original/'.$name);
                    $move($stage.'/'.$name,$app.'/'.$name);
                }
                clearstatcache(true);
                $manifest=(new BackupInventory())->inspect(dirname($backup),basename($backup));
                if (($manifest['status'] ?? null)!=='verified') throw new \RuntimeException('Source manifests changed');
                foreach (['composer.json','composer.lock'] as $name) if (hash_file('sha256',$app.'/'.$name)!==$manifest['files'][$name]['sha256']) throw new \RuntimeException('Restored manifest mismatch');
                foreach ($names as $component) {
                    if (RecoveryIdentity::capture($app.'/'.$component,$component==='vendor'?$plan['links']:[])!==$identities[$component]['replacement']) throw new \RuntimeException('Restored component identity mismatch');
                }
                $actual=[];
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($app.'/vendor',\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST) as $entry) {
                    if ($entry->isLink()) {
                        $name=substr($entry->getPathname(),strlen($app.'/vendor/'));
                        $actual[$name]=['type'=>'link',...(new ComposerPathLinks())->resolve($app.'/vendor',$name)];
                        continue;
                    }
                    if (!$entry->isFile() && !$entry->isDir()) throw new \RuntimeException('Unsafe restored entry');
                    $name=substr($entry->getPathname(),strlen($app.'/vendor/') );
                    $actual[$name]=['type'=>$entry->isDir()?'directory':'file','mode'=>$entry->getPerms() & 0777];
                    if ($entry->isFile()) $actual[$name]+=['bytes'=>$entry->getSize(),'sha256'=>hash_file('sha256',$entry->getPathname())];
                }
                ksort($actual,SORT_STRING);
                if ($actual!==$data['entries']) throw new \RuntimeException('Restored vendor mismatch');
                $snapshot->verify($backup);
                $journal->record('completed');
                return $transaction;
            } catch (\Throwable $failure) {
                foreach (array_reverse($moves) as [$from,$to]) {
                    try { $journal->record('reverse_intent',['from'=>substr($to,strlen($root)+1),'to'=>substr($from,strlen($root)+1)]); } catch (\Throwable) {}
                    clearstatcache(true);
                    if (!WorkerPermissions::safePath($to) || !WorkerPermissions::safePath(dirname($from)) || file_exists($from) || is_link($from) || !rename($to,$from)) {
                        try { $journal->record('recovery_failed'); } catch (\Throwable) {}
                        throw new \RuntimeException('Fixture recovery incomplete: '.$transaction,0,$failure);
                    }
                    try { $journal->record('reverse_done',['from'=>substr($to,strlen($root)+1),'to'=>substr($from,strlen($root)+1)]); } catch (\Throwable) {}
                }
                try { $journal->record('reversed'); } catch (\Throwable) {}
                throw new \RuntimeException('Fixture replacement reversed: '.$transaction,0,$failure);
            }
        } finally { $lock->release(); }
    }
}
