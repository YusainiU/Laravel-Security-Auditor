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
$repo = new OrchestrationRepository();
$id = '11111111-1111-4111-8111-111111111111';
$remediation = '22222222-2222-4222-8222-222222222222';
$count = 0;
$check = function (bool $ok, string $message) use (&$count): void {
    if (!$ok) throw new RuntimeException($message);
    $count++;
};
$repo->create($id, $remediation, '1');
$token = $repo->claim($id);
$check(is_string($token), 'Initial claim failed');
$check($repo->claim($id) === null, 'Duplicate claim accepted');
$check(DB::table('security_auditor_orchestrations')->where('id',$id)->value('owner_digest') === hash('sha256',$token), 'Ownership digest mismatch');
$check(!$repo->recordMaintenance($id, str_repeat('a',64), 1, str_repeat('b',64)), 'Wrong owner accepted');
$check(!$repo->recordMaintenance($id, $token, 2, str_repeat('b',64)), 'Wrong revision accepted');
$check($repo->recordMaintenance($id, $token, 1, str_repeat('b',64)), 'Maintenance evidence not recorded');
$check(!$repo->recordMaintenance($id, $token, 2, str_repeat('c',64)), 'Duplicate maintenance evidence accepted');
$check(!$repo->transition($id,$token,2,'preparing','refused'), 'Unsafe refusal accepted');
$check(!$repo->transition($id,$token,1,'preparing','quiesced'), 'Stale transition accepted');
$check($repo->transition($id,$token,2,'preparing','quiesced'), 'Valid transition refused');
$check(!$repo->transition($id,$token,2,'preparing','quiesced'), 'Duplicate transition accepted');
$check($repo->transition($id,$token,3,'quiesced','review_required'), 'Review transition refused');
$blocked = false;
try { $migration->down(); } catch (RuntimeException) { $blocked = true; }
$check($blocked && Schema::hasTable('security_auditor_orchestrations'), 'Evidence deletion not blocked');
echo "PASS: ".$count." orchestration repository assertions\n";
