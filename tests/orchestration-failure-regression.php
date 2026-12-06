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
use Simplydigital\SecurityAuditor\Reporting\OrchestrationFailure;
use Illuminate\Support\Str;
$table = fn () => DB::table('security_auditor_orchestrations');
$digest = str_repeat('a',64);
foreach (['preparing','quiesced','executing','verifying','release_pending'] as $phase) {
    $id = (string) Str::uuid();
    $repo->create($id,(string) Str::uuid(),'1');
    $token = $repo->claim($id);
    $revision = 1;
    $state = 'preparing';
    if ($phase !== 'preparing') {
        $check($repo->recordMaintenance($id,$token,$revision,$digest),'Cannot record fixture evidence');
        $revision++;
        foreach (['quiesced','executing','verifying','release_pending'] as $next) {
            $check($repo->transition($id,$token,$revision,$state,$next),'Cannot advance fixture');
            $revision++;
            $state = $next;
            if ($state === $phase) break;
        }
    }
    $check(OrchestrationFailure::retain($repo,$id,$token,$revision,$state) === 'review_required','Failure not classified');
    $row = $table()->where('id',$id)->first();
    $check($row->state === 'review_required' && (int) $row->active_slot === 1,'Failure released ownership');
    $check($row->owner_digest === hash('sha256',$token),'Owner evidence changed');
    $check($row->maintenance_digest === ($phase === 'preparing' ? null : $digest),'Maintenance evidence changed');
    $blocked = false;
    try { $repo->nextRequest(); } catch (RuntimeException) { $blocked = true; }
    $check($blocked,'Unresolved operation did not block selection');
    $table()->delete();
}
$id = (string) Str::uuid();
$repo->create($id,(string) Str::uuid(),'1');
$token = $repo->claim($id);
$check($repo->recordMaintenance($id,$token,1,$digest),'Cannot record fixture evidence');
$before = (array) $table()->where('id',$id)->first();
$check(OrchestrationFailure::retain($repo,$id,$token,1,'preparing') === 'review_required','Stale revision not classified');
$check((array) $table()->where('id',$id)->first() === $before,'Stale revision changed evidence');
$check(OrchestrationFailure::retain($repo,$id,str_repeat('b',64),2,'preparing') === 'review_required','Wrong owner not classified');
$check((array) $table()->where('id',$id)->first() === $before,'Wrong owner changed evidence');
echo "PASS: ".$count." coordinator failure retention assertions\n";
