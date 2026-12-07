<?php
require __DIR__.'/../vendor/autoload.php';
use Simplydigital\SecurityAuditor\Reporting\OrchestrationServiceIdentity;
$count=0;
foreach ([1000,'1000',1001,'1001',null,false,true,0,'0',-1,'-1','01000',' 1000','1000 ',1000.0,'1e3','1000.0',[],new stdClass(),'4294967295','9999999999'] as $configured) {
    foreach ([0,1000,1001,'1000',null] as $effective) {
        $expected = (($configured === 1000 || $configured === '1000') && $effective === 1000)
            || (($configured === 1001 || $configured === '1001') && $effective === 1001);
        if (OrchestrationServiceIdentity::matches($configured,$effective) !== $expected) {
            throw new RuntimeException('Identity classification failed at case '.$count);
        }
        $count++;
    }
}
echo "PASS: ".$count." service identity assertions\n";
