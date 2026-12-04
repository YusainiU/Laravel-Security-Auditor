<?php
require __DIR__.'/../src/Reporting/PreviewScope.php';
require __DIR__.'/../src/Reporting/AuditorPackageGuard.php';
require __DIR__.'/../src/Reporting/AbandonedDatabaseJob.php';

use Simplydigital\SecurityAuditor\Reporting\{PreviewScope,AuditorPackageGuard,AbandonedDatabaseJob};

function check(bool $ok): void {
    if (!$ok) throw new RuntimeException('Guard assertion failed');
}
function refuses(callable $fn): void {
    try { $fn(); } catch (RuntimeException) { return; }
    throw new LogicException('Expected refusal');
}
$a = ['twig/twig'=>[], 'symfony/http-kernel'=>[]];
check(PreviewScope::fingerprint($a) === PreviewScope::fingerprint(array_reverse($a,true)));
refuses(fn()=>PreviewScope::assertMatches(PreviewScope::fingerprint($a), ['twig/twig'=>[]]));
refuses(fn()=>PreviewScope::assertMatches(null,$a));
$file = tempnam(sys_get_temp_dir(),'auditor-guard-');
try {
    $package = ['name'=>AuditorPackageGuard::PACKAGE,'version'=>'dev-main','source'=>['reference'=>'a']];
    file_put_contents($file,json_encode(['packages'=>[$package]]));
    $entry = AuditorPackageGuard::entry($file);
    AuditorPackageGuard::assertUnchanged($entry,$file);
    $package['source']['reference']='b';
    file_put_contents($file,json_encode(['packages'=>[$package]]));
    refuses(fn()=>AuditorPackageGuard::assertUnchanged($entry,$file));
    file_put_contents($file,json_encode(['packages'=>[]]));
    refuses(fn()=>AuditorPackageGuard::entry($file));
} finally { unlink($file); }

$id = '46f253fc-3731-4fc8-ae16-be41a67dd2fa';
$class = 'Simplydigital\SecurityAuditor\Jobs\RollbackComposer';
$command = 'O:'.strlen($class).':"'.$class.'":4:{s:5:"tries";i:1;s:7:"timeout";i:1800;s:13:"failOnTimeout";b:1;s:2:"id";s:36:"'.$id.'";}';
$row = (object)['queue'=>'security-remediation','attempts'=>1,'reserved_at'=>123,
    'payload'=>json_encode(['displayName'=>$class,'job'=>'Illuminate\Queue\CallQueuedHandler@call',
        'data'=>['commandName'=>$class,'command'=>$command]])];
check(AbandonedDatabaseJob::matches($row,$id,'composer-rollback'));
check(!AbandonedDatabaseJob::matches($row,$id,'composer'));
check(!AbandonedDatabaseJob::matches($row,'00000000-0000-0000-0000-000000000000','composer-rollback'));
$row->attempts=2;
check(!AbandonedDatabaseJob::matches($row,$id,'composer-rollback'));
echo "Reconciliation guard smoke checks passed\n";
