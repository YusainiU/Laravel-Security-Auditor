<?php
require dirname(__DIR__).'/src/Reporting/RemediationSnapshot.php';
use Simplydigital\SecurityAuditor\Reporting\RemediationSnapshot as Snapshot;
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Snapshot assertion failed'); }
check(Snapshot::count(['code'=>2,'findings'=>[]]) === null);
check(Snapshot::count(['code'=>0,'findings'=>[]]) === 0);
check(Snapshot::count(['code'=>1,'findings'=>['a/b'=>[[],[]],'abandoned'=>['c/d'=>null]]]) === 2);
check(Snapshot::changes(['a/b'=>'1','c/d'=>'2'],['a/b'=>'2','e/f'=>'3']) === [
'a/b'=>['before'=>'1','after'=>'2'],
'c/d'=>['before'=>'2','after'=>null],
'e/f'=>['before'=>null,'after'=>'3'],
]);
echo "Remediation snapshot smoke checks passed\n";
