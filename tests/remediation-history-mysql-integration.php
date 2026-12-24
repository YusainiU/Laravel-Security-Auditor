<?php

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Facade;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\{BackupFailure, HistoryPersistenceFailure, RemediationHistorySchema};

function now(): Illuminate\Support\Carbon
{
    return Illuminate\Support\Carbon::now();
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $GLOBALS['checks'] = ($GLOBALS['checks'] ?? 0) + 1;
}

$socket = getenv('AUDITOR_TEST_MYSQL_SOCKET');
if ($argc !== 2 || $socket === false || !str_starts_with($socket, '/tmp/auditor-mysql.')) {
    throw new RuntimeException('Supply a private MySQL fixture socket and the directory of extracted release trees.');
}
$fixture = new PDO('mysql:unix_socket='.$socket, 'root');
$migration = require __DIR__.'/../database/migrations/2026_12_24_000001_widen_security_auditor_remediation_message.php';
$message = BackupFailure::runtimeStopMessage(new RuntimeException('Runtime dependency unsafe mode'));
check(strlen($message) === 257, 'Reproduction message length changed.');

foreach (['v1.0.0', 'v1.0.1', 'v1.0.2'] as $release) {
    $paths = glob($argv[1].'/'.$release.'/database/migrations/*.php');
    check(count($paths) > 0, 'The original migrations for '.$release.' are missing.');
    $database = 'auditor_fixture_'.bin2hex(random_bytes(8));
    $fixture->exec('CREATE DATABASE '.$database);
    try {
        $capsule = new Manager();
        $capsule->addConnection(['driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
            'username' => 'root', 'strict' => true, 'charset' => 'utf8mb4']);
        $capsule->bootEloquent();
        $db = $capsule->getConnection();
        $schema = $db->getSchemaBuilder();
        Facade::clearResolvedInstances();
        $capsule->getContainer()->instance('db', $capsule->getDatabaseManager());
        $capsule->getContainer()->instance('db.schema', $schema);
        Facade::setFacadeApplication($capsule->getContainer());
        check(str_contains($db->selectOne('SELECT @@SESSION.sql_mode AS mode')->mode, 'STRICT_TRANS_TABLES'),
            'MySQL strict mode must be active.');
        foreach ($paths as $path) {
            (require $path)->up();
        }

        $table = (new Remediation())->getTable();
        $index = $schema->getIndexes($table);
        $records = $db->table($table);
        foreach (['queued', 'running', 'interrupted', 'completed', 'stopped', 'recovered', 'reconciled'] as $state) {
            $records->insert(['id' => $state, 'user_id' => '17', 'scanner' => 'composer', 'status' => $state,
                'message' => $state === 'running' ? null : 'Retained evidence',
                'backup_id' => $state, 'verification' => '{"baseline":{"status":"passed"}}']);
        }
        $before = $records->orderBy('id')->get()->all();
        check(!RemediationHistorySchema::compatible(), 'Legacy VARCHAR schema was accepted.');
        try {
            $db->table($table)->where('id', 'running')->update(['status' => 'stopped', 'message' => $message]);
            throw new RuntimeException('Strict MySQL accepted the legacy terminal write.');
        } catch (QueryException $error) {
            check($error->errorInfo[0] === '22001' && $error->errorInfo[1] === 1406, 'Unexpected baseline database error.');
        }
        check($before == $records->orderBy('id')->get()->all(), 'The rejected write changed history.');
        $migration->up();
        check(RemediationHistorySchema::compatible(), 'Migrated history schema was refused.');
        check($before == $records->orderBy('id')->get()->all() && $index === $schema->getIndexes($table),
            'Upgrade altered prior history or indexes.');
        Remediation::finish('running', 'stopped', $message);
        $stopped = Remediation::query()->findOrFail('running');
        check($stopped->status === 'stopped' && $stopped->message === $message && $stopped->finished_at !== null,
            'Migrated terminal history write failed.');
        try {
            Remediation::finish('running', 'completed', 'Unexpected second transition.');
            throw new RuntimeException('A zero-row terminal transition was accepted.');
        } catch (HistoryPersistenceFailure) {
            check(Remediation::query()->findOrFail('running')->status === 'stopped', 'A terminal row was overwritten.');
        }
        Remediation::finish('queued', 'stopped', "Package-authored\n".str_repeat('é', 600));
        $bounded = Remediation::query()->findOrFail('queued')->message;
        check(mb_strlen($bounded, 'UTF-8') === 512 && mb_check_encoding($bounded, 'UTF-8') && !str_contains($bounded, "\n"),
            'A noncanonical or excessive diagnostic was stored.');
        $migration->down();
        check(RemediationHistorySchema::compatible() && Remediation::query()->findOrFail('running')->message === $message,
            'Reverting the migration discarded widened history.');
    } finally {
        $fixture->exec('DROP DATABASE '.$database);
    }
}
echo 'Strict MySQL migration and history integration passed ('.$GLOBALS['checks']." checks).\n";
