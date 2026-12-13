<?php

// Simulate /etc metadata only. Use real files for every other check.
namespace Simplydigital\SecurityAuditor\Reporting {
    function lstat(string $path): array|false {
        if (!in_array($path, ['/etc','/etc/security-auditor','/etc/security-auditor/retirement.pub'], true)) {
            return \lstat($path);
        }
        $file = str_ends_with($path, '.pub');
        return ['uid'=>$GLOBALS['untrusted'] ? 1000 : 0, 'mode'=>$file ? 0100644 : 0040755, 'nlink'=>1, 'size'=>64];
    }
    function file_get_contents(string $path, ...$args): string|false {
        return $path === '/etc/security-auditor/retirement.pub' ? $GLOBALS['public'] : \file_get_contents($path, ...$args);
    }
}

namespace Simplydigital\SecurityAuditor\Commands {
    function hrtime(bool $asNumber): int {
        return \hrtime($asNumber) + (array_shift($GLOBALS['clockOffsets']) ?? 0);
    }
}

namespace {
require __DIR__.'/../vendor/autoload.php';

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\{DB, Cache, Facade, Schema};
use Simplydigital\SecurityAuditor\Commands\OrchestrationRetireCommand;
use Simplydigital\SecurityAuditor\Reporting\{
    ApprovedOrchestrationPayload, BackupDeletion, DependencySnapshot, DeploymentLock, OrchestrationRepository,
    OrchestrationServiceReadiness, RetirementBackups, RetentionPlanner, RetentionPolicy
};
use Symfony\Component\Console\Tester\CommandTester;

$root = sys_get_temp_dir().'/auditor-retirement-'.bin2hex(random_bytes(12));
if (!mkdir($root, 0700)) throw new RuntimeException();
register_shutdown_function(static function () use ($root): void {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
});
function base_path(string $path = ''): string { return $GLOBALS['root'].($path === '' ? '' : '/'.$path); }
function storage_path(string $path): string { return base_path('storage/'.$path); }
function config(string $key, mixed $default = null): mixed {
    return match ($key) {
        'cache.default'=>'fixture',
        'cache.stores.fixture.driver'=>$GLOBALS['cacheDriver'],
        'security-auditor.orchestration.service_uid'=>$GLOBALS['uid'],
        'security-auditor.remediation.connection'=>'database',
        'queue.connections'=>['database'=>['driver'=>'database','table'=>'jobs']],
        'queue.failed'=>['driver'=>'database-uuids','table'=>'failed_jobs'],
        default=>$default,
    };
}
function app(): object { return $GLOBALS['container']; }
$uid = posix_geteuid();
$production = false;
$clockOffsets = [];
$untrusted = false;
$cacheDriver = 'file';
$container = new class extends Container {
    public function runningUnitTests(): bool { return true; }
    public function runningInConsole(): bool { return true; }
    public function environment(string $name): bool { return $GLOBALS['production']; }
    public function isDownForMaintenance(): bool { return is_file(storage_path('framework/down')); }
};
Container::setInstance($container);
$capsule = new Manager($container);
touch(base_path('fixture.sqlite'));
$capsule->addConnection(['driver'=>'sqlite','database'=>base_path('fixture.sqlite')]);
$capsule->bootEloquent();
$container->instance('db', $capsule->getDatabaseManager());
$container->instance('cache', new Illuminate\Cache\Repository(new Illuminate\Cache\FileStore(
    new Illuminate\Filesystem\Filesystem(), base_path('cache')
)));
$container->bind('db.schema', fn () => $capsule->getConnection()->getSchemaBuilder());
Facade::setFacadeApplication($container);
foreach (glob(__DIR__.'/../database/migrations/*.php') as $path) (require $path)->up();
$migration = require __DIR__.'/../database/retirement/2026_12_12_000001_create_orchestration_retirements.php';
if (DB::connection()->getDriverName() === 'sqlite') {
    DB::statement("ATTACH DATABASE ':memory:' AS unrelated");
    DB::statement("CREATE TABLE unrelated.security_auditor_retirements (unrelated TEXT)");
}
if (RetirementBackups::protectedIds() !== []) throw new RuntimeException('optional ledger required');
$migration->up();
foreach (['jobs','failed_jobs'] as $name) Schema::create($name, fn ($t) => $t->string('queue'));

$id = '12345678-1234-1234-1234-123456789abc';
$rid = '22345678-1234-1234-1234-123456789abc';
$storage = storage_path('app/security-auditor');
mkdir($storage.'/backups', 0700, true);
mkdir($storage.'/live-recovery', 0700);
touch(DeploymentLock::path());
mkdir(storage_path('framework'), 0700);
$down = storage_path('framework/down');
file_put_contents($down, '{}');
mkdir(base_path('vendor'), 0700);
foreach ([$rid, 'current'] as $name) {
    $backup = $storage.'/backups/'.$name;
    if ($name === $rid) mkdir($backup, 0700);
    file_put_contents(base_path('vendor/example.php'), $name);
    foreach (['composer.json'=>'{}','composer.lock'=>'{"packages":[],"test":"'.$name.'"}'] as $file=>$raw) {
        file_put_contents(base_path($file), $raw);
        if ($name === $rid) file_put_contents($backup.'/'.$file, $raw);
        $checksums[$file] = hash('sha256', $raw);
    }
    if ($name === $rid) {
        file_put_contents($backup.'/checksums.json', json_encode($checksums));
        (new DependencySnapshot())->create(base_path('vendor'), $backup);
        $original = hash('sha256', implode('', $checksums));
    }
}
$create = new Simplydigital\SecurityAuditor\Commands\BackupCreateCommand();
$create->setLaravel(app());
$tester = new CommandTester($create);
if ($tester->execute([]) !== 0 || !preg_match('/manual-[0-9]{8}-[0-9]{6}-[a-f0-9]{16}/', $tester->getDisplay(), $created)) {
    throw new RuntimeException('baseline creation failed');
}
$baseline = $created[0];
$backup = $storage.'/backups/'.$baseline;
$ops = DB::table('security_auditor_orchestrations');
$history = DB::table('security_auditor_remediations');
$ledger = DB::table('security_auditor_retirements');
$tests = ['runner'=>'phpunit','status'=>'passed','exit_code'=>0];
$row = ['id'=>$id,'remediation_id'=>$rid,'user_id'=>'1','state'=>'review_required','revision'=>8,
    'active_slot'=>1,'owner_digest'=>str_repeat('a',64),'maintenance_digest'=>str_repeat('b',64),
    'host_release_intent'=>1,'owns_maintenance'=>1,
    'approved_payload'=>(new ApprovedOrchestrationPayload($original, $original, $original, time()-300))->encode()];
$ops->insert($row);
$record = ['id'=>$rid,'user_id'=>'1','scanner'=>'composer-orchestrated','status'=>'completed',
    'finished_at'=>'2026-12-08 19:24:45','backup_id'=>$rid,'verification'=>json_encode(['after'=>$tests,'baseline'=>$tests])];
$history->insert($record);
$pair = sodium_crypto_sign_keypair();
$public = bin2hex(sodium_crypto_sign_publickey($pair));
$count = 0;
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    ++$GLOBALS['count'];
}
function run(array $input, int $expected): string {
    $command = new OrchestrationRetireCommand();
    $command->setLaravel(app());
    $tester = new CommandTester($command);
    $code = $tester->execute($input, ['interactive'=>false]);
    check($code === $expected, 'Unexpected command result '.$tester->getDisplay().' at '.debug_backtrace()[0]['line']);
    return $tester->getDisplay();
}
$args = ['operation'=>$id,'revision'=>'8','baseline'=>$baseline,'--confirm-quiesced'=>true];
$preview = $args + ['--inspect'=>true];
$cacheDriver = 'array';
run($preview, 1);
$cacheDriver = 'file';
check(RetirementBackups::protectedIds() === [$rid], 'review backup unprotected');
$production = true;
run($preview, 1);
$production = false;
$uid++;
run($preview, 1);
$uid--;
run($args, 1);
run(['revision'=>'7']+$preview, 1);
run(['revision'=>'08']+$preview, 1);
run(['--confirm-quiesced'=>false]+$preview, 1);
run(['--confirm-retirement'=>true]+$preview, 1);
run(['baseline'=>$rid]+$preview, 1);
$lock = new DeploymentLock();
check($lock->acquire(DeploymentLock::path()), 'fixture lock');
run($preview, 1);
$lock->release();
$submission = Cache::lock('security-auditor:submission',60);
check($submission->get(),'submission lock');
run($preview, 1);
check($submission->isOwnedByCurrentProcess(),'lost competing submission');
$submission->release();
touch($storage.'/live-recovery/pending.json');
run($preview, 1);
unlink($storage.'/live-recovery/pending.json');
unlink($down);
run($preview, 1);
file_put_contents($down, '{}');
foreach (['jobs','failed_jobs'] as $name) {
    DB::table($name)->insert(['queue'=>'security-remediation']);
    run($preview, 1);
    DB::table($name)->delete();
}
foreach (['revision'=>7,'active_slot'=>null,'owns_maintenance'=>0,'host_release_intent'=>0,
    'state'=>'release_pending','approved_payload'=>null,'owner_digest'=>null,'maintenance_digest'=>null] as $field=>$bad) {
    $ops->update([$field=>$bad]);
    run($preview, 1);
    $ops->update([$field=>$row[$field]]);
}
if (DB::connection()->getDriverName() === 'sqlite') {
    $ops->update(['owns_maintenance'=>'1x']);
    run($preview, 1);
    $ops->update(['owns_maintenance'=>1]);
}
$ops->update(['maintenance_digest'=>Simplydigital\SecurityAuditor\Reporting\MaintenanceIdentity::capture($down)]);
run($preview, 1);
$ops->update(['maintenance_digest'=>$row['maintenance_digest']]);
$ops->update(['approved_payload'=>(new ApprovedOrchestrationPayload(str_repeat('0',64),$original,$original,time()-10))->encode()]);
run($preview, 1);
$ops->update(['approved_payload'=>$row['approved_payload']]);
foreach (['status'=>'failed','user_id'=>'2','backup_id'=>null,'verification'=>json_encode([
    'after'=>$tests,'baseline'=>$tests,'release_fingerprint'=>null])] as $field=>$bad) {
    $history->update([$field=>$bad]);
    run($preview, 1);
    $history->update([$field=>$record[$field]]);
}
$other = '32345678-1234-1234-1234-123456789abc';
$ops->insert(['id'=>$other,'remediation_id'=>$other,'state'=>'requested','user_id'=>'2']);
run($preview, 1);
(clone $ops)->where('id',$other)->delete();
foreach ([$storage.'/backups/'.$rid.'/vendor/example.php', $backup.'/composer.lock',
          base_path('vendor/example.php'), base_path('composer.json')] as $path) {
    $saved = file_get_contents($path);
    file_put_contents($path, 'changed');
    run($preview, 1);
    file_put_contents($path, $saved);
}
$untrusted = true;
run($preview, 1);
$untrusted = false;
$output = run($preview, 0);
check(preg_match('/SHA-256 ([a-f0-9]{64})/', $output, $matches) === 1,'missing digest');
$approval = ['purpose'=>'retire-legacy-without-release-v1','operation'=>$id,'proposal'=>$matches[1],
    'issued'=>time(),'archive'=>['journal'=>str_repeat('c',64),'state'=>str_repeat('d',64),
    'blocked'=>str_repeat('e',64),'restoring'=>str_repeat('e',64)],'units'=>['web.service','worker.service']];
$sign = function (array $data) use ($pair,$args): array {
    $json = json_encode($data);
    return $args + ['--confirm-retirement'=>true,'--approval'=>$json,
        '--signature'=>bin2hex(sodium_crypto_sign_detached($json,sodium_crypto_sign_secretkey($pair)))];
};
$apply = $sign($approval);
$clockOffsets = [0, 60_000_000_000];
run($apply, 1);
check(!$ledger->exists() && !$clockOffsets, 'expired lease committed');
$rotated = sodium_crypto_sign_keypair();
$public = bin2hex(sodium_crypto_sign_publickey($rotated));
run(['--signature'=>bin2hex(sodium_crypto_sign_detached($apply['--approval'], sodium_crypto_sign_secretkey($rotated)))]+$apply, 1);
$public = bin2hex(sodium_crypto_sign_publickey($pair));
$untrusted = true;
run($apply, 1);
$untrusted = false;
run(['--confirm-retirement'=>false]+$apply, 1);
run(['--signature'=>str_repeat('0',128)]+$apply, 1);
$public = bin2hex(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
run($apply, 1);
$public = bin2hex(sodium_crypto_sign_publickey($pair));
run($sign(['issued'=>time()+300]+$approval), 1);
run($sign(['units'=>['web.service','web.service']]+$approval), 1);
foreach (['purpose'=>'release','operation'=>$other,'proposal'=>str_repeat('f',64),'issued'=>time()-901,
    'units'=>[], 'archive'=>['blocked'=>str_repeat('f',64)]+$approval['archive']] as $field=>$bad) {
    run($sign([$field=>$bad]+$approval), 1);
}
$history->update(['message'=>'changed']);
run($apply, 1);
$history->update(['message'=>null]);
DB::statement("CREATE TRIGGER reject_update BEFORE UPDATE ON security_auditor_orchestrations BEGIN SELECT RAISE(ABORT,'fixture'); END");
run($apply, 1);
DB::statement('DROP TRIGGER reject_update');
check(!$ledger->exists() && $ops->value('revision') === 8,'failed transaction persisted');
$before = (array) $history->first();
run($apply, 0);
run($apply, 1);
$after = $ops->first();
check($after->state === 'retired' && $after->revision === 9 && $after->active_slot === 1 && $after->owns_maintenance === 1
    && $after->host_release_intent === 1 && $after->maintenance_digest === $row['maintenance_digest']
    && $after->owner_digest === $row['owner_digest'] && (array) $history->first() === $before && is_file($down),'ownership lost');
check($ledger->count() === 1 && hash('sha256',$ledger->value('evidence')) === $matches[1], 'ledger mismatch');
$stored = json_decode($ledger->value('evidence'), true, 512, JSON_THROW_ON_ERROR);
check($stored['review_key'] === $public && $stored['storage'][0] === DB::connection()->getDriverName()
    && ($stored['storage'][0] === 'sqlite' ? $stored['storage'][2][0] === base_path('fixture.sqlite') : isset($stored['storage'][2]['server_id'])), 'proposal binding');
DB::table('security_auditor_service_observations')->insert(['id'=>1,'observed_at'=>time(),'result'=>'no_request']);
check((new OrchestrationRepository())->hasUnresolvedOperation() && (new OrchestrationServiceReadiness())->inspect() === 'review_required','admission reopened');
check(RetirementBackups::protectedIds() === [$rid,$baseline], 'missing backup protection');
$ops->update(['state'=>'review_required', 'revision'=>8]);
run($preview, 1);
check((new BackupDeletion())->delete($baseline, 'fixture', true) === 'Backup deletion refused or incomplete. Inspect inventory and logs.',
    'orphan ledger ignored');
$ops->update(['state'=>'retired', 'revision'=>9]);
foreach ([$rid,$baseline] as $protected) {
    check((new BackupDeletion())->delete($protected, 'fixture', true) === 'Protected retirement evidence.', 'backup deletion');
}
$plan = (new RetentionPlanner())->plan([['id'=>$baseline,'modified'=>1,'bytes'=>1,'verified'=>true,'retirement'=>true],
    ['id'=>'other','modified'=>time(),'bytes'=>1,'verified'=>true]],new RetentionPolicy(true,1,2,1048576,1),time());
check($plan['protected'] === [$baseline], 'retention protection');
foreach ([fn ()=>$ledger->update(['signature'=>'x']),fn ()=>$ledger->delete(),fn ()=>$migration->down()] as $mutate) {
    try { $mutate(); } catch (Throwable) { ++$count; continue; }
    throw new RuntimeException('ledger change accepted');
}
if (DB::connection()->getDriverName() === 'sqlite') {
    try {
        DB::statement('INSERT OR REPLACE INTO security_auditor_retirements SELECT * FROM security_auditor_retirements');
        throw new RuntimeException('Unexpected replacement');
    } catch (Illuminate\Database\QueryException) { ++$count; }
    try {
        DB::statement("INSERT OR REPLACE INTO security_auditor_retirements
            (rowid, operation_id, remediation_id, baseline_id, evidence, approval, signature, review_key, recorded_at)
            SELECT rowid, 'other', 'different', 'replacement', evidence, approval, signature, review_key, recorded_at
            FROM security_auditor_retirements");
        throw new RuntimeException('Unexpected rowid replacement');
    } catch (Illuminate\Database\QueryException $e) {
        check(str_contains($e->getMessage(), 'append only'), 'rowid replacement guard missing');
    }
    DB::statement('DROP TRIGGER auditor_retirement_no_replace');
    $method = new ReflectionMethod(OrchestrationRetireCommand::class, 'requireStorage');
    $refused = false;
    try { $method->invoke(new OrchestrationRetireCommand()); } catch (RuntimeException) { $refused = true; }
    check($refused,'incomplete schema accepted');
}
echo "PASS $count retirement assertions\n";
}
