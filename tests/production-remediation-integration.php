<?php

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\{Facade, Schema};
use Illuminate\Support\Str;
use Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization;
use Simplydigital\SecurityAuditor\Jobs\RemediateComposer;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\{ApplicationVerification, PreviewScope, ProductionRemediation, ResolutionPlan};
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;

function app(?string $class = null): object
{
    return $class === null ? Container::getInstance() : Container::getInstance()->make($class);
}
function config(string $key, mixed $default = null): mixed
{
    return $GLOBALS['settings'][$key] ?? $default;
}
function base_path(string $relative = ''): string
{
    return $GLOBALS['fixture'].($relative === '' ? '' : '/'.$relative);
}
function storage_path(string $relative): string
{
    return base_path('storage/'.$relative);
}
function now(): DateTimeImmutable
{
    return new DateTimeImmutable();
}
function auth(): object
{
    return new class {
        public function guard(): self { return $this; }
        public function getProvider(): self { return $this; }
        public function retrieveById(string $id): ?object { return $GLOBALS['user']; }
    };
}
function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function refuses(callable $operation): void
{
    try { $operation(); } catch (RuntimeException) { return; }
    throw new RuntimeException('Expected production refusal.');
}

$root = sys_get_temp_dir().'/lsa-production-'.bin2hex(random_bytes(12));
mkdir($root, 0700);
$fixture = $root;
$container = new class extends Container {
    public function environment(string $name): bool { return $name === 'production'; }
    public function runningInConsole(): bool { return true; }
    public function isDownForMaintenance(): bool { return is_file(storage_path('framework/down')); }
};
Container::setInstance($container);
Facade::setFacadeApplication($container);
$capsule = new Manager($container);
$capsule->addConnection(['driver'=>'sqlite', 'database'=>':memory:']);
$capsule->bootEloquent();
$container->bind('db.schema', fn () => $capsule->getConnection()->getSchemaBuilder());
$container->instance('cache', new Repository(new ArrayStore()));
$container->instance(\Illuminate\Contracts\Auth\Access\Gate::class, new class {
    public function has(string $ability): bool { return $GLOBALS['productionGateDefined']; }
    public function forUser(object $user): object {
        return new class ($user) {
            public function __construct(private object $user) {}
            public function allows(string $ability): bool { return in_array($ability, $this->user->abilities, true); }
        };
    }
});
$container->singleton(ProductionRemediation::class);

try {
    Schema::create('security_auditor_remediations', function ($table) {
        $table->uuid('id')->primary();
        foreach (['user_id','scanner','status','source_backup_id','backup_id','message','verification','package_changes'] as $name) {
            $table->text($name)->nullable();
        }
        foreach (['before_count', 'after_count', 'recovery_count'] as $name) $table->integer($name)->nullable();
        $table->timestamp('started_at')->nullable();
        $table->timestamp('finished_at')->nullable();
        $table->timestamps();
    });

    $settings = [
        'security-auditor.remediation.enabled'=>true,
        'security-auditor.remediation.allow_production'=>true,
        'security-auditor.remediation.production_worker_uid'=>(string) posix_geteuid(),
        'security-auditor.remediation.production_health_command'=>'security-health:fixture',
        'security-auditor.executables.composer'=>base_path('composer-fixture'),
        'queue.connections.database.driver'=>'database',
        'queue.connections.database.retry_after'=>2000,
        'cache.default'=>'database',
        'cache.stores.database.driver'=>'database',
    ];
    $user = (object) ['abilities'=>['run-security-audit','run-security-remediation','run-production-security-remediation']];
    $productionGateDefined = true;
    $policy = new RemediationAuthorization();
    check($policy->allows($user), 'Production gate rejected a valid administrator.');
    $productionGateDefined = false;
    check(!$policy->allows($user), 'Undefined production gate passed.');
    $productionGateDefined = true;
    check(!$policy->allows((object) ['abilities'=>['run-security-audit','run-security-remediation']]), 'Base gates bypassed production gate.');

    foreach (['vendor/composer','storage/framework','storage/app/security-auditor/backups',
        'storage/app/security-auditor/composer','storage/app/security-auditor/composer-cache'] as $dir) {
        mkdir(base_path($dir), 0700, true);
    }
    touch(storage_path('app/security-auditor/deployment.lock'));
    file_put_contents(base_path('composer.json'), '{"name":"fixture/app"}');
    file_put_contents(base_path('artisan'), <<<'HEALTH'
<?php
if (($argv[1] ?? '') !== 'security-health:fixture') exit(2);
$lock = json_decode(file_get_contents('composer.lock'), true, 512, JSON_THROW_ON_ERROR);
file_put_contents('health.log', $lock['packages'][0]['version']."\n", FILE_APPEND);
exit(is_file('fail-updated-health') && $lock['packages'][0]['version'] === '1.0.1' ? 1 : 0);
HEALTH);
    file_put_contents(base_path('composer-fixture'), '#!'.PHP_BINARY."\n".<<<'COMPOSER'
<?php
$lock = json_decode(file_get_contents('composer.lock'), true, 512, JSON_THROW_ON_ERROR);
if (in_array('audit', $argv, true)) {
    $findings = $lock['packages'][0]['version'] === '1.0.0' ? ['fixture/dependency'=>[['advisoryId'=>'local-fixture']]] : [];
    echo json_encode(['advisories'=>$findings]);
    exit($findings ? 1 : 0);
}
if (in_array('update', $argv, true)) {
    if (in_array('--dry-run', $argv, true)) {
        echo "Lock file operations: 0 installs, 1 update, 0 removals\n";
        echo "  - Upgrading fixture/dependency (1.0.0 => 1.0.1)\n";
        exit(0);
    }
    if (!in_array('--no-install', $argv, true)) exit(9);
    $lock['packages'][0]['version'] = '1.0.1';
    file_put_contents('composer.lock', json_encode($lock));
    exit(0);
}
if (in_array('install', $argv, true)) {
    file_put_contents('vendor/composer/installed.json', json_encode(['dev'=>false, 'packages'=>$lock['packages']]));
    file_put_contents('vendor/runtime.txt', $lock['packages'][0]['version']);
    exit(0);
}
exit(in_array('check-platform-reqs', $argv, true) ? 0 : 9);
COMPOSER);
    chmod(base_path('composer-fixture'), 0700);
    $before = [
        ['name'=>'fixture/dependency', 'version'=>'1.0.0'],
        ['name'=>'simplydigital/laravel-security-auditor', 'version'=>'1.0.0'],
    ];
    $reset = function () use ($before): void {
        file_put_contents(base_path('composer.lock'), json_encode(['packages'=>$before, 'packages-dev'=>[]]));
        file_put_contents(base_path('vendor/composer/installed.json'), json_encode(['dev'=>false, 'packages'=>$before]));
        file_put_contents(base_path('vendor/runtime.txt'), '1.0.0');
    };
    $reset();
    $window = app(ProductionRemediation::class);
    refuses(fn () => $window->run(false, static fn () => 0));
    file_put_contents(storage_path('framework/down'), '{}');
    $settings['app.maintenance.driver'] = 'cache';
    refuses(fn () => $window->run(false, static fn () => 0));
    $settings['app.maintenance.driver'] = 'file';
    $settings['security-auditor.remediation.production_worker_uid'] = posix_geteuid() + 1;
    refuses(fn () => $window->run(false, static fn () => 0));
    $settings['security-auditor.remediation.production_worker_uid'] = (string) posix_geteuid();
    refuses(fn () => $window->run(true, static fn () => 0));
    $settings['security-auditor.remediation.production_scheduled'] = true;
    check($window->run(true, static fn () => 0) === 0, 'Explicit scheduled opt-in did not work.');
    refuses(fn () => $window->run(false, fn () => $window->work('operation', function () use ($window) {
        $window->assertActive('different-operation');
        return 0;
    })));
    refuses(fn () => $window->run(false, fn () => $window->work('operation', function () use ($window) {
        file_put_contents(storage_path('framework/down'), '{"new":true}');
        $window->assertActive('operation');
        return 0;
    })));
    check(!ApplicationVerification::acceptable(['status'=>'disabled']), 'Production accepted disabled health.');
    file_put_contents(storage_path('framework/down'), '{}');

    $submit = function (): RemediateComposer {
        $id = (string) Str::uuid();
        $record = new Remediation();
        $record->forceFill(['id'=>$id, 'user_id'=>'1', 'scanner'=>'composer', 'status'=>'queued'])->saveOrFail();
        return new RemediateComposer($id, '1', RemediateComposer::fingerprint(),
            PreviewScope::fingerprint(['fixture/dependency'=>[]]),
            ResolutionPlan::fingerprint(['fixture/dependency'=>['before'=>'1.0.0', 'after'=>'1.0.1']]));
    };
    $run = fn ($job) => $window->run(false, fn () => $window->work($job->id, function () use ($job): int {
        $job->handle(new DependencyScanner());
        return 0;
    }));
    $status = fn ($job) => Remediation::query()->findOrFail($job->id)->status;
    $job = $submit();
    $job->handle(new DependencyScanner());
    check($status($job) === 'refused', 'A raw queue process ran production mutation.');

    $job = $submit();
    $settings['security-auditor.remediation.production_health_command'] = 'untrusted-command';
    $run($job);
    check($status($job) === 'stopped' && file_get_contents(base_path('vendor/runtime.txt')) === '1.0.0',
        'Production mutated without a configured health check.');
    $settings['security-auditor.remediation.production_health_command'] = 'security-health:fixture';

    mkdir(base_path('vendor/fixture'), 0700);
    mkdir(base_path('local-target'), 0700);
    symlink('../../local-target', base_path('vendor/fixture/local-target'));
    $job = $submit();
    $fingerprint = RemediateComposer::fingerprint();
    $run($job);
    $record = Remediation::query()->findOrFail($job->id);
    check($record->status === 'stopped' && str_contains($record->message, 'Unsupported Composer package link')
        && str_contains($record->message, 'No dependency changes applied.')
        && !str_contains($record->message, 'local-target'), 'Worker did not record a sanitized snapshot failure category.');
    check(RemediateComposer::fingerprint() === $fingerprint && file_get_contents(base_path('vendor/runtime.txt')) === '1.0.0'
        && !is_file(storage_path('app/security-auditor/live-recovery/pending.json')), 'Snapshot refusal mutated dependencies or started recovery.');
    unlink(base_path('vendor/fixture/local-target'));
    rmdir(base_path('vendor/fixture'));

    $mode = fileperms(base_path('vendor/runtime.txt')) & 0777;
    chmod(base_path('vendor/runtime.txt'), $mode | 0020);
    $job = $submit();
    $run($job);
    $record = Remediation::query()->findOrFail($job->id);
    check($record->status === 'stopped' && $record->backup_id === $job->id
        && str_contains($record->message, 'group or other write')
        && str_contains($record->message, 'fresh preview and approval')
        && !str_contains($record->message, 'runtime.txt'), 'Worker did not record the sanitized runtime permission refusal.');
    $backups = storage_path('app/security-auditor/backups');
    (new \Simplydigital\SecurityAuditor\Reporting\DependencySnapshot())->verify($backups.'/'.$record->backup_id);
    check(RemediateComposer::fingerprint() === $fingerprint && file_get_contents(base_path('vendor/runtime.txt')) === '1.0.0'
        && !is_file(storage_path('app/security-auditor/live-recovery/pending.json'))
        && is_file(storage_path('framework/down')), 'Runtime permission refusal changed dependency or maintenance state.');
    chmod(base_path('vendor/runtime.txt'), $mode);
    $run($job);
    check($status($job) === 'stopped' && RemediateComposer::fingerprint() === $fingerprint, 'Stopped approval ran again.');

    $job = $submit();
    $run($job);
    check($status($job) === 'completed', 'Approved production update did not complete: '.$status($job));
    check(file_get_contents(base_path('vendor/runtime.txt')) === '1.0.1', 'Updated vendor not present.');
    check(is_file(storage_path('app/security-auditor/backups/'.$job->id.'/checksums.json')), 'Backup missing.');
    check(!is_file(storage_path('app/security-auditor/live-recovery/pending.json')), 'Successful operation kept a pending marker.');

    $reset();
    touch(base_path('fail-updated-health'));
    $job = $submit();
    $run($job);
    check($status($job) === 'recovered', 'Failed health did not recover: '.$status($job));
    check(Remediation::hasBlockingHistory() && !Remediation::hasBlockingHistory($job->id), 'Restored operation did not block new submissions.');
    check(file_get_contents(base_path('vendor/runtime.txt')) === '1.0.0', 'Health failure did not restore baseline.');
    check(is_file(storage_path('app/security-auditor/live-recovery/pending.json')), 'Recovery evidence was cleared.');
    check(is_file(storage_path('framework/down')), 'Recovery reopened maintenance.');
    check(file(base_path('health.log'), FILE_IGNORE_NEW_LINES) === ['1.0.0','1.0.0','1.0.0','1.0.1','1.0.0','1.0.1','1.0.0'], 'Wrong health sequence.');
    echo "Production authorization, window, health, backup and recovery checks passed\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($root);
}
