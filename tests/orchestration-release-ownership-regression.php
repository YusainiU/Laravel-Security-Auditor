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
use Illuminate\Support\Str;
$id = (string) Str::uuid();
$history = (string) Str::uuid();
$digest = str_repeat('a',64);
$repo->create($id,$history,'1');
$token = $repo->claim($id);
$check(is_string($token),'Claim failed');
$check($repo->recordMaintenance($id,$token,1,$digest),'Evidence failed');
$check($repo->transition($id,$token,2,'preparing','quiesced'),'Quiescence failed');
$check($repo->transition($id,$token,3,'quiesced','executing'),'Execution transition failed');
$check(!$repo->ownsRelease($id,$token,4,$history,'1',$digest),'Execution allowed release');
$check($repo->transition($id,$token,4,'executing','verifying'),'Verification transition failed');
$check(!$repo->ownsRelease($id,$token,5,$history,'1',$digest),'Verification allowed release');
$check($repo->transition($id,$token,5,'verifying','release_pending'),'Release transition failed');
$check($repo->ownsRelease($id,$token,6,$history,'1',$digest),'Valid release ownership rejected');
$check(!$repo->ownsRelease($id,$token,5,$history,'1',$digest),'Stale revision accepted');
$check(!$repo->ownsRelease($id,str_repeat('b',64),6,$history,'1',$digest),'Wrong owner accepted');
$check(!$repo->ownsRelease($id,$token,6,(string) Str::uuid(),'1',$digest),'Wrong history accepted');
$check(!$repo->ownsRelease($id,$token,6,$history,'2',$digest),'Wrong user accepted');
$check(!$repo->ownsRelease($id,$token,6,$history,'1',str_repeat('b',64)),'Wrong digest accepted');
$check($repo->transition($id,$token,6,'release_pending','review_required'),'Review transition failed');
$check(!$repo->ownsRelease($id,$token,7,$history,'1',$digest),'Review allowed release');
echo "PASS: ".$count." durable release ownership assertions\n";
