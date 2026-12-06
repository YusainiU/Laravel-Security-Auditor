<?php
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('local') || !$app->isDownForMaintenance() || config('security-auditor.remediation.enabled')!==false || config('database.default')!=='sqlite') throw new RuntimeException('Requires disposable local maintenance-mode SQLite host.');
use Illuminate\Support\Facades\Cache;
use Simplydigital\SecurityAuditor\Reporting\PreviewApproval;
use Symfony\Component\Process\Process;
$approval=new PreviewApproval(Cache::store('database'));
if (($argv[1]??null)==='child') {
    $nonce=$argv[2];
    $binding=['synthetic-user','synthetic-fingerprint','scope','plan',(int)$argv[3]];
    $start=(float)$argv[4];
    echo "READY\n"; fflush(STDOUT);
    while(microtime(true)<$start) usleep(1000);
    try { $approval->consume($nonce,$binding,$binding[0],$binding[1]); echo "CONSUMED\n"; exit(0); }
    catch (RuntimeException $e) {
        if (!in_array($e->getMessage(),['Preview submission already in progress','Preview expired, changed or already used'],true)) exit(3);
        echo "REJECTED\n"; exit(2);
    }
}
for ($round=1;$round<=3;$round++) {
    $binding=['synthetic-user','synthetic-fingerprint','scope','plan',time()+60];
    $nonce=$approval->issue($binding);
    $start=microtime(true)+3;
    $children=[];
    try {
        for ($i=0;$i<2;$i++) {
            $p=new Process([PHP_BINARY,__FILE__,'child',$nonce,(string)$binding[4],(string)$start],getcwd(),null,null,15);
            $children[]=$p; $p->start();
        }
        while(microtime(true)<$start-0.1) {
            if (count(array_filter($children,fn($p)=>str_contains($p->getOutput(),"READY\n")))===2) break;
            usleep(10000);
        }
        if (count(array_filter($children,fn($p)=>str_contains($p->getOutput(),"READY\n")))!==2) throw new RuntimeException('Children not ready before barrier');
        $codes=[];
        foreach($children as $p) $codes[]=$p->wait();
        sort($codes);
        if ($codes!==[0,2] || Cache::store('database')->has('security-auditor:preview:'.$nonce)) throw new RuntimeException('Concurrent approval assertion failed');
        echo "PASS: Shared database cache concurrent approval round $round\n";
    } finally {
        foreach($children as $p) if($p->isRunning()) $p->stop();
        Cache::store('database')->forget('security-auditor:preview:'.$nonce);
    }
}
