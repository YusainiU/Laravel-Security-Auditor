<?php

// Run from the package checkout after installing its Composer dependencies.
require __DIR__.'/../vendor/autoload.php';

// Standalone process only: substitute infrastructure classes before autoload.
// Never load this fixture inside a host application.
require __DIR__.'/fixtures/orchestration-release-runtime.php';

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
use Simplydigital\SecurityAuditor\Reporting\OrchestrationRelease;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationFailure;
use Simplydigital\SecurityAuditor\Reporting\DeploymentLock;
use Simplydigital\SecurityAuditor\Reporting\HostQuiescence;
foreach (['success','ownership','identity','lock','host','denied','recovery','queue','disabled','failed','deactivate_error','still_down','partial','host_after'] as $scenario) {
    ReleaseFixture::$scenario = $scenario;
    ReleaseFixture::$down = true;
    ReleaseFixture::$calls = 0;
    $id = (string) Str::uuid();
    $op = (string) Str::uuid();
    $digest = str_repeat('a',64);
    $repo->create($op,$id,'1');
    DB::table('security_auditor_remediations')->insert(['id'=>$id,'user_id'=>'1','scanner'=>'composer-orchestrated','status'=>'completed','verification'=>json_encode(['baseline'=>['status'=>'passed'],'after'=>['status'=>$scenario === 'failed' ? 'failed' : 'passed']])]);
    $token = $repo->claim($op);
    $repo->recordMaintenance($op,$token,1,$digest);
    $revision = 2;
    foreach (['preparing'=>'quiesced','quiesced'=>'executing','executing'=>'verifying','verifying'=>'release_pending'] as $from=>$to) {
        $repo->transition($op,$token,$revision,$from,$to);
        $revision++;
    }
    $error = false;
    try {
        (new OrchestrationRelease())->release(new DeploymentLock(),new HostQuiescence(),$repo,$op,$token,$revision,$id,'1',$scenario === 'ownership' ? str_repeat('b',64) : $digest);
    } catch (Throwable $e) {
        $error = true;
        OrchestrationFailure::retain($repo,$op,$token,$revision,'release_pending');
    }
    $row = DB::table('security_auditor_orchestrations')->where('id',$op)->first();
    $check($error === ($scenario !== 'success'),'Unexpected outcome: '.$scenario);
    $check($row->state === ($error ? 'review_required' : 'release_pending'),'Unexpected state: '.$scenario);
    $check((int)$row->active_slot === 1,'Ownership lost');
    $check(ReleaseFixture::$calls === (in_array($scenario,['success','deactivate_error','still_down','partial','host_after'],true)?1:0),'Unexpected deactivation: '.$scenario);
    $check(ReleaseFixture::$down === !in_array($scenario,['success','partial','host_after'],true),'Unexpected maintenance state: '.$scenario);
    DB::table('security_auditor_orchestrations')->delete();
    DB::table('security_auditor_remediations')->delete();
}
echo "PASS: ".$count." release control-flow assertions\n";
