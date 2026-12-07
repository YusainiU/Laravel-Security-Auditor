<?php
require __DIR__.'/../vendor/autoload.php';

use Simplydigital\SecurityAuditor\Reporting\OrchestrationServiceReadiness as Readiness;

$now = 1000;
$count = 0;
foreach ([true,false] as $enabled) {
    foreach ([true,false] as $unresolved) {
        foreach ([null,[],['at'=>'999','result'=>'completed'],['at'=>1001,'result'=>'completed'],['at'=>910,'result'=>'completed'],['at'=>911,'result'=>'completed'],['at'=>999,'result'=>'no_request'],['at'=>999,'result'=>'review_required'],['at'=>999,'result'=>'deployment_busy'],['at'=>999,'result'=>'unknown']] as $i=>$record) {
            $expected = $unresolved ? 'review_required' : (!$enabled ? 'disabled' : ['unavailable','unavailable','unavailable','unavailable','stale','recently_verified','recently_verified','review_required','unavailable','unavailable'][$i]);
            if (Readiness::classify($enabled,$unresolved,$record,$now) !== $expected) throw new RuntimeException('Unexpected readiness classification '.$i);
            $count++;
        }
    }
}
echo "PASS: ".$count." service readiness assertions\n";
