<?php

// Run from the package checkout after installing its Composer dependencies.
require __DIR__.'/../vendor/autoload.php';

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationRepository;

use Symfony\Component\Process\Process;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Illuminate\Support\Str;
$child = ($argv[1] ?? '') === '--child';
$root = $child ? ($argv[2] ?? '') : sys_get_temp_dir().'/auditor-concurrency-'.bin2hex(random_bytes(16));
if (!$child) {
    if (!mkdir($root,0700)) throw new RuntimeException('Cannot create test directory');
    touch($root.'/test.sqlite');
}
if (!is_dir($root) || !is_file($root.'/test.sqlite')) throw new RuntimeException('Missing fixture');
$container = new Container();
Container::setInstance($container);
$capsule = new Manager($container);
$capsule->addConnection(['driver'=>'sqlite','database'=>$root.'/test.sqlite','prefix'=>'']);
$capsule->bootEloquent();
$container->instance('cache', new \Illuminate\Cache\Repository(new \Illuminate\Cache\FileStore(new \Illuminate\Filesystem\Filesystem(), $root.'/cache')));
$container->instance('db', $capsule->getDatabaseManager());
$container->bind('db.schema', fn () => $capsule->getConnection()->getSchemaBuilder());
Facade::setFacadeApplication($container);
if ($child) {
    try {
        Remediation::enqueue((string) Str::uuid(),'2');
        echo "accepted\n";
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'Another submission is in progress') throw $e;
        echo "contended\n";
    }
    exit;
}
try {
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
$count = 0;
$check = function (bool $ok, string $message) use (&$count): void {
    if (!$ok) throw new RuntimeException($message);
    $count++;
};
$id = (string) Str::uuid();
$op = (string) Str::uuid();
Remediation::enqueue($id,'1','composer-orchestrated',null,function () use ($root,$id,$op,$check): void {
    (new OrchestrationRepository())->create($op,$id,'1');
    $process = new Process([PHP_BINARY,__FILE__,'--child',$root]);
    $process->setTimeout(15);
    $process->mustRun();
    $check(trim($process->getOutput()) === 'contended', 'Independent submission did not encounter held lock');
});
$check(DB::table('security_auditor_remediations')->count() === 1, 'Unexpected history count');
$check(DB::table('security_auditor_orchestrations')->count() === 1, 'Unexpected orchestration count');
$check(DB::table('security_auditor_remediations')->where('id',$id)->value('status') === 'queued', 'Winning history changed');
$check(DB::table('security_auditor_orchestrations')->where('id',$op)->value('remediation_id') === $id, 'Winning linkage changed');
$lock = \Illuminate\Support\Facades\Cache::lock('security-auditor:submission',60);
$check($lock->get(), 'Submission lock not released');
$lock->release();
echo "PASS: ".$count." cross-process submission assertions\n";
} finally {
    $capsule->getConnection()->disconnect();
    (new \Illuminate\Filesystem\Filesystem())->deleteDirectory($root);
}
