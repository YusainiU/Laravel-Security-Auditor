<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Bus, DB, Queue, Schema};
use Illuminate\Support\Str;
use Simplydigital\SecurityAuditor\Jobs\RemediateComposer;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\{PreviewScope, ResolutionPlan, WorkerReadiness};
use Symfony\Component\Process\Process;

if ($argc !== 2 || !is_file($argv[1])) {
    throw new RuntimeException('Supply a trusted Laravel vendor/autoload.php.');
}

function check(bool $condition, string $message): void
{
    $GLOBALS['checks'] = ($GLOBALS['checks'] ?? 0) + 1;
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$legacy = getenv('AUDITOR_TEST_V102_SOURCE');
$socket = getenv('AUDITOR_TEST_MYSQL_SOCKET');
if ($legacy !== false && ($socket === false || !is_file($legacy.'/src/Jobs/RemediateComposer.php'))) {
    throw new RuntimeException('A v1.0.2 replay needs strict MySQL and an extracted release checkout.');
}
$database = 'auditor_fixture_'.bin2hex(random_bytes(8));
$mysql = null;
if ($socket !== false) {
    check(str_starts_with($socket, '/tmp/auditor-mysql.') && is_dir(dirname($socket)), 'Supply an isolated MySQL fixture socket.');
    $mysql = new PDO('mysql:unix_socket='.$socket, 'root');
    $mysql->exec('CREATE DATABASE '.$database);
}

$root = sys_get_temp_dir().'/auditor-queue-'.bin2hex(random_bytes(12));
check(mkdir($root, 0700), 'Fixture unavailable.');

try {
    foreach (['bootstrap/cache', 'storage/framework', 'storage/app/security-auditor/backups',
        'storage/app/security-auditor/live-recovery', 'storage/app/security-auditor/composer',
        'storage/app/security-auditor/composer-cache', 'vendor/composer', 'vendor/fixture', 'packages/Local', 'routes'] as $dir) {
        mkdir($root.'/'.$dir, 0700, true);
    }
    touch($root.'/database.sqlite');
    file_put_contents($root.'/bootstrap/database.php', '<?php return '.var_export($mysql === null
        ? ['driver' => 'sqlite', 'database' => $root.'/database.sqlite']
        : ['driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
            'username' => 'root', 'strict' => true, 'charset' => 'utf8mb4'], true).';');
    touch($root.'/storage/app/security-auditor/deployment.lock');
    file_put_contents($root.'/bootstrap/paths.php', '<?php return '.var_export([
        realpath($argv[1]), dirname(__DIR__).'/src/',
    ], true).';');
    file_put_contents($root.'/vendor/autoload.php', '<?php require_once '.var_export(realpath($argv[1]), true).';');
    if ($legacy !== false) file_put_contents($root.'/bootstrap/legacy', realpath($legacy).'/src/');
    file_put_contents($root.'/bootstrap/app.php', <<<'PHP'
<?php
[$autoload, $source] = require __DIR__.'/paths.php';
if (is_file(__DIR__.'/use-legacy')) $source = file_get_contents(__DIR__.'/legacy');
require $autoload;
spl_autoload_register(static function (string $class) use ($source): void {
    $prefix = 'Simplydigital\\SecurityAuditor\\';
    if (str_starts_with($class, $prefix)) {
        $file = $source.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
        if (is_file($file)) require $file;
    }
}, true, true);
$root = dirname(__DIR__);
$app = Illuminate\Foundation\Application::configure($root)
    ->withRouting(commands: $root.'/routes/console.php')
    ->withProviders([Simplydigital\SecurityAuditor\SecurityAuditorServiceProvider::class])
    ->withExceptions()
    ->create();
$app->useEnvironmentPath($root);
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, static function ($app) use ($root): void {
    $app->instance('env', 'production');
    $database = require $root.'/bootstrap/database.php';
    if (is_file($root.'/unavailable-database')) $database['database'] = $root.'/absent.sqlite';
    $app['config']->set([
        'app.env' => 'production',
        'app.debug' => false,
        'app.maintenance.driver' => 'file',
        'auth.providers.users.driver' => 'database',
        'auth.providers.users.table' => 'users',
        'database.default' => 'fixture',
        'database.connections.fixture' => $database,
        'cache.default' => 'database',
        'cache.stores.database.connection' => 'fixture',
        'cache.stores.database.lock_connection' => 'fixture',
        'cache.stores.database.table' => 'cache',
        'cache.stores.database.lock_table' => 'cache_locks',
        'cache.prefix' => 'auditor-fixture',
        'queue.connections.database.connection' => 'fixture',
        'queue.connections.database.table' => 'jobs',
        'queue.connections.database.retry_after' => 2000,
        'security-auditor.authorization.run-security-audit' => ['1'],
        'security-auditor.authorization.run-security-remediation' => ['1'],
        'security-auditor.authorization.run-production-security-remediation' => is_file($root.'/revoke-production') ? [] : ['1'],
    ]);
});
$app->booting(static function () use ($root): void {
    if (is_file($root.'/host-gate')) {
        Illuminate\Support\Facades\Gate::define('run-production-security-remediation', static fn ($user) => (bool) $user->active);
    }
});
$app->booted(static function () use ($root): void {
    config([
        'security-auditor.remediation.enabled' => true,
        'security-auditor.remediation.allow_production' => true,
        'security-auditor.remediation.production_scheduled' => is_file($root.'/schedule-enabled'),
        'security-auditor.remediation.production_worker_uid' => posix_geteuid() + (int) is_file($root.'/wrong-worker'),
        'security-auditor.remediation.production_health_command' => is_file($root.'/custom-health') ? 'security-health:queue' : 'security-health:database',
        'security-auditor.remediation.connection' => 'database',
        'security-auditor.executables.composer' => $root.'/composer-fixture',
        'security-auditor.orchestration.enabled' => false,
    ]);
});
return $app;
PHP);
    file_put_contents($root.'/artisan', <<<'PHP'
<?php
$app = require __DIR__.'/bootstrap/app.php';
exit($app->handleCommand(new Symfony\Component\Console\Input\ArgvInput()));
PHP);
    file_put_contents($root.'/routes/console.php', <<<'PHP'
<?php
Illuminate\Support\Facades\Schedule::command('security:audit --composer')->everyMinute()
    ->appendOutputTo(base_path('scheduled-audit.log'));
Illuminate\Support\Facades\Artisan::command('security-health:queue', function () {
    $root = base_path();
    $version = file_get_contents($root.'/vendor/runtime.txt');
    return is_file($root.'/fail-baseline') || ($version === '1.0.1' && is_file($root.'/fail-updated')) ? 1 : 0;
});
PHP);
    file_put_contents($root.'/composer-fixture', '#!'.PHP_BINARY."\n".<<<'PHP'
<?php
$lock = json_decode(file_get_contents('composer.lock'), true, 512, JSON_THROW_ON_ERROR);
if (in_array('audit', $argv, true)) {
    $findings = $lock['packages'][0]['version'] === '1.0.0' ? ['fixture/dependency' => [['advisoryId' => 'fixture']]] : [];
    echo json_encode(['advisories' => $findings]);
    exit($findings ? 1 : 0);
}
if (in_array('update', $argv, true)) {
    if (in_array('--dry-run', $argv, true)) {
        echo "Lock file operations: 0 installs, 1 update, 0 removals\n  - Upgrading fixture/dependency (1.0.0 => 1.0.1)\n";
        exit(0);
    }
    if (!in_array('--no-install', $argv, true)) exit(2);
    $lock['packages'][0]['version'] = '1.0.1';
    file_put_contents('composer.lock', json_encode($lock));
    exit(0);
}
if (in_array('install', $argv, true)) {
    $lockHandle = fopen('storage/app/security-auditor/deployment.lock', 'r+');
    if (!$lockHandle || flock($lockHandle, LOCK_EX | LOCK_NB) || !is_file('storage/framework/down')) exit(3);
    file_put_contents('protected-install', 'verified');
    file_put_contents('vendor/composer/installed.json', json_encode(['dev' => false, 'packages' => $lock['packages']]));
    file_put_contents('vendor/runtime.txt', $lock['packages'][0]['version']);
    exit(0);
}
exit(in_array('check-platform-reqs', $argv, true) ? 0 : 2);
PHP);
    chmod($root.'/composer-fixture', 0700);
    file_put_contents($root.'/packages/Local/composer.json', '{"name":"fixture/local","version":"1.0.0"}');
    file_put_contents($root.'/packages/Local/baseline.txt', 'linked baseline');
    symlink('../../packages/Local', $root.'/vendor/fixture/local');
    $packages = [
        ['name' => 'fixture/dependency', 'version' => '1.0.0'],
        ['name' => 'simplydigital/laravel-security-auditor', 'version' => '1.0.0'],
        ['name' => 'fixture/local', 'version' => '1.0.0', 'dist' => ['type' => 'path', 'url' => 'packages/Local'],
            'transport-options' => ['relative' => true]],
    ];
    $reset = static function () use ($root, $packages): void {
        file_put_contents($root.'/composer.json', '{"name":"fixture/queue","repositories":[{"type":"path","url":"packages/Local"}]}');
        file_put_contents($root.'/composer.lock', json_encode(['packages' => $packages, 'packages-dev' => []]));
        file_put_contents($root.'/vendor/composer/installed.json', json_encode(['packages' => $packages, 'dev' => false]));
        file_put_contents($root.'/vendor/runtime.txt', '1.0.0');
    };
    $reset();
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $run = static function (int $expected, string ...$args) use ($root): string {
        $entry = $root.'/artisan';
        if ($args[0] === 'fixture-held-review') {
            $entry = dirname(__DIR__).'/bin/security-auditor-held-review';
            array_shift($args);
        }
        $commandArgs = [PHP_BINARY, $entry, ...$args];
        if ($entry === $root.'/artisan') array_push($commandArgs, '--no-interaction', '--no-ansi');
        $command = new Process($commandArgs, $root, [
            'APP_ENV' => 'production',
            'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php',
            'APP_PACKAGES_CACHE' => $root.'/bootstrap/cache/packages.php',
            'APP_SERVICES_CACHE' => $root.'/bootstrap/cache/services.php',
        ], null, 30);
        $actual = $command->run();
        check($actual === $expected, implode(' ', $args)." returned {$actual}: ".$command->getOutput().$command->getErrorOutput());
        return $command->getOutput();
    };
    if ($legacy !== false) touch($root.'/bootstrap/use-legacy');
    $run(0, 'migrate', '--force');
    if ($legacy !== false) unlink($root.'/bootstrap/use-legacy');
    if ($mysql !== null) {
        check(str_contains(DB::selectOne('SELECT @@SESSION.sql_mode AS mode')->mode, 'STRICT_TRANS_TABLES'),
            'MySQL session is not strict.');
    }
    Schema::create('users', static function (Blueprint $table): void {
        $table->id();
        $table->boolean('active');
    });
    Schema::create('jobs', static function (Blueprint $table): void {
        $table->id();
        $table->string('queue')->index();
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });
    Schema::create('cache', static function (Blueprint $table): void {
        $table->string('key')->primary();
        $table->mediumText('value');
        $table->integer('expiration');
    });
    Schema::create('cache_locks', static function (Blueprint $table): void {
        $table->string('key')->primary();
        $table->string('owner');
        $table->integer('expiration');
    });
    DB::table('users')->insert([['id' => 1, 'active' => true], ['id' => 2, 'active' => true]]);
    $provider = auth()->guard()->getProvider();
    $gate = Illuminate\Support\Facades\Gate::getFacadeRoot();
    check($gate->forUser($provider->retrieveById(1))->allows('run-security-remediation'), 'Configured account was refused.');
    check($gate->forUser($provider->retrieveById(2))->denies('run-security-audit'), 'Unlisted account could audit.');
    check($gate->forUser(null)->denies('run-security-audit'), 'Guest could audit.');
    check($gate->forUser($provider->retrieveById(1))->denies('run-security-rollback'), 'Remediation permission granted rollback.');
    auth()->shouldUse('fixture-other');
    check($gate->forUser($provider->retrieveById(1))->denies('run-security-audit'), 'Unexpected guard could audit.');
    auth()->shouldUse('web');
    $submit = static function (): string {
        $id = (string) Str::uuid();
        Remediation::enqueue($id, '1');
        $job = new RemediateComposer($id, '1', RemediateComposer::fingerprint(),
            PreviewScope::fingerprint(['fixture/dependency' => []]),
            ResolutionPlan::fingerprint(['fixture/dependency' => ['before' => '1.0.0', 'after' => '1.0.1']]));
        Bus::dispatch($job->onConnection('database')->onQueue(WorkerReadiness::QUEUE));
        return $id;
    };
    $history = static fn (string $id) => Remediation::query()->findOrFail($id);
    $rejectHistory = static function (string $state) use ($mysql): void {
        $condition = "NEW.status = ".DB::getPdo()->quote($state);
        if ($mysql !== null) {
            DB::unprepared("CREATE TRIGGER fixture_history_failure BEFORE UPDATE ON security_auditor_remediations FOR EACH ROW
                BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixture-sql-private'; END IF; END");
        } else {
            DB::unprepared("CREATE TRIGGER fixture_history_failure BEFORE UPDATE ON security_auditor_remediations
                WHEN $condition BEGIN SELECT RAISE(ABORT, 'fixture-sql-private'); END");
        }
    };
    $work = ['security:remediation-work', '--confirm-quiesced'];
    if ($legacy !== false) {
        $run(0, 'down');
        chmod($root.'/vendor/runtime.txt', 0664);
        $job = $submit();
        $output = $run(1, ...$work);
        check(str_contains($output, 'nullable text message column') && $history($job)->status === 'queued',
            'The candidate worker consumed an approval on an outdated schema.');
        touch($root.'/bootstrap/use-legacy');
        $output = $run(1, ...$work);
        check(preg_match('/RemediateComposer.*DONE/', $output) === 1 && $history($job)->status === 'running'
            && $history($job)->message === null && $history($job)->finished_at === null
            && $history($job)->verification['baseline']['status'] === 'passed'
            && $history($job)->backup_id === $job && Queue::connection('database')->size(WorkerReadiness::QUEUE) === 0
            && str_contains(Illuminate\Support\Facades\Cache::get('security-auditor:job:'.$job), 'History persistence failed'),
            'Tagged v1.0.2 did not reproduce the unresolved operation and misleading DONE event.');
        $migration = dirname(__DIR__).'/database/migrations/2026_12_24_000001_widen_security_auditor_remediation_message.php';
        $run(0, 'migrate', '--force', '--realpath', '--path='.$migration);
        $run(0, 'fixture-held-review', $job, '--confirm-quiesced', '--inspect-pre-mutation');
        $run(0, 'fixture-held-review', $job, '--confirm-quiesced', '--acknowledge-pre-mutation=INC-102');
        check($history($job)->status === 'stopped' && $history($job)->finished_at !== null,
            'The staged candidate failed to acknowledge v1.0.2 history.');
        unlink($root.'/bootstrap/use-legacy');
        chmod($root.'/vendor/runtime.txt', 0644);
        $run(0, 'up');
    }
    Illuminate\Support\Facades\Artisan::call('security:doctor');
    $doctor = Illuminate\Support\Facades\Artisan::output();
    check(preg_match('/Dependency snapshot preflight\s*\|\s*PASS/', $doctor) === 1
        && preg_match('/Runtime dependency permissions and ownership\s*\|\s*PASS/', $doctor) === 1,
        'Doctor did not report passing snapshot and runtime preflights.');
    $backupsBeforeDoctor = scandir($root.'/storage/app/security-auditor/backups');
    $mode = fileperms($root.'/vendor/runtime.txt') & 0777;
    chmod($root.'/vendor/runtime.txt', $mode | 0020);
    check(Illuminate\Support\Facades\Artisan::call('security:doctor') === 1, 'Doctor accepted unsafe production dependency permissions.');
    $doctor = Illuminate\Support\Facades\Artisan::output();
    check(preg_match('/Dependency snapshot preflight\s*\|\s*PASS/', $doctor) === 1
        && preg_match('/Runtime dependency permissions and ownership\s*\|\s*FAIL/', $doctor) === 1
        && str_contains($doctor, 'group or other write access') && !str_contains($doctor, 'runtime.txt')
        && scandir($root.'/storage/app/security-auditor/backups') === $backupsBeforeDoctor
        && (fileperms($root.'/vendor/runtime.txt') & 0777) === ($mode | 0020), 'Doctor wrote a backup, modified permissions or exposed private details.');
    chmod($root.'/vendor/runtime.txt', $mode);
    touch($root.'/unavailable-database');
    $run(1, 'security-health:database');
    unlink($root.'/unavailable-database');
    $run(0, 'security-health:database');
    $job = $submit();
    $run(1, ...$work);
    check($history($job)->status === 'queued', 'Worker consumed a job outside maintenance.');
    $run(0, 'down');
    $run(1, ...[...$work, '--scheduled']);
    check($history($job)->status === 'queued', 'Disabled scheduler consumed the approval.');
    touch($root.'/schedule-enabled');
    $duplicate = (array) DB::table('jobs')->where('queue', WorkerReadiness::QUEUE)->first();
    unset($duplicate['id']);
    $duplicateId = DB::table('jobs')->insertGetId($duplicate);
    $run(1, ...[...$work, '--scheduled']);
    check($history($job)->status === 'queued' && Queue::connection('database')->size(WorkerReadiness::QUEUE) === 2,
        'Mismatched queue was consumed.');
    DB::table('jobs')->where('id', $duplicateId)->delete();
    $run(0, ...[...$work, '--scheduled']);
    check($history($job)->status === 'completed', 'Scheduled approval did not complete.');
    check(Queue::connection('database')->size(WorkerReadiness::QUEUE) === 0, 'Completed job was not settled.');
    check(file_get_contents($root.'/vendor/runtime.txt') === '1.0.1', 'Approved vendor was not installed.');
    check(is_file($root.'/protected-install'), 'Install did not run while maintenance and the deployment lock were held.');
    check(is_file($root.'/storage/framework/down'), 'Worker opened maintenance.');
    $run(0, 'up');
    $run(0, 'schedule:run');
    check(is_file($root.'/scheduled-audit.log') && str_contains(file_get_contents($root.'/scheduled-audit.log'), 'COMPOSER: passed'),
        'Laravel scheduler did not record the audit result.');
    $run(0, 'down');

    $reset();
    $job = $submit();
    touch($root.'/revoke-production');
    $run(1, ...$work);
    check($history($job)->status === 'refused' && file_get_contents($root.'/vendor/runtime.txt') === '1.0.0', 'Revoked configured approval executed.');
    unlink($root.'/revoke-production');
    touch($root.'/host-gate');
    $job = $submit();
    DB::table('users')->where('id', 1)->update(['active' => false]);
    $run(1, ...$work);
    check($history($job)->status === 'refused' && file_get_contents($root.'/vendor/runtime.txt') === '1.0.0', 'Revoked approval executed.');
    DB::table('users')->where('id', 1)->update(['active' => true]);
    touch($root.'/custom-health');
    touch($root.'/fail-updated');
    $job = $submit();
    $run(1, ...$work);
    check($history($job)->status === 'recovered' && Remediation::hasBlockingHistory(), 'Automatic restore did not hold admission.');
    $marker = $root.'/storage/app/security-auditor/live-recovery/pending.json';
    check(is_file($marker) && file_get_contents($root.'/vendor/runtime.txt') === '1.0.0', 'Baseline or pending marker did not survive.');
    $run(1, ...$work);
    $review = ['security:recovery-reconcile', $job, '--acknowledge-restored', '--confirm-quiesced'];
    $run(1, 'security:recovery-reconcile', (string) Str::uuid(), '--acknowledge-restored', '--confirm-quiesced');
    touch($root.'/fail-baseline');
    $run(1, ...$review);
    check(is_file($marker) && $history($job)->status === 'recovered', 'Failed health cleared the recovery hold.');
    unlink($root.'/fail-baseline');
    $rejectHistory('recovered');
    $run(1, ...$review);
    check(is_file($marker) && $history($job)->status === 'recovered', 'A failed restore review write cleared the recovery marker.');
    DB::unprepared('DROP TRIGGER fixture_history_failure');
    $rejectHistory('reconciled');
    $run(1, ...$review);
    check(!is_file($marker) && $history($job)->status === 'recovered'
        && isset($history($job)->verification['production_restore_review']),
        'A failed terminal write discarded durable restore review or cleared the history hold.');
    DB::unprepared('DROP TRIGGER fixture_history_failure');
    $run(0, ...$review);
    check(!is_file($marker) && $history($job)->status === 'reconciled'
        && $history($job)->verification['production_restore_review']['health']['status'] === 'passed', 'Review was not recorded and settled.');
    check(is_file($root.'/storage/framework/down'), 'Restore review opened maintenance.');
    check(is_file(dirname($marker).'/transaction-'.$job.'/plan.json'), 'Restore review deleted the transaction evidence.');
    $run(1, ...$review);
    $run(0, ...$work);
    $reset();
    unlink($root.'/fail-updated');
    // Record the exact permission refusal first with a healthy history database.
    chmod($root.'/vendor/runtime.txt', 0664);
    $job = $submit();
    $run(1, ...$work);
    check($history($job)->status === 'stopped' && strlen($history($job)->message) === 257
        && $history($job)->finished_at !== null, 'Long permission stop was not persisted.');
    check(!file_exists($marker) && file_get_contents($root.'/vendor/runtime.txt') === '1.0.0', 'Permission stop mutated dependencies.');

    // Refuse only terminal writes while still allowing claim and baseline evidence.
    $rejectHistory('stopped');
    $job = $submit();
    $output = $run(1, ...$work);
    check(str_contains($output, 'Terminal remediation history could not be verified')
        && preg_match('/RemediateComposer.*FAIL/', $output) === 1
        && !str_contains($output, 'fixture-sql-private'), 'Work command concealed or leaked a terminal history error.');
    check($history($job)->status === 'running' && $history($job)->message === null && $history($job)->finished_at === null
        && Queue::connection('database')->size(WorkerReadiness::QUEUE) === 0, 'Failure hook fabricated a terminal history result or left queue work.');
    DB::unprepared('DROP TRIGGER fixture_history_failure');
    check(str_contains($run(1, ...$work), 'Unresolved remediation history blocks execution'), 'History no longer protects admission.');

    $review = ['security:recovery-reconcile', $job, '--confirm-quiesced', '--acknowledge-pre-mutation=INC-103'];
    $run(1, 'security:recovery-reconcile', $job, '--acknowledge-pre-mutation=INC-103');
    touch($root.'/wrong-worker');
    $run(1, ...$review);
    unlink($root.'/wrong-worker');
    touch($marker);
    $run(1, ...$review);
    check(file_exists($marker), 'Review removed a recovery marker.');
    unlink($marker);
    $transaction = dirname($marker).'/transaction-'.$job;
    mkdir($transaction, 0700);
    $run(1, ...$review);
    rmdir($transaction);
    touch($root.'/fail-baseline');
    $run(1, ...$review);
    unlink($root.'/fail-baseline');
    foreach (['composer.json', 'vendor/runtime.txt', 'packages/Local/baseline.txt'] as $path) {
        $original = file_get_contents($root.'/'.$path);
        file_put_contents($root.'/'.$path, $original.' ');
        $run(1, ...$review);
        file_put_contents($root.'/'.$path, $original);
    }
    $backup = $root.'/storage/app/security-auditor/backups/'.$job.'/vendor/runtime.txt';
    file_put_contents($backup, 'invalid');
    $run(1, ...$review);
    file_put_contents($backup, '1.0.0');
    chmod($root.'/vendor/runtime.txt', 0644);
    $run(1, ...$review);
    chmod($root.'/vendor/runtime.txt', 0664);
    foreach ([null, time()] as $reserved) {
        $queueId = DB::table('jobs')->insertGetId(['queue' => WorkerReadiness::QUEUE, 'payload' => '{}',
            'reserved_at' => $reserved, 'attempts' => 1, 'available_at' => time() + 60, 'created_at' => time()]);
        $run(1, ...$review);
        check(DB::table('jobs')->where('id', $queueId)->delete() === 1, 'Review altered conflicting queue work.');
    }
    $workerLock = Illuminate\Support\Facades\Cache::lock('security-auditor:production-worker', 60);
    check($workerLock->get(), 'Fixture could not simulate active consumer lock.');
    $run(1, ...$review);
    $workerLock->release();
    $run(0, 'fixture-held-review', $job, '--confirm-quiesced', '--inspect-pre-mutation');
    check($history($job)->status === 'running', 'Read-only review changed history.');
    $run(0, ...$review);
    $saved = $history($job);
    check($saved->status === 'stopped' && $saved->finished_at !== null && $saved->backup_id === $job
        && $saved->verification['pre_mutation_review']['incident_reference'] === 'INC-103'
        && $saved->verification['pre_mutation_review']['health']['status'] === 'passed'
        && is_file($root.'/storage/framework/down'), 'Acknowledgement did not retain history, audit evidence or maintenance.');
    $run(1, ...$review);
    chmod($root.'/vendor/runtime.txt', 0644);
    $fresh = $submit();
    $run(0, ...$work);
    check($history($fresh)->status === 'completed' && file_get_contents($root.'/vendor/runtime.txt') === '1.0.1'
        && $history($job)->status === 'stopped', 'Fresh remediation failed or rewrote acknowledged history.');

    if (getenv('AUDITOR_TEST_PERMISSION_GUIDE') === '1') {
        $checksBefore = $GLOBALS['checks'];
        $guide = file_get_contents(dirname(__DIR__).'/docs/installation-and-upgrade.md');
        check(preg_match('/^auditor_permissions\(\) \{.*?^PHP\R\}$/ms', $guide, $function) === 1
            && str_contains($function[0], 'exit(1);'), 'Documented permission helper could not be extracted.');
        file_put_contents($root.'/permissions.sh', $function[0]."\n".'auditor_permissions "$@"'."\n");
        $permissionRun = static function (int $expected, array $args = [], ?string $reply = null) use ($root): string {
            $command = ['bash', $root.'/permissions.sh', ...$args];
            if ($reply !== null) {
                $command = ['script', '-qec', implode(' ', array_map('escapeshellarg', $command)), '/dev/null'];
            }
            $process = new Process($command, $root, ['APP_ENV' => 'production'], $reply, 20);
            $exit = $process->run();
            $output = $process->getOutput().$process->getErrorOutput();
            check($exit === $expected, 'Documented permission helper exit '.$exit.' expected '.$expected.': '.$output);
            return $output;
        };
        $modes = static function (string $path) use ($root): int {
            clearstatcache(true, $root.'/'.$path);
            return fileperms($root.'/'.$path) & 07777;
        };
        $paths = ['vendor/runtime.txt' => 0664, 'packages/Local' => 02775, 'packages/Local/baseline.txt' => 0775];
        foreach ($paths as $path => $mode) chmod($root.'/'.$path, $mode);
        $lockHash = hash_file('sha256', $root.'/composer.lock');
        $apply = ['--apply', '--confirm-quiesced'];
        $output = $permissionRun(1);
        check(str_contains($output, '3 grant group/other write access') && str_contains($output, 'packages/Local/baseline.txt'),
            'Inspection missed a linked package or incorrect mode: '.$output);
        $permissionRun(1, ['--apply']);
        $permissionRun(1, $apply);
        check(str_contains($permissionRun(1, $apply, "CANCEL\n"), 'Cancelled'), 'Declining correction did not cancel.');
        link($root.'/vendor/runtime.txt', $root.'/outside-inventory');
        $permissionRun(1, $apply, "REMOVE-WRITE\n");
        unlink($root.'/outside-inventory');
        touch($marker);
        $permissionRun(1, $apply, "REMOVE-WRITE\n");
        check(is_file($marker), 'Permission helper removed the pending marker.');
        unlink($marker);
        $queueId = DB::table('jobs')->insertGetId(['queue' => WorkerReadiness::QUEUE, 'payload' => '{}',
            'reserved_at' => time(), 'attempts' => 1, 'available_at' => time(), 'created_at' => time()]);
        check(str_contains($permissionRun(1, $apply, "REMOVE-WRITE\n"), 'Outstanding remediation work'), 'Reserved job did not block correction.');
        DB::table('jobs')->where('id', $queueId)->delete();
        touch($root.'/wrong-worker');
        $permissionRun(1, $apply, "REMOVE-WRITE\n");
        unlink($root.'/wrong-worker');
        $workerLock = Illuminate\Support\Facades\Cache::lock('security-auditor:production-worker', 60);
        check($workerLock->get(), 'Permission fixture could not hold worker lock.');
        $permissionRun(1, $apply, "REMOVE-WRITE\n");
        $workerLock->release();
        foreach ($paths as $path => $mode) check($modes($path) === $mode, 'An inspection or refusal changed '.$path);
        $permissionRun(0, $apply, "REMOVE-WRITE\n");
        $permissionRun(0);
        foreach ($paths as $path => $mode) check($modes($path) === ($mode & ~0022), 'Correction changed unexpected bits for '.$path);
        check($lockHash === hash_file('sha256', $root.'/composer.lock') && is_link($root.'/vendor/fixture/local')
            && is_file($root.'/storage/framework/down'), 'Correction changed Composer or maintenance evidence.');
        echo 'Documented runtime permission helper passed '.($GLOBALS['checks'] - $checksBefore)." checks.\n";
    }

    $reset();
    $rejectHistory('completed');
    $uncertain = $submit();
    $output = $run(1, ...$work);
    DB::unprepared('DROP TRIGGER fixture_history_failure');
    check(preg_match('/RemediateComposer.*FAIL/', $output) === 1 && !str_contains($output, 'fixture-sql-private')
        && $history($uncertain)->status === 'running' && $history($uncertain)->finished_at === null
        && file_exists($marker) && file_get_contents($root.'/vendor/runtime.txt') === '1.0.1',
        'A post-mutation history failure misreported the outcome or cleared its recovery evidence.');
    $run(1, 'security:recovery-reconcile', $uncertain, '--confirm-quiesced', '--inspect-pre-mutation');

    echo 'Production Artisan and database queue integration passed ('.$GLOBALS['checks'].' checks, '
        .($mysql === null ? 'SQLite' : 'MySQL strict').").\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    $failed = true;
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($root);
    if ($mysql !== null) $mysql->exec('DROP DATABASE '.$database);
}
exit(isset($failed) ? 1 : 0);
