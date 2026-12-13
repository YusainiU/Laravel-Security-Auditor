<?php

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\Facade;
use Simplydigital\SecurityAuditor\Commands\DeploymentLockCommand;
use Simplydigital\SecurityAuditor\Reporting\DeploymentLock;
use Symfony\Component\Console\Tester\CommandTester;

$root = sys_get_temp_dir().'/approval-'.bin2hex(random_bytes(12));
$container = new class extends Container {
    public bool $maintenance = false;
    public function runningUnitTests(): bool { return true; }
    public function isDownForMaintenance(): bool { return $this->maintenance; }
};
function base_path(): string { return $GLOBALS['root']; }
function storage_path(string $file): string { return base_path().'/storage/'.$file; }
function app(): object { return $GLOBALS['container']; }
$capsule = new Manager($container);
$capsule->addConnection(['driver'=>'sqlite','database'=>':memory:']);
$capsule->bootEloquent();
$container->instance('db', $capsule->getDatabaseManager());
Facade::setFacadeApplication($container);
$count = 0;
$check = function (bool $expected) use (&$count): void {
    $command = new DeploymentLockCommand();
    $command->setLaravel(app());
    $tester = new CommandTester($command);
    $code = $tester->execute(['--check-admission'=>true]);
    if (($code === 0) !== $expected || (trim($tester->getDisplay()) === 'auditor-preflight-clear-v1') !== $expected) {
        throw new RuntimeException('Unexpected deployment result at '.debug_backtrace()[0]['line']);
    }
    ++$count;
};
$workspace = storage_path('app/security-auditor/live-recovery');
if (!mkdir($workspace, 0700, true)) throw new RuntimeException();
try {
    touch(DeploymentLock::path());
    $check(false); // Missing database tables.
    $db = $capsule->getConnection();
    $db->statement('CREATE TABLE security_auditor_remediations (status TEXT)');
    $db->statement('CREATE TABLE security_auditor_orchestrations (id INTEGER, state TEXT, active_slot INTEGER, revision INTEGER, created_at TEXT, remediation_id TEXT, user_id TEXT, approved_payload TEXT)');
    $check(true);
    $container->maintenance = true;
    $check(false);
    $container->maintenance = false;
    $lock = new DeploymentLock();
    if (!$lock->acquire(DeploymentLock::path())) throw new RuntimeException();
    $check(false);
    $lock->release();
    touch($workspace.'/pending.json');
    $check(false);
    unlink($workspace.'/pending.json');
    symlink('missing', $workspace.'/pending.json');
    $check(false);
    unlink($workspace.'/pending.json');
    $history = $db->table('security_auditor_remediations');
    $history->insert(['status'=>'completed']);
    foreach (['queued','running','recovered','interrupted','recovery_failed'] as $status) {
        $history->update(['status'=>$status]);
        $check(false);
    }
    $history->update(['status'=>'completed']);
    $operations = $db->table('security_auditor_orchestrations');
    $operations->insert(['id'=>1,'state'=>'completed','revision'=>8]);
    $check(true);
    foreach (['requested','releasing','review_required','retired'] as $state) {
        $operations->update(['state'=>$state]);
        $check(false);
    }
    $operations->update(['state'=>'completed','active_slot'=>1]);
    $check(false);
    echo "PASS: $count deployment preflight checks\n";
} finally {
    unlink(DeploymentLock::path());
    rmdir($workspace);
    rmdir(dirname($workspace));
    rmdir(dirname($workspace,2));
    rmdir(dirname($workspace,3));
    rmdir($root);
}
