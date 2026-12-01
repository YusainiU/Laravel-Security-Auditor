<?php
require_once __DIR__.'/../src/Reporting/WorkerReadiness.php';
use Simplydigital\SecurityAuditor\Reporting\WorkerReadiness;

$now = 1000;
$valid = ['connection'=>'database','queue'=>'security-remediation','at'=>$now,'console'=>true];
if (!WorkerReadiness::fresh($valid, 'database', $now)) {
    throw new RuntimeException('Fresh acknowledgement rejected');
}
foreach ([null, [], array_replace($valid,['at'=>700]), array_replace($valid,['at'=>1001]), array_replace($valid,['at'=>'1000']), array_replace($valid,['queue'=>'default']), array_replace($valid,['connection'=>'redis']), array_replace($valid,['console'=>false])] as $record) {
    if (WorkerReadiness::fresh($record, 'database', $now)) {
        throw new RuntimeException('Invalid acknowledgement accepted');
    }
}
echo "Worker readiness smoke checks passed\n";
