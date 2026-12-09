<?php

// Run from the package checkout after installing its Composer dependencies.
require __DIR__.'/../vendor/autoload.php';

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

// Minimal history fixture: no host application or dependency mutation.
Schema::create('security_auditor_remediations', function ($table) {
    $table->uuid('id')->primary();
    $table->string('user_id');
    $table->string('scanner');
    $table->string('status');
    $table->uuid('source_backup_id')->nullable();
    $table->text('message')->nullable();
    $table->timestamp('finished_at')->nullable();
    $table->timestamps();
});
$repo = new OrchestrationRepository();
$count = 0;
$check = function (bool $ok, string $message) use (&$count): void {
    if (!$ok) throw new RuntimeException($message);
    $count++;
};
use Simplydigital\SecurityAuditor\Reporting\OrchestrationQueueSettlement;
use Illuminate\Support\Str;
function config($key) { return $GLOBALS['settlementConfig'][$key] ?? null; }
$GLOBALS['settlementConfig'] = [
    'security-auditor.remediation.connection'=>'dedicated',
    'queue.connections'=>['dedicated'=>['driver'=>'database','table'=>'fixture_jobs','connection'=>null]],
    'queue.failed'=>['driver'=>'database-uuids','table'=>'fixture_failed','database'=>null],
];
Schema::create('fixture_jobs',function ($t) {
    $t->increments('id'); $t->string('queue'); $t->integer('available_at'); $t->integer('reserved_at')->nullable();
});
Schema::create('fixture_failed',function ($t) {
    $t->increments('id'); $t->string('queue'); $t->string('connection');
});
$id = (string) Str::uuid();
DB::table('security_auditor_remediations')->insert(['id'=>$id,'user_id'=>'1','scanner'=>'composer-orchestrated','status'=>'completed']);
$service = new OrchestrationQueueSettlement();
$settled = fn () => $service->settled($id,'1');
$check($settled(),'Empty queue rejected');
foreach ([[time(),null],[time()+3600,null],[time(),time()]] as [$available,$reserved]) {
    DB::table('fixture_jobs')->insert(['queue'=>'security-remediation','available_at'=>$available,'reserved_at'=>$reserved]);
    $check(!$settled(),'Unsettled job accepted');
    $check(DB::table('fixture_jobs')->count()===1,'Job modified');
    DB::table('fixture_jobs')->delete();
}
DB::table('fixture_jobs')->insert(['queue'=>'other','available_at'=>time()]);
$check($settled(),'Unrelated queue blocked');
DB::table('fixture_failed')->insert(['queue'=>'security-remediation','connection'=>'old-alias']);
$check(!$settled(),'Failed remediation accepted');
$check(DB::table('fixture_failed')->count()===1,'Failure modified');
DB::table('fixture_failed')->delete();
$check(!$service->settled($id,'2'),'Wrong user accepted');
foreach (['queued','running','interrupted','recovery_failed','recovered','unknown'] as $status) {
    $other = (string) Str::uuid();
    DB::table('security_auditor_remediations')->insert(['id'=>$other,'user_id'=>'1','scanner'=>'composer','status'=>$status]);
    $check(!$settled(),'Conflicting history accepted: '.$status);
    DB::table('security_auditor_remediations')->where('id',$other)->delete();
}
$other = (string) Str::uuid();
$op = (string) Str::uuid();
$repo->create($op,$other,'1');
DB::table('security_auditor_remediations')->insert(['id'=>$other,'user_id'=>'1','scanner'=>'composer-orchestrated','status'=>'stopped','message'=>'Baseline application verification failed; no dependency changes applied.']);
$check(!$settled(),'Unreconciled stopped history accepted');
DB::table('security_auditor_orchestrations')->where('id',$op)->update(['state'=>'refused','host_release_intent'=>true,'owns_maintenance'=>false]);
$check($settled(),'Reconciled stopped history blocked');
DB::table('security_auditor_remediations')->where('id',$id)->update(['status'=>'stopped']);
$check($service->settled($id,'1','stopped'),'Stopped target rejected');
$check(!$settled(),'Stopped target accepted as completed');
DB::table('security_auditor_remediations')->where('id',$id)->update(['status'=>'completed']);
$GLOBALS['settlementConfig']['queue.connections']['dedicated']['driver']='redis';
$check(!$settled(),'Unsupported driver accepted');
$GLOBALS['settlementConfig']['queue.connections']['dedicated']['driver']='database';
$GLOBALS['settlementConfig']['queue.failed']['driver']='null';
$check(!$settled(),'Nonpersistent failures accepted');
$GLOBALS['settlementConfig']['queue.failed']['driver']='database-uuids';
$GLOBALS['settlementConfig']['queue.connections']['dedicated']['connection']='missing-connection';
$check(!$settled(),'Unavailable connection accepted');
$GLOBALS['settlementConfig']['queue.connections']['dedicated']['connection']=null;
Schema::drop('fixture_failed');
$check(!$settled(),'Missing failed table accepted');
$legacy = (string) Str::uuid();
Schema::create('fixture_failed',function ($t) {
    $t->increments('id'); $t->string('queue'); $t->string('connection');
});
DB::table('security_auditor_remediations')->insert(['id'=>$legacy,'user_id'=>'1','scanner'=>'composer-rollback','status'=>'stopped','message'=>'Historical rollback stopped']);
$check(!$settled(),'Unacknowledged rollback accepted');
$check(!$service->settledForLifecycle(),'Unacknowledged rollback accepted for lifecycle work');
DB::table('security_auditor_history_acknowledgements')->insert(['remediation_id'=>$legacy,'original_message'=>'Historical rollback stopped','baseline_backup_id'=>'manual-fixture','baseline_fingerprint'=>str_repeat('a',64),'reason'=>'Independent review fixture','operator'=>'fixture','acknowledged_at'=>date('Y-m-d H:i:s')]);
$check($settled(),'Acknowledged rollback blocked');
$check($service->settledForLifecycle(),'Settled history blocked lifecycle work');
DB::table('fixture_jobs')->insert(['queue'=>'security-remediation','available_at'=>time()+60]);
$check(!$service->settledForLifecycle(),'Delayed remediation accepted for lifecycle work');
DB::table('fixture_jobs')->where('queue','security-remediation')->delete();

DB::table('security_auditor_remediations')->where('id',$legacy)->update(['message'=>'Changed evidence']);
$check(!$settled(),'Changed evidence accepted');
$check(!$service->settledForLifecycle(),'Changed acknowledgement accepted for lifecycle work');
echo "PASS: ".$count." queue settlement assertions\n";
