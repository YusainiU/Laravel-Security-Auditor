<?php
require __DIR__.'/../src/Reporting/OrchestrationDashboardStatus.php';
require __DIR__.'/../vendor/autoload.php';

use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\{DB, Facade, Schema};

use Simplydigital\SecurityAuditor\Reporting\OrchestrationDashboardStatus as Status;

$states = ['requested','preparing','quiesced','executing','verifying','release_pending','completed','refused','review_required','retired'];
$messages = array_map([Status::class,'message'],$states);
if (count(array_unique($messages)) !== count($states)) throw new RuntimeException('Ambiguous lifecycle messages.');
if (Status::message('secret diagnostic') !== Status::message(null)) throw new RuntimeException('Unexpected state disclosed.');
if (!str_contains(Status::message('review_required'),'Do not manually reopen')) throw new RuntimeException('Missing recovery warning.');
foreach (array_slice($states,0,6) as $state) {
    if (str_contains(Status::message($state),'recorded as completed')) throw new RuntimeException('Premature completion.');
}
$container = new Container();
Container::setInstance($container);
$capsule = new Manager($container);
$capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>'']);
$container->instance('db', $capsule->getDatabaseManager());
$container->bind('db.schema', fn () => $capsule->getConnection()->getSchemaBuilder());
Facade::setFacadeApplication($container);

$dashboard = new class {
    public ?string $user = '10';
    public bool $enabled = true;
    public array $denied = [];
    public function check(): bool { return $this->user !== null; }
    public function id(): ?string { return $this->user; }
    public function allows(string $gate): bool { return !in_array($gate, $this->denied, true); }
};
$container->instance(GateContract::class, $dashboard);
function auth(): object { return $GLOBALS['dashboard']; }
function config(string $key): bool { return $key === 'security-auditor.web_enabled' && $GLOBALS['dashboard']->enabled; }

Schema::create('security_auditor_orchestrations', function ($table): void {
    $table->uuid('id')->primary();
    $table->uuid('remediation_id');
    $table->string('user_id');
    $table->string('state');
    $table->timestamp('created_at');
});
$record = static function (string $suffix, string $owner, string $state, string $date): string {
    $id = 'a0043404-a32f-42db-a555-0000000000'.$suffix;
    DB::table('security_auditor_orchestrations')->insert([
        'id'=>'b0043404-a32f-42db-a555-0000000000'.$suffix,
        'remediation_id'=>$id, 'user_id'=>$owner, 'state'=>$state, 'created_at'=>$date,
    ]);
    return $id;
};
$olderOwner = $record('01','10','completed','2026-01-01 08:00:00');
$latestOwner = $record('02','10','release_pending','2026-01-01 09:00:00');
$otherOwner = $record('03','11','completed','2026-01-01 10:00:00');

$reader = new Status();
$check = static function (bool $valid, string $message): void {
    if (!$valid) throw new RuntimeException($message);
};
$unavailable = Status::message(null);
$check($reader->latestId() === $latestOwner, 'Newer operation belonging to another user leaked');
$check($reader->inspect($olderOwner) === Status::message('completed'), 'Owner cannot inspect completed operation');
$check($reader->inspect($latestOwner) === Status::message('release_pending'), 'Pending release shown as completed');
$check($reader->inspect($otherOwner) === $unavailable, 'Explicit cross-user status lookup leaked');
$check($reader->inspect('invalid') === $unavailable, 'Invalid operation identifier accepted');
$dashboard->user = '11';
$check($reader->latestId() === $otherOwner, 'Second owner cannot find their latest operation');
$check($reader->inspect($latestOwner) === $unavailable, 'First owner status exposed to second owner');

foreach (['run-security-audit','run-security-remediation'] as $gate) {
    $dashboard->denied = [$gate];
    $check($reader->latestId() === null && $reader->inspect($otherOwner) === $unavailable, 'Revoked gate exposed status');
}
$dashboard->denied = [];
$dashboard->enabled = false;
$check($reader->latestId() === null && $reader->inspect($otherOwner) === $unavailable, 'Disabled dashboard exposed status');
$dashboard->enabled = true;
$dashboard->user = null;
$check($reader->latestId() === null && $reader->inspect($otherOwner) === $unavailable, 'Guest read exposed status');
echo "PASS: dashboard lifecycle messages and database-backed user isolation\n";
