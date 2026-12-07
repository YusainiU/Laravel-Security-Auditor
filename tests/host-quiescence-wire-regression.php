<?php
require __DIR__.'/../vendor/autoload.php';
use Simplydigital\SecurityAuditor\Reporting\HostQuiescenceWire as Wire;
use Simplydigital\SecurityAuditor\Reporting\UnixHostQuiescenceTransport;
$count=0;
$check=function(bool $ok) use (&$count) { if (!$ok) throw new RuntimeException('Wire case '.$count); $count++; };
$id='12345678-abcd-4321-9876-123456789abc';
$nonce=str_repeat('a',64);
foreach (['capability'=>'supported','acquire'=>'held','inspect'=>'held','release'=>'released'] as $action=>$state) {
    $op=$action==='capability'?null:$id;
    $request=Wire::request($action,$op,$nonce);
    $check(json_decode($request,true)===['version'=>1,'action'=>$action,'operation_id'=>$op,'nonce'=>$nonce]);
    $data=['version'=>1,'action'=>$action,'operation_id'=>$op,'nonce'=>$nonce,'state'=>$state];
    $wire=json_encode($data)."\n";
    $check(Wire::response($action,$op,$nonce,$wire)===$state);
    foreach ([rtrim($wire),$wire."\n",str_repeat('x',4097),str_replace($nonce,str_repeat('b',64),$wire),str_replace('"version":1','"version":1,"version":1',$wire),json_encode(array_merge($data,['extra'=>true]))."\n",json_encode(array_merge($data,['action'=>'unknown']))."\n",json_encode(array_merge($data,['operation_id'=>'wrong']))."\n"] as $bad) {
        $check(Wire::response($action,$op,$nonce,$bad)===null);
    }
}
foreach (['/tmp/untrusted.sock','/run/../bad.sock','/run/nonexistent-auditor-test/controller.sock'] as $path) {
    $check((new UnixHostQuiescenceTransport($path,1))->exchange('capability',null)===null);
}
$check((new UnixHostQuiescenceTransport('/run/nonexistent-auditor-test/controller.sock',0))->exchange('capability',null)===null);
echo "PASS: ".$count." host wire assertions\n";
