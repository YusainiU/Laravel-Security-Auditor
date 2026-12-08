<?php

// Run from the package checkout after installing its Composer dependencies.
require __DIR__.'/../vendor/autoload.php';

// Standalone process only: substitute infrastructure classes before autoload.
// Never load this fixture inside a host application.
require __DIR__.'/fixtures/orchestration-coordinator-runtime.php';

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationRepository;

$container = new Container();
Container::setInstance($container);
$capsule = new Manager($container);
$capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>'']);
$capsule->bootEloquent();
$container->instance('cache', new \Illuminate\Cache\Repository(new \Illuminate\Cache\ArrayStore()));
$container->instance('db', $capsule->getDatabaseManager());
$container->bind('db.schema', fn () => $capsule->getConnection()->getSchemaBuilder());
Facade::setFacadeApplication($container);
$migration = require __DIR__.'/../database/migrations/2026_12_07_000001_create_security_auditor_orchestrations_table.php';
$migration->up();
$slotMigration = require __DIR__.'/../database/migrations/2026_12_07_000002_add_orchestration_active_slot.php';
$slotMigration->up();
$approvalMigration = require __DIR__.'/../database/migrations/2026_12_07_000003_add_orchestration_approval.php';
$approvalMigration->up();
(require __DIR__.'/../database/migrations/2026_12_07_000004_add_host_release_intent.php')->up();
(require __DIR__.'/../database/migrations/2026_12_08_000001_create_history_acknowledgements.php')->up();

(require __DIR__.'/../database/migrations/2026_12_07_000005_create_service_observations.php')->up();

// Minimal history fixture: no host application or dependency mutation.
Schema::create('security_auditor_remediations', function ($table) {
    $table->uuid('id')->primary();
    $table->string('user_id');
    $table->string('scanner');
    $table->string('status');
    $table->uuid('source_backup_id')->nullable();
    $table->text('message')->nullable();
    $table->timestamp('finished_at')->nullable();
    $table->timestamp('started_at')->nullable();
    $table->text('verification')->nullable();
    $table->timestamps();
});
use Simplydigital\SecurityAuditor\Reporting\OrchestrationCoordinator;
use Simplydigital\SecurityAuditor\Reporting\ApprovedOrchestrationPayload;
use Illuminate\Support\Str;
$repo = new OrchestrationRepository();
$count = 0;
$check = function (bool $ok, string $message) use (&$count): void {
    if (!$ok) throw new RuntimeException($message);
    $count++;
};
$shutdown = new \Simplydigital\SecurityAuditor\Reporting\OrchestrationShutdown();
$shutdown->request();
$check((new OrchestrationCoordinator())->runOne($shutdown)==='shutdown_requested','Shutdown before startup');
$check(DB::table('security_auditor_orchestrations')->count()===0,'Shutdown leaves operations untouched');
foreach (['missing','changed','denied','host','revoked','recovery','maintenance','execution','verification','success','unsupported','deactivate','host_release','contradictory','intent_failure','completion_failure'] as $scenario) {
    CoordinatorFixture::$scenario = $scenario;
    CoordinatorFixture::$events = [];
    CoordinatorFixture::$down = false;
    CoordinatorFixture::$authCalls = 0;
    CoordinatorFixture::$recoveryCalls = 0;
    $id = (string) Str::uuid();
    $op = (string) Str::uuid();
    $digest = str_repeat('a',64);
    $repo->create($op,$id,'1',$scenario === 'missing' ? null : new ApprovedOrchestrationPayload($digest,$digest,$digest,time()+240));
    DB::table('security_auditor_remediations')->insert(['id'=>$id,'user_id'=>'1','scanner'=>'composer-orchestrated','status'=>'queued']);
    if ($scenario === 'intent_failure') DB::unprepared("CREATE TRIGGER reject_intent BEFORE UPDATE ON security_auditor_orchestrations WHEN NEW.host_release_intent = 1 BEGIN SELECT RAISE(ABORT, 'Injected'); END");
    if ($scenario === 'completion_failure') DB::unprepared("CREATE TRIGGER reject_completion BEFORE UPDATE ON security_auditor_orchestrations WHEN NEW.state = 'completed' BEGIN SELECT RAISE(ABORT, 'Injected'); END");
    DB::table('security_auditor_service_observations')->delete();
    $result = (new OrchestrationCoordinator())->runOne();
    $observation = DB::table('security_auditor_service_observations')->where('id',1)->first();
    $check($scenario === 'unsupported' ? $observation === null : ($observation !== null && $observation->result === $result),'Observation '.$scenario);
    $row = DB::table('security_auditor_orchestrations')->where('id',$op)->first();
    $refused = in_array($scenario,['missing','changed','denied'],true);
    $success = $scenario === 'success';
    $unsupported = $scenario === 'unsupported';
    $attempt = in_array($scenario,['success','host_release','contradictory','completion_failure'],true);
    $check($result === ($unsupported?'quiescence_unsupported':($refused?'request_refused':($success?'completed':'review_required'))),'Result '.$scenario);
    $check($row->state === ($unsupported?'requested':($refused?'refused':($success?'completed':'review_required'))),'State '.$scenario);
    $check(($refused || $success || $unsupported) ? $row->active_slot === null : (int)$row->active_slot === 1,'Slot '.$scenario);
    $check(in_array('host_release',CoordinatorFixture::$events,true) === $attempt,'Release '.$scenario);
    $check(in_array('lock_release',CoordinatorFixture::$events,true),'Lock cleanup');
    $check(in_array('host',CoordinatorFixture::$events,true) === (!$refused && !$unsupported),'Host access '.$scenario);
    $check(in_array('execute',CoordinatorFixture::$events,true) === in_array($scenario,['execution','verification','success','deactivate','host_release','contradictory','intent_failure','completion_failure'],true),'Execution '.$scenario);
    $check((bool)$row->host_release_intent === $attempt,'Intent '.$scenario);
    if ($success) {
        $check((int)$row->revision === 8,'Completion revision');
        $check($repo->nextRequest() === null,'Completed operation blocks requests');
        $check((new OrchestrationCoordinator())->runOne() === 'no_request','Duplicate execution');
    } elseif (!$refused && !$unsupported) {
        $blocked = false;
        try { $repo->nextRequest(); } catch (RuntimeException) { $blocked = true; }
        $check($blocked,'Unresolved operation did not block');
    }
    DB::unprepared('DROP TRIGGER IF EXISTS reject_intent');
    DB::unprepared('DROP TRIGGER IF EXISTS reject_completion');
    DB::table('security_auditor_orchestrations')->delete();
    DB::table('security_auditor_remediations')->delete();
}
foreach (['approval','host','maintenance','execute'] as $point) {
    CoordinatorFixture::$scenario = 'shutdown_'.$point;
    CoordinatorFixture::$events = [];
    CoordinatorFixture::$down = false;
    CoordinatorFixture::$authCalls = 0;
    CoordinatorFixture::$recoveryCalls = 0;
    CoordinatorFixture::$shutdown = new \Simplydigital\SecurityAuditor\Reporting\OrchestrationShutdown();
    $id = (string)Str::uuid();
    $op = (string)Str::uuid();
    $digest = str_repeat('a',64);
    $repo->create($op,$id,'1',new ApprovedOrchestrationPayload($digest,$digest,$digest,time()+240));
    DB::table('security_auditor_remediations')->insert(['id'=>$id,'user_id'=>'1','scanner'=>'composer-orchestrated','status'=>'queued']);
    $result = (new OrchestrationCoordinator())->runOne(CoordinatorFixture::$shutdown);
    $row = DB::table('security_auditor_orchestrations')->where('id',$op)->first();
    $unclaimed = $point === 'approval';
    $check($result === ($unclaimed?'shutdown_requested':'review_required'),'Shutdown outcome '.$point);
    $check($row->state === ($unclaimed?'requested':'review_required'),'Shutdown state '.$point);
    $check($unclaimed ? $row->active_slot === null : (int)$row->active_slot === 1,'Shutdown slot '.$point);
    $check(!in_array('host_release',CoordinatorFixture::$events,true),'No host release '.$point);
    $check(!in_array('deactivate',CoordinatorFixture::$events,true),'No maintenance release '.$point);
    $check(in_array('execute',CoordinatorFixture::$events,true) === ($point==='execute'),'Execution boundary '.$point);
    $check(in_array('lock_release',CoordinatorFixture::$events,true),'Lock cleanup '.$point);
    $check(!(bool)$row->host_release_intent,'No release intent '.$point);
    DB::table('security_auditor_orchestrations')->delete();
    DB::table('security_auditor_remediations')->delete();
}
echo "PASS: ".$count." integrated coordinator control-flow assertions\n";
