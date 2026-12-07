<?php
require '/package/vendor/autoload.php';
use Simplydigital\SecurityAuditor\Reporting\NativeHostQuiescenceTransport;
use Simplydigital\SecurityAuditor\Reporting\LocalHostQuiescence;
$mode=$argv[1];
function app(): object {
    return new class {
        public function runningInConsole(): bool { return true; }
        public function environment(string $name): bool { return $name==='production' && $GLOBALS['mode']==='production'; }
    };
}
function config(string $key): mixed {
    return match($key) {
        'security-auditor.orchestration.enabled'=>$GLOBALS['mode']!=='disabled',
        'security-auditor.remediation.enabled'=>true,
        'security-auditor.orchestration.service_uid'=>10001,
        default=>null,
    };
}
$host=new LocalHostQuiescence(new NativeHostQuiescenceTransport());
$id='12345678-1234-1234-1234-123456789abc';
$result=match($mode) {
    'acquire'=>(function() use ($host,$id) { $host->acquire($id); return true; })(),
    'inspect'=>$host->held($id),
    'release'=>(function() use ($host,$id) { $host->release($id); return true; })(),
    default=>$host->supported(),
};
echo $result?'yes':'no';
