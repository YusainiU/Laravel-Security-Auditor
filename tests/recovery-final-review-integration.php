<?php
use Illuminate\Cache\ArrayStore;
use Illuminate\Database\Capsule\Manager;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\RecoveryFinalReview;

if ($argc !== 2 || !is_file($argv[1])) throw new RuntimeException('Supply trusted Laravel vendor/autoload.php');
require $argv[1];
require __DIR__.'/../src/Models/Remediation.php';
require __DIR__.'/../src/Reporting/RecoveryFinalReview.php';
function check(bool $ok, string $message): void {
    if (!$ok) throw new LogicException($message);
}
function refuses(callable $fn, string $message): void {
    try { $fn(); } catch (RuntimeException $e) {
        check($e->getMessage()===$message,'Unexpected refusal: '.$e->getMessage());
        return;
    }
    throw new LogicException('Expected refusal');
}
$c = new Manager();
$c->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>'']);
$c->bootEloquent();
$db = $c->getConnection();
$db->statement('CREATE TABLE jobs (id INTEGER PRIMARY KEY, queue TEXT)');
$db->statement('CREATE TABLE security_auditor_remediations (id TEXT PRIMARY KEY, backup_id TEXT, status TEXT, verification TEXT, message TEXT, created_at TEXT, updated_at TEXT)');
$id = '46f253fc-3731-4fc8-ae16-be41a67dd2fa';
$db->table('security_auditor_remediations')->insert(['id'=>$id,'backup_id'=>$id,'status'=>'recovered','verification'=>json_encode(['reconciliation'=>['queue_cleanup_pending'=>false]])]);
$store = new ArrayStore();
$key = 'security-auditor:web-audit';
$verify = static function (): void {};
$run = fn(callable $v)=>RecoveryFinalReview::run($db,'jobs',$id,$store->lock($key,300),$v);
$snapshot = fn()=> (array)$db->table('security_auditor_remediations')->where('id',$id)->first();
$before = $snapshot();
$owner = $store->lock($key,300);
check($owner->get(),'Cannot establish competing lock');
refuses(fn()=>$run($verify),'Audit lock remains occupied');
check($owner->isOwnedByCurrentProcess() && $snapshot()===$before,'Competing owner or history changed');
$owner->release();
echo "PASS occupied lock and ownership protection\n";
refuses(fn()=>$run(static function (): void { throw new RuntimeException('injected verification failure'); }),'injected verification failure');
$probe = $store->lock($key,300);
check($probe->get() && $snapshot()===$before,'Verification failure leaked lock or changed history');
$probe->release();
echo "PASS verification failure releases own lock\n";
$db->table('jobs')->insert(['id'=>1,'queue'=>'security-remediation']);
refuses(fn()=>$run($verify),'Final review prerequisites not satisfied');
check($snapshot()===$before && $db->table('jobs')->count()===1,'Queue refusal mutated state');
$db->table('jobs')->delete();
echo "PASS nonempty queue refusal\n";
$run($verify);
$after = $snapshot();
check($after['status']==='reconciled' && isset(json_decode($after['verification'],true)['reconciliation']['review_finished_at']),'Review not persisted');
$probe = $store->lock($key,300);
check($probe->get(),'Successful review leaked lock');
$probe->release();
echo "PASS successful final review\n";
refuses(fn()=>$run($verify),'Final review prerequisites not satisfied');
check($snapshot()===$after,'Repeated review changed history');
echo "PASS repeated review refusal\n";
for ($i=0;$i<8;$i++) {
    $a=(bool)($i&1); $b=(bool)($i&2); $c=(bool)($i&4);
    if ((int)$a+(int)$b+(int)$c>1) {
        refuses(fn()=>RecoveryFinalReview::assertSingleMutation($a,$b,$c),'Choose only one reconciliation mutation per invocation');
    } else {
        RecoveryFinalReview::assertSingleMutation($a,$b,$c);
    }
}
echo "PASS all mutation option combinations\n";
