<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class InterruptedRecovery
{
    // Read-only inspection. Never replay untrusted journal paths.
    public function inspectFixture(string $root,string $id): array
    {
        $uid=function_exists('posix_geteuid') ? posix_geteuid() : null;
        if (!$uid || dirname($root)!==realpath(sys_get_temp_dir())
            || !preg_match('/^security-auditor-fixture-[a-f0-9]{32}$/D',basename($root))
            || !preg_match('/^transaction-[a-f0-9]{32}$/D',$id)
            || !WorkerPermissions::privateDirectory($root,$uid)
            || !WorkerPermissions::privateDirectory($root.'/'.$id,$uid)) throw new \RuntimeException('Unsafe fixture transaction');
        $lock=new DeploymentLock();
        if (!$lock->acquire($root.'/deployment.lock')) throw new \RuntimeException('Fixture lock occupied');
        try {
            $path=$root.'/'.$id.'/journal.jsonl';
            if (!WorkerPermissions::safePath($path) || !is_file($path) || filesize($path)>1048576) throw new \RuntimeException('Unsafe journal');
            $raw=file_get_contents($path);
            if ($raw===false || !str_ends_with($raw,"\n")) throw new \RuntimeException('Incomplete journal');
            $rows=array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),explode("\n",rtrim($raw,"\n")));
            $first=$rows[0] ?? [];
            $stage=$first['details']['stage'] ?? '';
            if (($first['event'] ?? '')!=='prepared' || !is_string($stage) || !preg_match('/^restore-[a-f0-9]{32}$/D',$stage)) throw new \RuntimeException('Invalid preparation record');
            $expected=[];
            foreach (['composer.json','composer.lock','vendor'] as $name) {
                $expected[]=['from'=>'app/'.$name,'to'=>$id.'/original/'.$name];
                $expected[]=['from'=>$id.'/'.$stage.'/'.$name,'to'=>'app/'.$name];
            }
            $done=0; $pending=false; $status='interrupted';
            foreach (array_slice($rows,1) as $row) {
                $event=$row['event'] ?? '';
                if ($status!=='interrupted') throw new \RuntimeException('Unexpected record after terminal event');
                if ($event==='move_intent' && !$pending && isset($expected[$done]) && ($row['details'] ?? null)===$expected[$done]) { $pending=true; continue; }
                if ($event==='move_done' && $pending && ($row['details'] ?? null)===$expected[$done]) { ++$done; $pending=false; continue; }
                if ($event==='completed' && $done===6 && !$pending) { $status='completed'; continue; }
                // Reversal records need a separate replay protocol.
                if (in_array($event,['reverse_intent','reverse_done','reversed','recovery_failed'],true)) return ['status'=>'manual_review','confirmed_moves'=>$done,'pending_intent'=>$pending];
                throw new \RuntimeException('Unexpected journal sequence');
            }
            $locations=[];
            foreach (['composer.json','composer.lock','vendor'] as $name) {
                foreach (['app'=>'app','original'=>$id.'/original','stage'=>$id.'/'.$stage] as $label=>$dir) {
                    $p=$root.'/'.$dir.'/'.$name;
                    clearstatcache(true);
                    if (is_link($p) || !WorkerPermissions::safePath(dirname($p))) throw new \RuntimeException('Unsafe recovery path');
                    $exists=file_exists($p);
                    if ($exists && !($name==='vendor'?is_dir($p):is_file($p))) throw new \RuntimeException('Unexpected recovery entry');
                    $locations[$name][$label]=$exists;
                }
            }
            $candidates=[$done];
            if ($pending) $candidates[]=$done+1;
            $matches=[];
            foreach ($candidates as $count) {
                $layout=[];
                foreach (['composer.json','composer.lock','vendor'] as $index=>$name) {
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
                foreach (['composer.json','composer.lock','vendor'] as $index=>$name) {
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
                        foreach (['composer.json','composer.lock','vendor'] as $index=>$name) {
                            $original=$observed>=2*$index+1 ? $id.'/original' : 'app';
                            $replacement=$observed>=2*$index+2 ? 'app' : $id.'/'.$stage;
                            foreach (['original'=>$original,'replacement'=>$replacement] as $kind=>$dir) {
                                $actual=RecoveryIdentity::capture($root.'/'.$dir.'/'.$name);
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
            return [
                'status'=>$observed===null || $identityStatus!=='verified' ? 'manual_review' : $status,
                'identity_status'=>$identityStatus,
                'confirmed_moves'=>$done,
                'pending_intent'=>$pending,
                'locations'=>$locations,
                'observed_moves'=>$observed,
                'reconciliation'=>$observed===null ? 'inconsistent' : (!$pending ? 'consistent' : ($observed===$done ? 'pending_not_applied' : 'pending_applied')),
            ];
        } finally { $lock->release(); }
    }
}
