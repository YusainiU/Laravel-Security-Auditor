<?php
// Run from a disposable Laravel host root. Pass the package source checkout as argv[1].
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization;
use Simplydigital\SecurityAuditor\Authorization\RollbackAuthorization;
if (!$app->environment('local') || !$app->isDownForMaintenance() || config('database.default') !== 'sqlite' || config('security-auditor.remediation.enabled') !== false || config('security-auditor.rollback.enabled') !== false || config('security-auditor.remediation.allow_production') !== false) {
    throw new RuntimeException('Requires local maintenance SQLite host with mutation disabled.');
}
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label.PHP_EOL;
}
$source = realpath($argv[1] ?? '');
if (!$source || !is_file($source.'/src/Commands/FixCommand.php')) throw new RuntimeException('Pass package source checkout path.');
// Load current executable classes before their first use, without changing installed dependencies.
foreach (['Commands/FixCommand.php','Reporting/ResolutionPlan.php','Authorization/RemediationAuthorization.php','Authorization/RollbackAuthorization.php'] as $file) {
    require_once $source.'/src/'.$file;
}
$hashes = fn()=>array_map('hash_file', ['sha256','sha256'], [base_path('composer.json'),base_path('composer.lock')]);
$counts = fn()=>array_map(fn($t)=>DB::table($t)->count(), ['jobs','failed_jobs','security_auditor_remediations']);
$before=$hashes();
check($counts()===[0,0,0],'Empty initial queues and history');
$root=storage_path('app/security-auditor/int18-fixture-'.bin2hex(random_bytes(8)));
mkdir($root,0700);
mkdir($root.'/home',0700);
mkdir($root.'/cache',0700);
$binary=$root.'/composer';
$auth=$root.'/home/auth.json';
$secret='INT18_SYNTHETIC_SECRET_NOT_REAL';
$old=getenv('COMPOSER_AUTH');
try {
    config(['security-auditor.executables.composer'=>$binary,'security-auditor.environment.COMPOSER_HOME'=>$root.'/home','security-auditor.environment.COMPOSER_CACHE_DIR'=>$root.'/cache']);
    file_put_contents($binary, <<<'SH'
#!/bin/sh
[ -z "${COMPOSER_AUTH+x}" ] || exit 99
case " $* " in
 *" audit "*) printf '%s\n' '{"advisories":{"example/package":[{"advisoryId":"TEST-1"}]}}'; exit 1;;
 *" update "*)
   case " $* " in *" --dry-run "*) ;; *) exit 98;; esac
   [ "$COMPOSER_NO_INTERACTION" = 1 ] || exit 97
   case "$COMPOSER_NO_DEV" in 0|1) ;; *) exit 96;; esac
   printf '%s\n' 'INT18_SYNTHETIC_SECRET_NOT_REAL'
   if [ -f "$COMPOSER_HOME/fail" ]; then
       printf '%s\n' 'Permission denied (publickey) INT18_SYNTHETIC_SECRET_NOT_REAL' >&2
       exit 1
   fi
   printf '%s\n' 'Lock file operations: 0 installs, 1 update, 0 removals' '  - Upgrading example/package (1.0.0 => 1.0.1)' >&2
   exit 0;;
esac
exit 95
SH
    );
    chmod($binary,0700);
    putenv('COMPOSER_AUTH='.$secret);
    $run=function(array $args): array {
        $code=Artisan::call('security:fix',$args);
        return [$code,Artisan::output()];
    };
    [$code,$out]=$run(['--composer'=>true]);
    check($code===0 && str_contains($out,'dry-run passed') && !str_contains($out,$secret),'Actual CLI preview succeeds with inherited auth removed and output suppressed');
    touch($root.'/home/fail');
    [$code,$out]=$run(['--composer'=>true]);
    check($code===2 && str_contains($out,'authentication failed') && !str_contains($out,$secret),'CLI failure classified without synthetic secret');
    unlink($root.'/home/fail');
    file_put_contents($auth,'{}'); chmod($auth,0644);
    [$code,$out]=$run(['--composer'=>true]);
    check($code===2 && str_contains($out,'Audit incomplete'),'Unsafe authentication refused');
    unlink($auth);
    foreach (['composer','npm'] as $name) {
        [$code,$out]=$run(['--'.$name=>true,'--apply'=>true]);
        check($code===2,'Direct '.$name.' apply refused');
    }
    $user=new \Illuminate\Auth\GenericUser(['id'=>987654321]);
    $allowed=true;
    foreach (['run-security-audit','run-security-remediation','run-security-rollback'] as $gate) Gate::define($gate,function() use (&$allowed){return $allowed;});
    config(['security-auditor.remediation.enabled'=>true,'security-auditor.rollback.enabled'=>true]);
    $rem=new RemediationAuthorization(); $roll=new RollbackAuthorization();
    check($rem->allows($user) && $roll->allows($user),'Initial synthetic authorization granted');
    $allowed=false;
    check(!$rem->allows($user) && !$roll->allows($user),'Revoked authorization denied by both policies');
    config(['security-auditor.remediation.enabled'=>false,'security-auditor.rollback.enabled'=>false]);
    foreach (['RemediateComposer'=>'RemediationAuthorization','RollbackComposer'=>'RollbackAuthorization'] as $job=>$policy) {
        $code=file_get_contents($source.'/src/Jobs/'.$job.'.php');
        $needle='$currentUser = auth()->guard()->getProvider()->retrieveById($this->userId);';
        $pos=strpos($code,$needle);
        $marker=strpos($code,'$recoveryState->begin(');
        $block=$pos!==false && $marker!==false && $marker>$pos ? substr($code,$pos,$marker-$pos) : '';
        check(str_contains($block,$policy.'::class)->allows($currentUser)') && str_contains($block,"$". "finish('refused'") && str_contains($block,'return;'),$job.' source-order reauthorization guard (not worker execution)');
    }
    check($hashes()===$before,'Host Composer manifests unchanged');
    check($counts()===[0,0,0],'No queued jobs or remediation history created');
} finally {
    config(['security-auditor.remediation.enabled'=>false,'security-auditor.rollback.enabled'=>false]);
    if ($old===false) putenv('COMPOSER_AUTH'); else putenv('COMPOSER_AUTH='.$old);
    foreach ([$auth,$binary,$root.'/home/fail'] as $file) if (is_file($file)) unlink($file);
    rmdir($root.'/home'); rmdir($root.'/cache'); rmdir($root);
}
echo "INT18 focused regression passed.\n";
