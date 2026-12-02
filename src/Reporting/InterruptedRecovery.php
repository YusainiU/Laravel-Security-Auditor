<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class InterruptedRecovery
{
    // Fixture-only inspection and guarded reversal.
    public function inspectFixture(string $root,string $id): array
    {
        return $this->run($root,$id,false);
    }

    public function reverseFixture(string $root,string $id,?\Closure $atBoundary=null): array
    {
        return $this->run($root,$id,true,$atBoundary);
    }

    // Coordinate under a single lock; never guess when evidence is ambiguous.
    public function coordinateFixture(string $root,bool $reverse=false): array
    {
        $uid=function_exists('posix_geteuid') ? posix_geteuid() : null;
        if (!$uid || dirname($root)!==realpath(sys_get_temp_dir())
            || !preg_match('/^security-auditor-fixture-[a-f0-9]{32}$/D',basename($root))
            || !WorkerPermissions::privateDirectory($root,$uid)) throw new \RuntimeException('Unsafe fixture root');
        $lock=new DeploymentLock();
        if (!$lock->acquire($root.'/deployment.lock')) throw new \RuntimeException('Fixture lock occupied');
        try {
            $results=[];
            foreach (new \FilesystemIterator($root,\FilesystemIterator::SKIP_DOTS) as $entry) {
                $id=$entry->getFilename();
                if (!str_starts_with($id,'transaction-')) continue;
                try { $results[$id]=$this->run($root,$id,false,null,$lock); }
                catch (\Throwable) { $results[$id]=['status'=>'manual_review']; }
            }
            $unresolved=array_filter($results,static fn(array $r)=>!in_array($r['status'],['completed','reversed'],true));
            if ($reverse && count($unresolved)===1) {
                $id=array_key_first($unresolved);
                if ($unresolved[$id]['status']==='interrupted' && ($unresolved[$id]['identity_status'] ?? '')==='verified') {
                    $results[$id]=$this->run($root,$id,true,null,$lock);
                    $unresolved=[];
                }
            }
            return ['status'=>$unresolved?'blocked':'clear','transactions'=>$results];
        } finally { $lock->release(); }
    }

    private function run(string $root,string $id,bool $reverse,?\Closure $atBoundary=null,?DeploymentLock $held=null): array
    {
        $uid=function_exists('posix_geteuid') ? posix_geteuid() : null;
        if (!$uid || dirname($root)!==realpath(sys_get_temp_dir())
            || !preg_match('/^security-auditor-fixture-[a-f0-9]{32}$/D',basename($root))
            || !preg_match('/^transaction-[a-f0-9]{32}$/D',$id)
            || !WorkerPermissions::privateDirectory($root,$uid)
            || !WorkerPermissions::privateDirectory($root.'/'.$id,$uid)) throw new \RuntimeException('Unsafe fixture transaction');
        $lock=$held ?? new DeploymentLock();
        if (!$held && !$lock->acquire($root.'/deployment.lock')) throw new \RuntimeException('Fixture lock occupied');
        try {
            $path=$root.'/'.$id.'/journal.jsonl';
            if (!WorkerPermissions::safePath($path) || !is_file($path) || filesize($path)>1048576) throw new \RuntimeException('Unsafe journal');
            $raw=file_get_contents($path);
            if ($raw===false || !str_ends_with($raw,"\n")) throw new \RuntimeException('Incomplete journal');
            $rows=array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),explode("\n",rtrim($raw,"\n")));
            $first=$rows[0] ?? [];
            $stage=$first['details']['stage'] ?? '';
            if (($first['event'] ?? '')!=='prepared' || !is_string($stage) || !preg_match('/^restore-[a-f0-9]{32}$/D',$stage)) throw new \RuntimeException('Invalid preparation record');
            $topology=$first['details']['topology'] ?? [];
            $plan=$topology ? LinkedRecoveryInventory::journalPlan($topology) : ['names'=>['composer.json','composer.lock','vendor'],'links'=>[]];
            $names=$plan['names'];
            if (array_key_exists('components',$first['details']) && $first['details']['components']!==$names) {
                throw new \RuntimeException('Unsupported recovery component inventory');
            }
            $expected=[];
            foreach ($names as $name) {
                $expected[]=['from'=>'app/'.$name,'to'=>$id.'/original/'.$name];
                $expected[]=['from'=>$id.'/'.$stage.'/'.$name,'to'=>'app/'.$name];
            }
            $done=0; $pending=false; $status='interrupted';
            $reverseRows=[];
            foreach (array_slice($rows,1) as $row) {
                $event=$row['event'] ?? '';
                if ($reverseRows || in_array($event,['reverse_intent','reverse_done','reversed','recovery_failed'],true)) {
                    $reverseRows[]=$row; continue;
                }
                if ($status!=='interrupted') throw new \RuntimeException('Unexpected record after terminal event');
                if ($event==='move_intent' && !$pending && isset($expected[$done]) && ($row['details'] ?? null)===$expected[$done]) { $pending=true; continue; }
                if ($event==='move_done' && $pending && ($row['details'] ?? null)===$expected[$done]) { ++$done; $pending=false; continue; }
                if ($event==='completed' && $done===count($expected) && !$pending) { $status='completed'; continue; }
                // Reversal records need a separate replay protocol.
                if (in_array($event,['reverse_intent','reverse_done','reversed','recovery_failed'],true)) return ['status'=>'manual_review','confirmed_moves'=>$done,'pending_intent'=>$pending];
                throw new \RuntimeException('Unexpected journal sequence');
            }
            $locations=[];
            foreach ($names as $name) {
                foreach (['app'=>'app','original'=>$id.'/original','stage'=>$id.'/'.$stage] as $label=>$dir) {
                    $p=$root.'/'.$dir.'/'.$name;
                    clearstatcache(true);
                    if (is_link($p) || !WorkerPermissions::safePath(dirname($p))) throw new \RuntimeException('Unsafe recovery path');
                    $exists=file_exists($p);
                    if ($exists && !(($name==='vendor' || str_starts_with($name,'packages/'))?is_dir($p):is_file($p))) throw new \RuntimeException('Unexpected recovery entry');
                    $locations[$name][$label]=$exists;
                }
            }
            $candidates=[$done];
            if ($pending) $candidates[]=$done+1;
            $matches=[];
            $reversalPending=false; $reversalDone=0; $reversalStart=null;
            if ($reverseRows) {
                // The first reversal intent identifies the last applied forward move.
                $firstReverse=$reverseRows[0];
                foreach ($candidates as $candidate) {
                    if ($candidate===0 && ($firstReverse['event'] ?? '')==='reversed') $reversalStart=0;
                    if ($candidate>0 && ($firstReverse['event'] ?? '')==='reverse_intent' && ($firstReverse['details'] ?? null)===['from'=>$expected[$candidate-1]['to'],'to'=>$expected[$candidate-1]['from']]) $reversalStart=$candidate;
                }
                if ($reversalStart===null || $status!=='interrupted') throw new \RuntimeException('Invalid reversal start');
                foreach ($reverseRows as $row) {
                    $event=$row['event'] ?? '';
                    if ($status!=='interrupted') throw new \RuntimeException('Unexpected reversal record');
                    $i=$reversalStart-$reversalDone-1;
                    $details=$i>=0?['from'=>$expected[$i]['to'],'to'=>$expected[$i]['from']]:null;
                    if ($event==='reverse_intent' && !$reversalPending && $details!==null && ($row['details'] ?? null)===$details) { $reversalPending=true; continue; }
                    if ($event==='reverse_done' && $reversalPending && ($row['details'] ?? null)===$details) { ++$reversalDone; $reversalPending=false; continue; }
                    if ($event==='reversed' && !$reversalPending && $i<0) { $status='reversed'; continue; }
                    return ['status'=>'manual_review','confirmed_moves'=>$done,'pending_intent'=>$pending];
                }
                $remaining=$reversalStart-$reversalDone;
                $candidates=[$remaining];
                if ($reversalPending) $candidates[]=$remaining-1;
            }
            foreach ($candidates as $count) {
                $layout=[];
                foreach ($names as $index=>$name) {
                    $preserved=$count >= 2*$index+1;
                    $installed=$count >= 2*$index+2;
                    $layout[$name]=['app'=>!$preserved || $installed,'original'=>$preserved,'stage'=>!$installed];
                }
                if ($layout===$locations) $matches[]=$count;
            }
            $observed=count($matches)===1 ? $matches[0] : null;
            $identityStatus='not_checked';
            if ($observed!==null) {
                $identities=$first['details']['identities'] ?? null;
                $identityStatus='verified';
                foreach ($names as $index=>$name) {
                    foreach (['original','replacement'] as $kind) {
                        $digest=$identities[$name][$kind]['digest'] ?? null;
                        if (!is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D',$digest)) {
                            $identityStatus='missing_or_invalid';
                            break 2;
                        }
                    }
                }
                if ($identityStatus==='verified') {
                    try {
                        foreach ($names as $index=>$name) {
                            $original=$observed>=2*$index+1 ? $id.'/original' : 'app';
                            $replacement=$observed>=2*$index+2 ? 'app' : $id.'/'.$stage;
                            foreach (['original'=>$original,'replacement'=>$replacement] as $kind=>$dir) {
                                $actual=RecoveryIdentity::capture($root.'/'.$dir.'/'.$name,$name==='vendor'?$plan['links']:[]);
                                if (!hash_equals($identities[$name][$kind]['digest'],$actual['digest'])) {
                                    $identityStatus='mismatch';
                                    break 2;
                                }
                            }
                        }
                    } catch (\Throwable) {
                        $identityStatus='unavailable';
                    }
                }
            }
            if ($reverse) {
                if ($status!=='interrupted' || $observed===null || $identityStatus!=='verified') {
                    throw new \RuntimeException('Transaction not eligible for reversal');
                }
                // Append to the existing journal, never truncate or create it.
                $handle=fopen($path,'r+');
                if (!$handle) throw new \RuntimeException('Cannot open recovery journal');
                try {
                    $s=fstat($handle);
                    clearstatcache(true,$path);
                    $current=stat($path);
                    if (!$s || !$current || $s['dev']!==$current['dev'] || $s['ino']!==$current['ino']
                        || $s['uid']!==$uid || $s['nlink']!==1 || ($s['mode'] & 0170077)!==0100000
                        || stream_get_contents($handle)!==$raw || fseek($handle,0,SEEK_END)!==0) {
                        throw new \RuntimeException('Journal identity changed or unsafe');
                    }
                    $record=static function(string $event,array $details=[]) use ($handle): void {
                        $line=json_encode(['event'=>$event,'at'=>gmdate('c'),'details'=>$details],JSON_THROW_ON_ERROR)."\n";
                        if (fwrite($handle,$line)!==strlen($line) || !fflush($handle) || !fsync($handle)) throw new \RuntimeException('Recovery journal write failed');
                    };
                    // Resolve an already recorded reversal intent before continuing.
                    if ($reversalPending) {
                        $i=$reversalStart-$reversalDone-1;
                        $details=['from'=>$expected[$i]['to'],'to'=>$expected[$i]['from']];
                        if ($observed===$i) $record('reverse_done',$details);
                    }
                    // Reversal paths are generated locally, not taken from journal input.
                    for ($i=$observed-1;$i>=0;--$i) {
                        $from=$root.'/'.$expected[$i]['to'];
                        $to=$root.'/'.$expected[$i]['from'];
                        $name=$names[intdiv($i,2)];
                        $kind=$i%2===0?'original':'replacement';
                        clearstatcache(true);
                        if (!WorkerPermissions::safePath($from) || !WorkerPermissions::safePath(dirname($to))
                            || file_exists($to) || is_link($to)
                            || stat($from)['dev']!==stat(dirname($to))['dev']
                            || !hash_equals($identities[$name][$kind]['digest'],RecoveryIdentity::capture($from,$name==='vendor'?$plan['links']:[])['digest'])) {
                            throw new \RuntimeException('Unsafe reversal move');
                        }
                        $details=['from'=>$expected[$i]['to'],'to'=>$expected[$i]['from']];
                        if (!($reversalPending && $i===$reversalStart-$reversalDone-1)) $record('reverse_intent',$details);
                        if ($atBoundary) $atBoundary($i,'before_rename');
                        if (!rename($from,$to)) throw new \RuntimeException('Reversal move failed');
                        if ($atBoundary) $atBoundary($i,'after_rename');
                        $record('reverse_done',$details);
                        if ($atBoundary) $atBoundary($i,'after_done');
                    }
                    foreach ($names as $name) {
                        foreach (['original'=>'app','replacement'=>$id.'/'.$stage] as $kind=>$dir) {
                            if (!hash_equals($identities[$name][$kind]['digest'],RecoveryIdentity::capture($root.'/'.$dir.'/'.$name,$name==='vendor'?$plan['links']:[])['digest'])) throw new \RuntimeException('Final recovery identity mismatch');
                        }
                    }
                    $record('reversed');
                    return ['status'=>'reversed','reversed_moves'=>$observed,'identity_status'=>'verified'];
                } finally { fclose($handle); }
            }
            return [
                'status'=>$observed===null || $identityStatus!=='verified' ? 'manual_review' : $status,
                'identity_status'=>$identityStatus,
                'confirmed_moves'=>$done,
                'pending_intent'=>$pending,
                'locations'=>$locations,
                'observed_moves'=>$observed,
                'reconciliation'=>$observed===null ? 'inconsistent' : ($reverseRows ? 'reversal_reconciled' : (!$pending ? 'consistent' : ($observed===$done ? 'pending_not_applied' : 'pending_applied'))),
            ];
        } finally { if (!$held) $lock->release(); }
    }
}
