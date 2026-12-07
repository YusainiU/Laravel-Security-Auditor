<?php
require __DIR__.'/../vendor/autoload.php';

use Simplydigital\SecurityAuditor\Reporting\NativeTransportProcess;

$fixture= <<<'CHILD'
$mode=$argv[1];
$request=json_decode(stream_get_contents(STDIN),true,4,JSON_THROW_ON_ERROR);
if ($mode==='timeout') { sleep(15); exit(0); }
if ($mode==='oversize') { echo str_repeat('x',4097); exit(0); }
if ($mode==='stderr') { fwrite(STDERR,'PRIVATE_FIXTURE_SECRET'); exit(0); }
if ($mode==='malformed') { echo "invalid\n"; exit(0); }
if ($mode==='environment') {
    foreach (['AUDITOR_FIXTURE_SECRET','AUDITOR_ENV_SECRET','AUDITOR_SERVER_SECRET','LD_PRELOAD'] as $key) {
        if (getenv($key)!==false) exit(3);
    }
    if (getenv('PATH')!=='/usr/bin:/bin' || getenv('LANG')!=='C' || getcwd()!=='/') exit(4);
}
$request['state']='supported';
if ($mode==='nonce') $request['nonce']=str_repeat('b',64);
if ($mode==='action') $request['action']='inspect';
if ($mode==='duplicate') { echo substr(json_encode($request),0,-1).',"state":"supported"}'."\n"; exit(0); }
echo json_encode($request)."\n";
if ($mode==='exit') exit(2);
CHILD;
putenv('AUDITOR_FIXTURE_SECRET=PRIVATE_FIXTURE_SECRET');
$_ENV['AUDITOR_ENV_SECRET']='PRIVATE_FIXTURE_SECRET';
$_SERVER['AUDITOR_SERVER_SECRET']='PRIVATE_FIXTURE_SECRET';
$count=0;
try {
    foreach (['success','environment','oversize','stderr','malformed','nonce','action','duplicate','exit','timeout'] as $mode) {
        $start=microtime(true);
        $result=NativeTransportProcess::exchange([PHP_BINARY,'-n','-r',$fixture,$mode],'capability',null,str_repeat('a',64),1);
        $expected=in_array($mode,['success','environment'],true)?'supported':null;
        if ($result!==$expected) throw new RuntimeException("Unexpected result: $mode");
        $count++;
        if ($mode==='timeout') {
            $elapsed=microtime(true)-$start;
            if ($elapsed<0.8 || $elapsed>5) throw new RuntimeException('Unexpected timeout duration');
            $count++;
        }
    }
    foreach ([0,41] as $timeout) {
        if (NativeTransportProcess::exchange([PHP_BINARY,'-n','-r',$fixture,'success'],'capability',null,str_repeat('a',64),$timeout)!==null) throw new RuntimeException('Invalid timeout accepted');
        $count++;
    }
} finally {
    putenv('AUDITOR_FIXTURE_SECRET');
    unset($_ENV['AUDITOR_ENV_SECRET'],$_SERVER['AUDITOR_SERVER_SECRET']);
}
echo "PASS: $count native subprocess assertions\n";
