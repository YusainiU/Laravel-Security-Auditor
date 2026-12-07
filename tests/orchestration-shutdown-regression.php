<?php
require __DIR__.'/../vendor/autoload.php';
use Simplydigital\SecurityAuditor\Reporting\OrchestrationShutdown;
$count=0;
$check=function(bool $ok,string $label) use (&$count) {
    if (!$ok) throw new RuntimeException($label);
    $count++;
};
$s=new OrchestrationShutdown();
$check(!$s->requested(),'Initial state');
$s->assertRunning();
$s->request();
$check($s->requested(),'Requested');
$s->request();
$check($s->requested(),'Idempotent');
$blocked=false;
try { $s->assertRunning(); } catch (RuntimeException) { $blocked=true; }
$check($blocked,'Checkpoint');
if (!function_exists('pcntl_signal') || !function_exists('posix_kill') || !function_exists('pcntl_async_signals') || !function_exists('pcntl_signal_get_handler')) {
    throw new RuntimeException('Signal regression requires PCNTL and POSIX.');
}
$called=false;
$check($s->run(function() use (&$called) { $called=true; return 'unexpected'; })==='shutdown_requested','Pre-requested shutdown');
$check(!$called,'Callback not entered');
foreach ([SIGTERM,SIGINT] as $signal) {
    $previous=pcntl_signal_get_handler($signal);
    $async=pcntl_async_signals();
    $s=new OrchestrationShutdown();
    $result=$s->run(function($state) use ($signal,$check) {
        $check(!$state->requested(),'Before signal');
        $check(posix_kill(getmypid(),$signal),'Signal delivery');
        pcntl_signal_dispatch();
        $check($state->requested(),'After signal');
        return 'review_required';
    });
    $check($result==='review_required','Outcome preserved');
    $check(pcntl_signal_get_handler($signal)===$previous,'Handler restored');
    $check(pcntl_async_signals()===$async,'Async mode restored');
}
echo "PASS: ".$count." shutdown assertions\n";
