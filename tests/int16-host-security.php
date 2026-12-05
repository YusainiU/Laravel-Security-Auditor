<?php
// Run from the disposable Laravel host root, not the package checkout.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('local') || !$app->isDownForMaintenance() || config('security-auditor.remediation.enabled') !== false || config('database.default') !== 'sqlite') {
    throw new RuntimeException('Requires local maintenance-mode SQLite host with remediation disabled.');
}
use Simplydigital\SecurityAuditor\Reporting\ComposerInstallMode;
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;
use Simplydigital\SecurityAuditor\Livewire\SecurityDashboard;
use Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label.PHP_EOL;
}
function denied(callable $fn,int $status): bool {
    try { $fn(); } catch (\Illuminate\Auth\Access\AuthorizationException $e) { return $status === 403; }
    catch (HttpExceptionInterface $e) { return $e->getStatusCode() === $status; }
    return false;
}
$root = storage_path('app/security-auditor/int16-fixture-'.bin2hex(random_bytes(8)));
mkdir($root,0700);
mkdir($root.'/home',0700);
mkdir($root.'/cache',0700);
$auth=$root.'/home/auth.json';
$binary=$root.'/composer';
$secret='INT16_SYNTHETIC_SECRET_NOT_REAL';
$old=getenv('COMPOSER_AUTH');
try {
    config(['security-auditor.environment.COMPOSER_HOME'=>$root.'/home','security-auditor.environment.COMPOSER_CACHE_DIR'=>$root.'/cache','security-auditor.executables.composer'=>$binary,'cache.default'=>'array']);
    file_put_contents($binary, <<<'SH'
#!/bin/sh
if [ -n "${COMPOSER_AUTH+x}" ]; then exit 99; fi
case " $* " in
  *" audit "*) printf '%s\n' '{"advisories":{"example/package":[{"advisoryId":"TEST-1","title":"Synthetic advisory"}]}}'; exit 1;;
  *" update "*) printf '%s\n' 'Permission denied (publickey) INT16_SYNTHETIC_SECRET_NOT_REAL' >&2; exit 1;;
esac
exit 98
SH
    );
    chmod($binary,0700);
    putenv('COMPOSER_AUTH='.$secret);
    $scan=fn() => (new DependencyScanner())->scan('composer',base_path());
    check($scan()['code']===1,'Absent dedicated auth; inherited auth removed in subprocess');
    file_put_contents($auth,'{"github-oauth":{"github.com":"'.$secret.'"}}');
    chmod($auth,0600);
    check($scan()['code']===1 && ComposerInstallMode::environment(true)['COMPOSER_AUTH']===false,'Private synthetic auth accepted');
    foreach (['permissions','malformed','symlink'] as $case) {
        if (is_link($auth) || file_exists($auth)) unlink($auth);
        if ($case==='symlink') { file_put_contents($root.'/target','{}'); chmod($root.'/target',0600); symlink($root.'/target',$auth); }
        else { file_put_contents($auth,$case==='malformed'?'invalid':'{}'); chmod($auth,$case==='permissions'?0644:0600); }
        $result=$scan();
        check($result['code']===2 && str_contains(json_encode($result),'authentication configuration unsafe'), 'Scanner rejects '.$case);
        $rejected=false;
        try { ComposerInstallMode::environment(true); } catch (RuntimeException $e) { $rejected=$e->getMessage()==='Unsafe dedicated Composer authentication configuration.'; }
        check($rejected,'Worker environment rejects '.$case);
    }
    unlink($auth);
    config(['security-auditor.web_enabled'=>true]);
    auth()->forgetGuards();
    check(denied(fn()=>(new SecurityDashboard())->boot(),403),'Guest dashboard denied');
    $user=new \Illuminate\Auth\GenericUser(['id'=>987654321]);
    auth()->setUser($user);
    Gate::define('run-security-audit',fn()=>false);
    check(denied(fn()=>(new SecurityDashboard())->boot(),403),'Unauthorized dashboard denied');
    Gate::define('run-security-audit',fn()=>true);
    Gate::define('run-security-remediation',fn()=>true);
    $dashboard=new SecurityDashboard();
    $dashboard->boot();
    $dashboard->previewRemediation('composer');
    check(($dashboard->preview['status']??null)==='Composer dry-run failed.' && str_contains($dashboard->preview['output']??'','authentication failed') && $dashboard->previewNonce===null && !str_contains(json_encode([$dashboard->preview,$dashboard->results]),$secret),'Dashboard failure sanitized; no approval issued');
    check(denied(fn()=>$dashboard->applyRemediation(),403),'Disabled remediation denied');
    config(['security-auditor.remediation.enabled'=>true,'security-auditor.remediation.connection'=>'database','queue.connections.database.retry_after'=>2100]);
    check(denied(fn()=>$dashboard->applyRemediation(),422),'Missing preview approval denied');
    check(!RemediationAuthorization::permitted(true,true,true,true,true,true),'Production prohibition survives all opt-ins');
    echo "INT16 synthetic host security checks passed.\n";
} finally {
    if ($old===false) putenv('COMPOSER_AUTH'); else putenv('COMPOSER_AUTH='.$old);
    foreach ([$auth,$root.'/target',$binary] as $file) if (is_link($file)||is_file($file)) unlink($file);
    rmdir($root.'/home'); rmdir($root.'/cache'); rmdir($root);
}
