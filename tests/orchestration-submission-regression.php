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
    $table->timestamps();
});
$repo = new OrchestrationRepository();
$count = 0;
$check = function (bool $ok, string $message) use (&$count): void {
    if (!$ok) throw new RuntimeException($message);
    $count++;
};
use Simplydigital\SecurityAuditor\Models\Remediation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
if (!function_exists('now')) {
    function now() { return \Illuminate\Support\Carbon::now(); }
}
$uuid = fn () => (string) Str::uuid();
$history = fn () => DB::table('security_auditor_remediations');
$operations = fn () => DB::table('security_auditor_orchestrations');
$reject = function (callable $action) use ($check): void {
    $caught = false;
    try { $action(); } catch (RuntimeException) { $caught = true; }
    $check($caught, 'Expected submission refusal');
};
$id = $uuid();
$op = $uuid();
Remediation::enqueue($id, '1', 'composer-orchestrated', null, function () use ($repo,$id,$op,$check,$reject,$uuid): void {
    $check(DB::connection()->transactionLevel() === 1, 'Callback outside transaction');
    $reject(fn () => Remediation::enqueue($uuid(),'1'));
    $repo->create($op,$id,'1');
});
$check($history()->where('id',$id)->exists() && $operations()->where('id',$op)->exists(), 'Atomic insertion failed');
$reject(fn () => Remediation::enqueue($uuid(),'1'));
$check(!Remediation::claim($id,'1'), 'Manual claim accepted orchestration');
$check(!Remediation::claim($id,'1',false,true), 'Rollback claimed orchestration');
$check(!Remediation::claim($id,'2',true), 'Wrong user claimed orchestration');
$check(Remediation::claim($id,'1',true), 'Orchestrated claim failed');
$check(!Remediation::claim($id,'1',true), 'Duplicate claim accepted');
// Completed Composer history does not settle host admission.
$history()->where('id', $id)->update(['status'=>'completed']);
foreach (['release_pending', 'review_required', 'retired'] as $state) {
    $operations()->where('id', $op)->update(['state'=>$state, 'active_slot'=>1]);
    foreach (['composer', 'composer-rollback', 'composer-orchestrated'] as $scanner) {
        $source = $scanner === 'composer-rollback' ? $uuid() : null;
        $reject(fn () => Remediation::enqueue($uuid(), '1', $scanner, $source));
        $check($history()->count() === 1 && $operations()->count() === 1, 'Held submission changed history');
    }
}
$operations()->where('id', $op)->update(['state'=>'retired','active_slot'=>null]);
$reject(fn () => Remediation::enqueue($uuid(), '1'));
$operations()->where('id', $op)->update(['state'=>'completed','active_slot'=>1]);
$reject(fn () => Remediation::enqueue($uuid(), '1'));
$operations()->where('id', $op)->update(['active_slot'=>null]);
Remediation::enqueue($uuid(), '1');
$check($history()->count() === 2, 'Settled operation blocked submission');
$history()->delete();
$operations()->delete();
$id = $uuid();
$op = $uuid();
$reject(fn () => Remediation::enqueue($id,'1','composer-orchestrated',null,function () use ($repo,$id,$op): void {
    $repo->create($op,$id,'1');
    throw new RuntimeException('Injected failure');
}));
$check($history()->count() === 0 && $operations()->count() === 0, 'Atomic rollback failed');
$lock = Cache::lock('security-auditor:submission',60);
$check($lock->get(), 'Test lock acquisition failed');
try { $reject(fn () => Remediation::enqueue($uuid(),'1')); }
finally { $lock->release(); }
$check($history()->count() === 0, 'Contended submission inserted history');
foreach (['composer', 'composer-rollback', 'legacy'] as $scanner) {
    $rollback = $scanner !== 'composer';
    $id = $uuid();
    Remediation::enqueue($id,'1',$scanner === 'legacy' ? 'composer' : $scanner,$rollback ? $uuid() : null);
    $check(!Remediation::claim($id,'1',true), 'Orchestration claimed manual history');
    $check(!Remediation::claim($id,'1',false,!$rollback), 'Wrong manual worker claimed history');
    $check(Remediation::claim($id,'1',false,$rollback), 'Correct manual claim failed');
    $history()->delete();
}
echo "PASS: ".$count." submission and claim assertions\n";
