<?php
use Illuminate\Database\Capsule\Manager;
use Illuminate\Events\Dispatcher;
use Illuminate\Container\Container;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\RecoveryQueueCleanup;

if ($argc !== 2 || !is_file($argv[1])) throw new RuntimeException('Supply trusted Laravel vendor/autoload.php');
require $argv[1];
foreach (['Models/Remediation','Reporting/AbandonedDatabaseJob','Reporting/RecoveryQueueCleanup'] as $file) {
    require __DIR__.'/../src/'.$file.'.php';
}
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
function refuses(callable $fn): void {
    try { $fn(); } catch (RuntimeException $e) { return; }
    throw new LogicException('Expected refusal');
}
$c = new Manager();
$c->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>'']);
$c->setEventDispatcher(new Dispatcher(new Container()));
$c->bootEloquent();
$db = $c->getConnection();
$db->statement('CREATE TABLE jobs (id INTEGER PRIMARY KEY, queue TEXT, attempts INTEGER, reserved_at INTEGER, payload TEXT)');
$db->statement('CREATE TABLE security_auditor_remediations (id TEXT PRIMARY KEY, backup_id TEXT, scanner TEXT, status TEXT, verification TEXT, message TEXT, created_at TEXT, updated_at TEXT)');
$id = '46f253fc-3731-4fc8-ae16-be41a67dd2fa';
$class = 'Simplydigital\SecurityAuditor\Jobs\RollbackComposer';
$command = 'O:'.strlen($class).':"'.$class.'":1:{s:2:"id";s:36:"'.$id.'";}';
$payload = json_encode(['displayName'=>$class,'job'=>'Illuminate\Queue\CallQueuedHandler@call','data'=>['commandName'=>$class,'command'=>$command]]);
$job = ['id'=>8,'queue'=>'security-remediation','attempts'=>1,'reserved_at'=>123,'payload'=>$payload];
$history = json_encode(['reconciliation'=>['queue_cleanup_pending'=>true]]);
$db->table('jobs')->insert($job);
$db->table('security_auditor_remediations')->insert(['id'=>$id,'backup_id'=>$id,'scanner'=>'composer-rollback','status'=>'recovered','verification'=>$history]);
$matches = [['id'=>8,'attempts'=>1,'reserved_at'=>123,'payload_sha256'=>hash('sha256',$payload)]];
$run = fn()=>RecoveryQueueCleanup::run($db,'jobs',$matches,$id);
$unchanged = function () use ($db,$history,$id): void {
    check($db->table('jobs')->where('id',8)->exists(),'Job not restored');
    check($db->table('security_auditor_remediations')->where('id',$id)->value('verification') === $history,'History changed');
};
$db->unprepared("CREATE TRIGGER reject_history BEFORE UPDATE ON security_auditor_remediations BEGIN SELECT RAISE(ABORT, 'injected failure'); END");
try { $run(); throw new LogicException('Expected database failure'); }
catch (\Illuminate\Database\QueryException $e) { check(str_contains($e->getMessage(),'injected failure'),'Unexpected database error'); }
$unchanged();
$db->unprepared('DROP TRIGGER reject_history');
echo "PASS database failure rollback\n";
$dispatcher = Remediation::getEventDispatcher();
$dispatcher->listen('eloquent.saving: '.Remediation::class, function () use ($db) {
    check(!$db->table('jobs')->where('id',8)->exists(),'Failure must occur after deletion');
    return false;
});
refuses($run);
$unchanged();
$dispatcher->forget('eloquent.saving: '.Remediation::class);
echo "PASS history save refusal rollback\n";
$db->table('jobs')->insert(array_replace($job,['id'=>9]));
refuses($run);
$unchanged();
check($db->table('jobs')->count()===2,'Competing job changed');
$db->table('jobs')->where('id',9)->delete();
echo "PASS competing queue refusal\n";
$run();
check($db->table('jobs')->count()===0,'Job not removed');
$review = Remediation::query()->findOrFail($id)->verification['reconciliation'];
check($review['queue_cleanup_pending']===false && $review['removed_job']===$matches[0],'Missing cleanup evidence');
echo "PASS successful cleanup\n";
refuses($run);
check(Remediation::query()->findOrFail($id)->verification['reconciliation']===$review,'Repeat changed history');
echo "PASS repeated cleanup refusal\n";
