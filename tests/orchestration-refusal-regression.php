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
$make = function (string $scanner = 'composer-orchestrated', string $status = 'queued') use ($repo): object {
    $id = (string) \Illuminate\Support\Str::uuid();
    $history = (string) \Illuminate\Support\Str::uuid();
    $repo->create($id, $history, '1');
    DB::table('security_auditor_remediations')->insert([
        'id'=>$history, 'user_id'=>'1', 'scanner'=>$scanner, 'status'=>$status,
    ]);
    return (object) ['id'=>$id, 'remediation_id'=>$history, 'user_id'=>'1'];
};
$state = fn ($r) => DB::table('security_auditor_orchestrations')->where('id',$r->id)->value('state');
$status = fn ($r) => DB::table('security_auditor_remediations')->where('id',$r->remediation_id)->value('status');
$r = $make();
$check($repo->refuseRequested($r), 'Valid refusal failed');
$check($state($r) === 'refused', 'Request not refused');
$check($status($r) === 'refused', 'History not refused');
$check(!$repo->refuseRequested($r), 'Duplicate refusal accepted');
$check($repo->nextRequest() === null, 'Refusal blocks selection');
foreach ([['composer','queued'], ['composer-orchestrated','running']] as [$scanner,$initial]) {
    $r = $make($scanner,$initial);
    $threw = false;
    try { $repo->refuseRequested($r); } catch (RuntimeException) { $threw = true; }
    $check($threw, 'Mismatched history accepted');
    $check($state($r) === 'requested', 'Request transaction not rolled back');
    $check($status($r) === $initial, 'Mismatched history changed');
}
$r = $make();
$wrong = clone $r;
$wrong->user_id = '2';
$check(!$repo->refuseRequested($wrong), 'Wrong user accepted');
$check($state($r) === 'requested' && $status($r) === 'queued', 'Wrong user changed records');
$check(is_string($repo->claim($r->id)), 'Claim failed');
$check(!$repo->refuseRequested($r), 'Claimed request refused');
$check($state($r) === 'preparing' && $status($r) === 'queued', 'Claimed records changed');
echo "PASS: ".$count." orchestration refusal assertions\n";
