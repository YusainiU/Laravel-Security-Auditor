<?php
require __DIR__.'/../vendor/autoload.php';

use Simplydigital\SecurityAuditor\Reporting\NativeHostQuiescenceTransport;

final class NativeFixture {
    public static string $scenario='web';
    public function runningInConsole(): bool { return self::$scenario!=='web'; }
    public function environment(string $name): bool { return $name==='production' && self::$scenario==='production'; }
}
function app(): NativeFixture { return new NativeFixture(); }
function config(string $key): mixed {
    return match($key) {
        'security-auditor.orchestration.enabled'=>NativeFixture::$scenario!=='disabled',
        'security-auditor.remediation.enabled'=>NativeFixture::$scenario!=='remediation_disabled',
        'security-auditor.orchestration.service_uid'=>NativeFixture::$scenario==='wrong_uid'?0:(function_exists('posix_geteuid')?posix_geteuid():0),
        default=>null,
    };
}
$count=0;
$transport=new NativeHostQuiescenceTransport();
foreach (['web','production','disabled','remediation_disabled','wrong_uid'] as $scenario) {
    NativeFixture::$scenario=$scenario;
    foreach (['capability'=>null,'acquire'=>'12345678-abcd-4321-9876-123456789abc','inspect'=>'12345678-abcd-4321-9876-123456789abc','release'=>'12345678-abcd-4321-9876-123456789abc'] as $action=>$id) {
        if ($transport->exchange($action,$id)!==null) throw new RuntimeException('Unexpected transport acceptance');
        $count++;
    }
}
NativeFixture::$scenario='valid';
foreach (['unknown','acquire','release','inspect'] as $action) {
    if ($transport->exchange($action,null)!==null) throw new RuntimeException('Invalid request accepted');
    $count++;
}
echo "PASS: $count native PHP transport refusal assertions\n";
