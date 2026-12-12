<?php

// Run from the package checkout after installing its Composer dependencies.
require __DIR__.'/../vendor/autoload.php';

// Standalone process only: substitute infrastructure classes before autoload.
// Never load this fixture inside a host application.
require __DIR__.'/fixtures/orchestration-host-finalization-runtime.php';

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
(require __DIR__.'/../database/migrations/2026_12_07_000004_add_host_release_intent.php')->up();
(require __DIR__.'/../database/migrations/2026_12_08_000001_create_history_acknowledgements.php')->up();

// Minimal history fixture: no host application or dependency mutation.
Schema::create('security_auditor_remediations', function ($table) {
    $table->uuid('id')->primary();
    $table->string('user_id');
    $table->string('scanner');
    $table->string('status');
    $table->uuid('source_backup_id')->nullable();
    $table->uuid('backup_id')->nullable();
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
use Simplydigital\SecurityAuditor\Reporting\ConfirmableHostQuiescence;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationHostFinalization;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationReleaseInspection;
foreach (['success','ownership','stale','still_down','denied','lock','host','recovery','queue','intent_failure','release_error','unconfirmed','completion_failure','before_release','after_release'] as $scenario) {
    ReleaseFixture::$scenario = $scenario;
    ReleaseFixture::$down = $scenario === 'still_down';
    $id = (string) Str::uuid();
    $op = (string) Str::uuid();
    $digest = str_repeat('a',64);
    $repo->create($op,$id,'1');
    $token = $repo->claim($op);
    $repo->recordMaintenance($op,$token,1,$digest);
    $revision = 2;
    foreach (['preparing'=>'quiesced','quiesced'=>'executing','executing'=>'verifying','verifying'=>'release_pending'] as $from=>$to) {
        $repo->transition($op,$token,$revision,$from,$to);
        $revision++;
    }
    $host = new class implements ConfirmableHostQuiescence {
        public int $calls = 0;
        public bool $done = false;
        public function supported(): bool { return true; }
        public function acquire(string $operationId): void {}
        public function held(string $operationId): bool { return !$this->done && ReleaseFixture::$scenario !== 'host'; }
        public function released(string $operationId): bool { return $this->done && ReleaseFixture::$scenario !== 'unconfirmed'; }
        public function release(string $operationId): void {
            $this->calls++;
            if (ReleaseFixture::$scenario === 'release_error') throw new RuntimeException('Injected');
            $this->done = true;
        }
    };
    if ($scenario === 'intent_failure') DB::unprepared("CREATE TRIGGER reject_intent BEFORE UPDATE ON security_auditor_orchestrations WHEN NEW.host_release_intent = 1 BEGIN SELECT RAISE(ABORT, 'Injected'); END");
    if ($scenario === 'completion_failure') DB::unprepared("CREATE TRIGGER reject_completion BEFORE UPDATE ON security_auditor_orchestrations WHEN NEW.state = 'completed' BEGIN SELECT RAISE(ABORT, 'Injected'); END");
    $interrupted = in_array($scenario,['before_release','after_release'],true);
    if ($interrupted) {
        $repo->recordHostReleaseIntent($op,$token,$revision);
        $host->done = $scenario === 'after_release';
        $result = 'review_required';
    } else {
        $result = (new OrchestrationHostFinalization())->finish(new DeploymentLock(),$host,$repo,$op,$token,$revision-($scenario==='stale'?1:0),$id,'1',$scenario==='ownership'?str_repeat('b',64):$digest);
    }
    $row = DB::table('security_auditor_orchestrations')->where('id',$op)->first();
    $success = $scenario === 'success';
    $attempt = in_array($scenario,['success','release_error','unconfirmed','completion_failure'],true);
    $check($result === ($success?'completed':'review_required'),'Outcome '.$scenario);
    $check($success ? $row->active_slot === null : (int)$row->active_slot === 1,'Slot '.$scenario);
    $check((bool)$row->host_release_intent === ($attempt || $interrupted),'Intent '.$scenario);
    $check($host->calls === ($attempt?1:0),'Release calls '.$scenario);
    $check(($row->state === 'completed') === $success,'State '.$scenario);
    if (!$success) {
        $blocked = false;
        try { $repo->nextRequest(); } catch (RuntimeException) { $blocked = true; }
        $check($blocked,'Next request not blocked');
    }
    if ($success || $interrupted) {
        $before = (array)$row;
        $calls = $host->calls;
        $retry = (new OrchestrationHostFinalization())->finish(new DeploymentLock(),$host,$repo,$op,$token,(int)$row->revision,$id,'1',$digest);
        $check($retry === 'review_required','Duplicate finalization outcome');
        $check($host->calls === $calls,'Duplicate release attempted');
        $after = DB::table('security_auditor_orchestrations')->where('id',$op)->first();
        $check($success ? (array)$after === $before : ($after->state === 'review_required' && (int)$after->active_slot === 1 && (bool)$after->host_release_intent),'Duplicate finalization lost evidence');
        $row = $after;
    }
    if ($interrupted) {
        $before = (array)$row;
        $check((new OrchestrationReleaseInspection())->inspect(new DeploymentLock(),$host,$op) === ($host->done?'release_evidence_present':'release_uncertain'),'Inspection '.$scenario);
        $check((array)DB::table('security_auditor_orchestrations')->where('id',$op)->first() === $before,'Inspection mutated evidence');
    }
    DB::unprepared('DROP TRIGGER IF EXISTS reject_intent');
    DB::unprepared('DROP TRIGGER IF EXISTS reject_completion');
    DB::table('security_auditor_orchestrations')->delete();
}
foreach (['release_pending', 'review_required'] as $state) {
    ReleaseFixture::$scenario = '';
    ReleaseFixture::$down = false;
    $op = (string) Str::uuid();
    $id = (string) Str::uuid();
    $repo->create($op, $id, '1');
    $token = $repo->claim($op);
    $repo->recordMaintenance($op, $token, 1, str_repeat('a', 64));
    $revision = 2;
    foreach (['preparing'=>'quiesced','quiesced'=>'executing','executing'=>'verifying','verifying'=>'release_pending'] as $from=>$to) {
        $repo->transition($op, $token, $revision++, $from, $to);
    }
    $repo->recordHostReleaseIntent($op, $token, $revision++);
    if ($state === 'review_required') $repo->transition($op, $token, $revision++, 'release_pending', 'review_required');
    $verification = [
        'baseline'=>['status'=>'passed'], 'after'=>['status'=>'passed'],
        'release_fingerprint'=>str_repeat('a', 64), 'release_vendor_digest'=>str_repeat('b', 64),
    ];
    DB::table('security_auditor_remediations')->insert([
        'id'=>$id, 'user_id'=>'1', 'scanner'=>'composer-orchestrated', 'status'=>'completed',
        'backup_id'=>$id, 'verification'=>json_encode($verification, JSON_THROW_ON_ERROR),
    ]);
    $host->done = true;
    $calls = $host->calls;
    // Older coordinators recorded successful tests without release digests.
    $history = DB::table('security_auditor_remediations')->where('id', $id);
    $operation = DB::table('security_auditor_orchestrations')->where('id', $op);
    $before = (array) $operation->first();
    foreach ([['release_fingerprint'], ['release_vendor_digest'], ['release_fingerprint', 'release_vendor_digest']] as $missing) {
        $partial = array_diff_key($verification, array_flip($missing));
        $history->update(['verification'=>json_encode($partial, JSON_THROW_ON_ERROR)]);
        $check(!$repo->reconcileCompletedRelease(new DeploymentLock(), $host, $op, $revision),
            'Accepted incomplete release evidence for '.$state);
        $check((array) $operation->first() === $before, 'Incomplete evidence changed operation ownership or revision');
    }
    $history->update(['verification'=>json_encode($verification, JSON_THROW_ON_ERROR)]);
    foreach (['unconfirmed', 'vendor_changed', 'manifest_changed', 'queue'] as $scenario) {
        ReleaseFixture::$scenario = $scenario;
        $check(!$repo->reconcileCompletedRelease(new DeploymentLock(), $host, $op, $revision), 'Reconciled with '.$scenario);
    }
    ReleaseFixture::$scenario = '';
    $check(!$repo->reconcileCompletedRelease(new DeploymentLock(), $host, $op, $revision - 1), 'Stale reconciliation accepted');
    $check($repo->reconcileCompletedRelease(new DeploymentLock(), $host, $op, $revision), 'Confirmed completion not reconciled');
    $check(!$repo->reconcileCompletedRelease(new DeploymentLock(), $host, $op, $revision), 'Repeated reconciliation accepted');
    $row = DB::table('security_auditor_orchestrations')->where('id', $op)->first();
    $check($row->state === 'completed' && $row->active_slot === null && !$row->owns_maintenance
        && $row->host_release_intent && (int) $row->revision === $revision + 1, 'Completion did not preserve release evidence');
    $check($host->calls === $calls, 'Reconciliation attempted to release the host');
    DB::table('security_auditor_orchestrations')->delete();
    DB::table('security_auditor_remediations')->delete();
}
echo "PASS: ".$count." host finalization and inspection assertions\n";
