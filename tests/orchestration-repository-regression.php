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
$repo = new OrchestrationRepository();
$id = '11111111-1111-4111-8111-111111111111';
$remediation = '22222222-2222-4222-8222-222222222222';
$count = 0;
$check = function (bool $ok, string $message) use (&$count): void {
    if (!$ok) throw new RuntimeException($message);
    $count++;
};
$approval = new \Simplydigital\SecurityAuditor\Reporting\ApprovedOrchestrationPayload(str_repeat('a',64),str_repeat('b',64),str_repeat('c',64),time()+240);
$repo->create($id, $remediation, '1', $approval);
$check($repo->nextRequest()->approved_payload === $approval->encode(), 'Approval persistence mismatch');
$check(\Simplydigital\SecurityAuditor\Reporting\ApprovedOrchestrationPayload::decode($approval->encode())->encode() === $approval->encode(), 'Approval round trip mismatch');
$expired = false;
try { $approval->assertFresh($approval->expiresAt); } catch (RuntimeException) { $expired = true; }
$check($expired, 'Expired approval accepted');
$second = '33333333-3333-4333-8333-333333333333';
$repo->create($second, '44444444-4444-4444-8444-444444444444', '1');
$check($repo->nextRequest()->id === $id, 'Pending order mismatch');
$token = $repo->claim($id);
$check(is_string($token), 'Initial claim failed');
$check($repo->claim($id) === null, 'Duplicate claim accepted');
$check($repo->claim($second) === null, 'Second active operation accepted');
$blocked = false;
try { $repo->nextRequest(); } catch (RuntimeException) { $blocked = true; }
$check($blocked, 'Active request selection not blocked');
$check(DB::table('security_auditor_orchestrations')->where('id',$id)->value('owner_digest') === hash('sha256',$token), 'Ownership digest mismatch');
$check(!$repo->recordMaintenance($id, str_repeat('a',64), 1, str_repeat('b',64)), 'Wrong owner accepted');
$check(!$repo->recordMaintenance($id, $token, 2, str_repeat('b',64)), 'Wrong revision accepted');
$check($repo->recordMaintenance($id, $token, 1, str_repeat('b',64)), 'Maintenance evidence not recorded');
$check(!$repo->recordMaintenance($id, $token, 2, str_repeat('c',64)), 'Duplicate maintenance evidence accepted');
$check(!$repo->transition($id,$token,2,'preparing','refused'), 'Unsafe refusal accepted');
$check(!$repo->transition($id,$token,1,'preparing','quiesced'), 'Stale transition accepted');
$check($repo->transition($id,$token,2,'preparing','quiesced'), 'Valid transition refused');
$check(!$repo->transition($id,$token,2,'preparing','quiesced'), 'Duplicate transition accepted');
$digest = str_repeat('b',64);
$check(!$repo->ownsExecution($id,$token,3,$remediation,'1',$digest), 'Quiesced state authorized execution');
$check($repo->transition($id,$token,3,'quiesced','executing'), 'Execution transition refused');
$check($repo->ownsExecution($id,$token,4,$remediation,'1',$digest), 'Valid execution ownership refused');
$check(!$repo->ownsExecution($id,$token,3,$remediation,'1',$digest), 'Stale execution revision accepted');
$check(!$repo->ownsExecution($id,str_repeat('a',64),4,$remediation,'1',$digest), 'Wrong execution token accepted');
$check(!$repo->ownsExecution($id,$token,4,$second,'1',$digest), 'Wrong remediation accepted');
$check(!$repo->ownsExecution($id,$token,4,$remediation,'2',$digest), 'Wrong user accepted');
$check(!$repo->ownsExecution($id,$token,4,$remediation,'1',str_repeat('c',64)), 'Wrong maintenance digest accepted');
$check($repo->transition($id,$token,4,'executing','review_required'), 'Review transition refused');
$check(!$repo->ownsExecution($id,$token,5,$remediation,'1',$digest), 'Review state authorized execution');
$check($repo->claim($second) === null, 'Review state released active slot');
$check((int) DB::table('security_auditor_orchestrations')->where('id',$id)->value('active_slot') === 1, 'Review evidence lost');
$blocked = false;
try { $slotMigration->down(); } catch (RuntimeException) { $blocked = true; }
$check($blocked, 'Active slot migration rollback accepted');
$blocked = false;
try { $migration->down(); } catch (RuntimeException) { $blocked = true; }
$check($blocked && Schema::hasTable('security_auditor_orchestrations'), 'Evidence deletion not blocked');
echo "PASS: ".$count." orchestration repository assertions\n";
