<?php
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/fixtures/orchestration-observation-runtime.php';

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationRepository;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationServiceObservation;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationServiceReadiness;
use Simplydigital\SecurityAuditor\Reporting\DeploymentLock;

$container = new Container();
Container::setInstance($container);
$capsule = new Manager($container);
$capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>'']);
$capsule->bootEloquent();
$container->instance('db',$capsule->getDatabaseManager());
$container->bind('db.schema',fn()=> $capsule->getConnection()->getSchemaBuilder());
Facade::setFacadeApplication($container);
foreach (['000001_create_security_auditor_orchestrations_table','000002_add_orchestration_active_slot','000003_add_orchestration_approval','000004_add_host_release_intent','000005_create_service_observations'] as $name) {
    (require __DIR__.'/../database/migrations/2026_12_07_'.$name.'.php')->up();
}
$table = 'security_auditor_service_observations';
$writer = new OrchestrationServiceObservation();
$reader = new OrchestrationServiceReadiness();
$lock = new DeploymentLock();
$count = 0;
$check = function(bool $ok,string $label) use (&$count) {
    if (!$ok) throw new RuntimeException($label);
    $count++;
};
$check(Schema::hasTable($table),'Migration');
$check($reader->inspect()==='unavailable','Missing observation');
foreach (['no_request'=>'recently_verified','completed'=>'recently_verified','review_required'=>'review_required','request_refused'=>'unavailable','claim_unavailable'=>'unavailable'] as $result=>$expected) {
    $check($writer->publish($lock,$result),'Publish '.$result);
    $check(DB::table($table)->count()===1,'Singleton');
    $check(DB::table($table)->where('id',1)->value('result')===$result,'Stored outcome');
    $check($reader->inspect()===$expected,'Readiness '.$result);
}
$check($writer->publish($lock,'completed'),'Restore healthy observation');
$before = (array)DB::table($table)->first();
foreach (['root','production','web','disabled','remediation_disabled','lock','invalid','wrong_uid'] as $scenario) {
    ObservationFixture::$scenario = $scenario;
    $check(!$writer->publish($lock,$scenario==='invalid'?'unknown':'no_request'),'Refuse '.$scenario);
    $check((array)DB::table($table)->first()===$before,'Preserve '.$scenario);
}
ObservationFixture::$scenario = '';
DB::unprepared("CREATE TRIGGER reject_observation BEFORE UPDATE ON security_auditor_service_observations BEGIN SELECT RAISE(ABORT, 'Injected'); END");
$check(!$writer->publish($lock,'no_request'),'Write failure');
$check((array)DB::table($table)->first()===$before,'Preserve after write failure');
DB::unprepared('DROP TRIGGER reject_observation');
DB::table($table)->update(['observed_at'=>time()-100]);
$check($reader->inspect()==='stale','Expired observation');
$check($writer->publish($lock,'completed'),'Refresh');
$repo = new OrchestrationRepository();
$id = (string)Str::uuid();
$repo->create($id,(string)Str::uuid(),'1');
$check($reader->inspect()==='recently_verified','Pending request');
$check($repo->claim($id)!==null,'Claim');
$check($reader->inspect()==='review_required','Active operation precedence');
ObservationFixture::$scenario = 'disabled';
$check($reader->inspect()==='review_required','Disabled with unresolved operation');
ObservationFixture::$scenario = '';
Schema::drop($table);
$check(!$writer->publish($lock,'completed'),'Missing table write');
$check($reader->inspect()==='review_required','Missing observation table with unresolved operation');
DB::table('security_auditor_orchestrations')->delete();
$check($reader->inspect()==='unavailable','Missing table read');
echo "PASS: ".$count." database-backed service observation assertions\n";
