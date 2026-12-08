<?php
// Run from the package root: php tests/regression-scanner-migration.php
require __DIR__.'/../vendor/autoload.php';

use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\Facade;

$capsule = new Manager();
$capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>'']);
$capsule->setAsGlobal();
$app = $capsule->getContainer();
$app->instance('db', $capsule->getDatabaseManager());
$app->instance('db.schema', $capsule->schema());
Facade::setFacadeApplication($app);
$original = require __DIR__.'/../database/migrations/2026_12_01_000001_create_security_auditor_remediations_table.php';
$upgrade = require __DIR__.'/../database/migrations/2026_12_08_000001_widen_security_auditor_remediation_scanner.php';
$original->up();
$db = $capsule->getConnection();
$table = 'security_auditor_remediations';
$db->table($table)->insert(['id'=>'old','user_id'=>'1','scanner'=>'composer','status'=>'completed']);
$upgrade->up();
$db->table($table)->insert(['id'=>'new','user_id'=>'1','scanner'=>'composer-orchestrated','status'=>'queued']);
if ($db->table($table)->where('id','old')->value('scanner') !== 'composer'
    || $db->table($table)->where('id','new')->value('scanner') !== 'composer-orchestrated') {
    throw new RuntimeException('History preservation failed');
}
$refused = false;
try {
    $upgrade->down();
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Cannot narrow scanner column while longer identifiers exist.') throw $e;
    $refused = true;
}
if (!$refused) throw new RuntimeException('Unsafe downgrade accepted');
$db->table($table)->where('id','new')->delete();
$upgrade->down();
if ($db->table($table)->where('id','old')->value('scanner') !== 'composer') throw new RuntimeException('Downgrade lost history');
echo "PASS: Migration upgrade, history preservation and guarded downgrade (SQLite)\n";
