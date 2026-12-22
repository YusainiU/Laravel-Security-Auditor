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
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = sys_get_temp_dir().'/auditor-queue-'.bin2hex(random_bytes(12));
check(mkdir($root, 0700), 'Fixture unavailable.');

try {
    foreach (['bootstrap/cache', 'storage/framework', 'storage/app/security-auditor/backups',
        'storage/app/security-auditor/live-recovery', 'storage/app/security-auditor/composer',
        'storage/app/security-auditor/composer-cache', 'vendor/composer', 'routes'] as $dir) {
        mkdir($root.'/'.$dir, 0700, true);
    }
    touch($root.'/database.sqlite');
    touch($root.'/storage/app/security-auditor/deployment.lock');
    file_put_contents($root.'/bootstrap/paths.php', '<?php return '.var_export([
        realpath($argv[1]), dirname(__DIR__).'/src/',
    ], true).';');
    file_put_contents($root.'/bootstrap/app.php', <<<'PHP'
<?php
[$autoload, $source] = require __DIR__.'/paths.php';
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
    $app['config']->set([
        'app.env' => 'production',
        'app.debug' => false,
        'app.maintenance.driver' => 'file',
        'auth.providers.users.driver' => 'database',
        'auth.providers.users.table' => 'users',
        'database.default' => 'sqlite',
        'database.connections.sqlite.database' => $root.(is_file($root.'/unavailable-database') ? '/absent.sqlite' : '/database.sqlite'),
        'database.connections.sqlite.url' => null,
        'cache.default' => 'database',
        'cache.stores.database.connection' => 'sqlite',
        'cache.stores.database.lock_connection' => 'sqlite',
        'cache.stores.database.table' => 'cache',
        'cache.stores.database.lock_table' => 'cache_locks',
        'cache.prefix' => 'auditor-fixture',
        'queue.connections.database.connection' => 'sqlite',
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
        'security-auditor.remediation.production_worker_uid' => posix_geteuid(),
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
    $packages = [
        ['name' => 'fixture/dependency', 'version' => '1.0.0'],
        ['name' => 'simplydigital/laravel-security-auditor', 'version' => '1.0.0'],
    ];
    $reset = static function () use ($root, $packages): void {
        file_put_contents($root.'/composer.json', '{"name":"fixture/queue"}');
        file_put_contents($root.'/composer.lock', json_encode(['packages' => $packages, 'packages-dev' => []]));
        file_put_contents($root.'/vendor/composer/installed.json', json_encode(['packages' => $packages, 'dev' => false]));
        file_put_contents($root.'/vendor/runtime.txt', '1.0.0');
    };
    $reset();
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $run = static function (int $expected, string ...$args) use ($root): void {
        $command = new Process([PHP_BINARY, $root.'/artisan', ...$args, '--no-interaction', '--no-ansi'], $root, [
            'APP_ENV' => 'production',
            'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php',
            'APP_PACKAGES_CACHE' => $root.'/bootstrap/cache/packages.php',
            'APP_SERVICES_CACHE' => $root.'/bootstrap/cache/services.php',
        ], null, 30);
        $actual = $command->run();
        check($actual === $expected, implode(' ', $args)." returned {$actual}: ".$command->getOutput().$command->getErrorOutput());
    };
    $run(0, 'migrate', '--force');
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
    Illuminate\Support\Facades\Artisan::call('security:doctor');
    $doctor = Illuminate\Support\Facades\Artisan::output();
    check(preg_match('/Dependency snapshot preflight\s*\|\s*PASS/', $doctor) === 1
        && preg_match('/Runtime dependency permissions and ownership\s*\|\s*PASS/', $doctor) === 1,
        'Doctor did not report passing snapshot and runtime preflights.');
    $mode = fileperms($root.'/vendor/runtime.txt') & 0777;
    chmod($root.'/vendor/runtime.txt', $mode | 0020);
    check(Illuminate\Support\Facades\Artisan::call('security:doctor') === 1, 'Doctor accepted unsafe production dependency permissions.');
    $doctor = Illuminate\Support\Facades\Artisan::output();
    check(preg_match('/Dependency snapshot preflight\s*\|\s*PASS/', $doctor) === 1
        && preg_match('/Runtime dependency permissions and ownership\s*\|\s*FAIL/', $doctor) === 1
        && str_contains($doctor, 'group or other write access') && !str_contains($doctor, 'runtime.txt')
        && scandir($root.'/storage/app/security-auditor/backups') === ['.', '..']
        && (fileperms($root.'/vendor/runtime.txt') & 0777) === ($mode | 0020), 'Doctor wrote a backup, modified permissions or exposed private details.');
    chmod($root.'/vendor/runtime.txt', $mode);
    touch($root.'/unavailable-database');
    $run(1, 'security-health:database');
    unlink($root.'/unavailable-database');
    $run(0, 'security-health:database');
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
    $work = ['security:remediation-work', '--confirm-quiesced'];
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
    $run(0, ...$review);
    check(!is_file($marker) && $history($job)->status === 'reconciled'
        && $history($job)->verification['production_restore_review']['health']['status'] === 'passed', 'Review was not recorded and settled.');
    check(is_file($root.'/storage/framework/down'), 'Restore review opened maintenance.');
    check(is_file(dirname($marker).'/transaction-'.$job.'/plan.json'), 'Restore review deleted the transaction evidence.');
    $run(1, ...$review);
    $run(0, ...$work);
    echo "Production Artisan and database queue integration passed.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    $failed = true;
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($root);
}
exit(isset($failed) ? 1 : 0);
