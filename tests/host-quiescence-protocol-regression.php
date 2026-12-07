<?php
require __DIR__.'/../vendor/autoload.php';
use Simplydigital\SecurityAuditor\Reporting\HostQuiescenceProtocol as Protocol;
$count=0;
$check=function(bool $ok) use (&$count) {
    if (!$ok) throw new RuntimeException('Protocol case '.$count);
    $count++;
};
$id='12345678-abcd-4321-9876-123456789abc';
foreach (['capability','acquire','inspect','release','unknown'] as $action) {
    foreach ([null,$id,strtoupper($id),'../bad',123,false,[]] as $value) {
        $valid=$action==='capability' ? $value===null : $action!=='unknown' && $value===$id;
        $check(Protocol::validRequest($action,$value)===$valid);
    }
}
foreach (['capability'=>['supported','unsupported'],'acquire'=>['held','uncertain'],'inspect'=>['held','released','uncertain'],'release'=>['released','uncertain']] as $action=>$allowed) {
    $op=$action==='capability'?null:$id;
    foreach (['supported','unsupported','held','released','uncertain','unknown',true,null,[]] as $state) {
        $payload=['version'=>1,'action'=>$action,'operation_id'=>$op,'state'=>$state];
        $check(Protocol::response($action,$op,$payload)===(in_array($state,$allowed,true)?$state:null));
    }
    $payload=['version'=>1,'action'=>$action,'operation_id'=>$op,'state'=>$allowed[0]];
    foreach ([null,[],array_merge($payload,['version'=>'1']),array_merge($payload,['action'=>'unknown']),array_merge($payload,['operation_id'=>'wrong']),array_merge($payload,['extra'=>true]),array_diff_key($payload,['operation_id'=>true])] as $bad) {
        $check(Protocol::response($action,$op,$bad)===null);
    }
}
echo "PASS: ".$count." host quiescence protocol assertions\n";
