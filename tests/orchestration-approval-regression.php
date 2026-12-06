<?php
require __DIR__.'/../vendor/autoload.php';
use Simplydigital\SecurityAuditor\Reporting\ApprovedOrchestrationPayload;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationRequestApproval;

$now = 1800000000;
$digest = str_repeat('a',64);
$payload = fn ($expiry) => (new ApprovedOrchestrationPayload($digest,$digest,$digest,$expiry))->encode();
$count = 0;
$check = function (bool $ok, string $message) use (&$count): void {
    if (!$ok) throw new RuntimeException($message);
    $count++;
};
$unexpected = fn () => throw new LogicException('Unexpected callback');
foreach ([null,42,'','{','[]',str_repeat('x',257),$payload($now),$payload($now-1),$payload($now+301)] as $invalid) {
    $check(OrchestrationRequestApproval::validate($invalid,$now,$unexpected,$unexpected) === null,'Invalid approval accepted');
}
$valid = $payload($now+300);
$check(OrchestrationRequestApproval::validate($valid,$now,fn () => $digest,fn () => true)?->encode() === $valid,'Valid approval rejected');
$check(OrchestrationRequestApproval::validate($valid,$now,fn () => str_repeat('b',64),$unexpected) === null,'Changed fingerprint accepted');
$check(OrchestrationRequestApproval::validate($valid,$now,fn () => null,$unexpected) === null,'Missing fingerprint accepted');
foreach ([false,null,1] as $denied) {
    $check(OrchestrationRequestApproval::validate($valid,$now,fn () => $digest,fn () => $denied) === null,'Invalid authorization accepted');
}
foreach ([[$unexpected,fn () => true],[fn () => $digest,$unexpected]] as [$fingerprint,$auth]) {
    $caught = false;
    try { OrchestrationRequestApproval::validate($valid,$now,$fingerprint,$auth); }
    catch (LogicException) { $caught = true; }
    $check($caught,'Infrastructure exception swallowed');
}
echo "PASS: ".$count." coordinator approval assertions\n";
