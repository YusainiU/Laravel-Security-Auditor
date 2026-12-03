<?php
require dirname(__DIR__).'/src/Reporting/ApplicationVerification.php';
use Simplydigital\SecurityAuditor\Reporting\ApplicationVerification as Verification;
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Verification assertion failed'); }
function config(string $key, mixed $default = null): mixed { return $GLOBALS['settings'][$key] ?? $default; }
function app(): object {
    return new class {
        public function environment(string $environment): bool {
            return ($GLOBALS['environment'] ?? 'testing') === $environment;
        }
    };
}
$GLOBALS['settings'] = ['security-auditor.verification.enabled'=>false];
check((new Verification())->run() === ['status'=>'disabled']);
foreach (['passed','disabled'] as $status) check(Verification::acceptable(['status'=>$status]));
foreach (['failed','timeout','error','unknown',null] as $status) check(!Verification::acceptable(['status'=>$status]));
check(!Verification::acceptable([]));
$env = Verification::testEnvironment('/tmp/isolated-fixture');
check($env['APP_ENV']==='testing');
check($env['DB_CONNECTION']==='sqlite');
check($env['DB_DATABASE']==='/tmp/isolated-fixture/test.sqlite');
check($env['DB_URL']===false && $env['DATABASE_URL']===false);
check($env['APP_CONFIG_CACHE']==='/tmp/isolated-fixture/config.php');
check($env['APP_MAINTENANCE_DRIVER']==='cache' && $env['APP_MAINTENANCE_STORE']==='array');
check($env['CACHE_STORE']==='array' && $env['SESSION_DRIVER']==='array');
check($env['QUEUE_CONNECTION']==='sync' && $env['MAIL_MAILER']==='array');
foreach (['WEB_ENABLED','REMEDIATION_ENABLED','ROLLBACK_ENABLED','TEST_ENABLED'] as $key) check($env['SECURITY_AUDITOR_'.$key]==='false');
$GLOBALS['environment'] = 'production';
foreach (['enabled','isolated_host'] as $key) {
    $GLOBALS['settings'] = ['security-auditor.verification.'.$key=>true];
    $refused = false;
    try { (new Verification())->run(); }
    catch (RuntimeException $e) { $refused = str_contains($e->getMessage(),'Production must not enable'); }
    check($refused);
}
echo "Application verification smoke checks passed\n";
