<?php
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Simplydigital\SecurityAuditor\Reporting\PreviewApproval;

if ($argc !== 2 || !is_file($argv[1])) throw new RuntimeException('Supply trusted Laravel vendor/autoload.php');
require $argv[1];
require __DIR__.'/../src/Reporting/PreviewApproval.php';
function check(bool $ok): void { if (!$ok) throw new LogicException('Assertion failed'); }
function refuses(callable $fn): void {
    try { $fn(); } catch (RuntimeException $e) { return; }
    throw new LogicException('Expected refusal');
}
$store = new ArrayStore();
$cache = new Repository($store);
$approval = new PreviewApproval($cache);
$binding = ['user1','manifest','scope','plan',time()+300];
$n = $approval->issue($binding);
$approval->consume($n,$binding,'user1','manifest');
echo "PASS valid preview\n";
refuses(fn()=>$approval->consume($n,$binding,'user1','manifest'));
echo "PASS replay refusal\n";
$expired = array_replace($binding,[4=>time()-1]);
$n = $approval->issue($expired);
refuses(fn()=>$approval->consume($n,$expired,'user1','manifest'));
echo "PASS expiry refusal\n";
$n = $approval->issue($binding);
refuses(fn()=>$approval->consume($n,$binding,'user2','manifest'));
echo "PASS user refusal\n";
refuses(fn()=>$approval->consume($n,$binding,'user1','changed'));
echo "PASS manifest refusal\n";
foreach ([2=>'scope',3=>'plan'] as $index=>$label) {
    $changed = array_replace($binding,[$index=>'changed']);
    refuses(fn()=>$approval->consume($n,$changed,'user1','manifest'));
    echo "PASS $label refusal\n";
}
$lock = $store->lock('security-auditor:preview:'.$n.':consume',60);
check($lock->get());
refuses(fn()=>$approval->consume($n,$binding,'user1','manifest'));
check($lock->isOwnedByCurrentProcess());
$lock->release();
echo "PASS competing lock protection\n";
$approval->consume($n,$binding,'user1','manifest');
refuses(fn()=>$approval->consume(str_repeat('a',64),$binding,'user1','manifest'));
echo "PASS missing token refusal\n";
$broken = new class extends ArrayStore {
    public function put($key,$value,$seconds) { return false; }
};
refuses(fn()=>(new PreviewApproval(new Repository($broken)))->issue($binding));
echo "PASS persistence failure refusal\n";
