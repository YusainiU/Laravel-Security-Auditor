<?php

// Real CLI commands and subprocesses with deterministic, offline advisory data.
require __DIR__.'/../vendor/autoload.php';

use Illuminate\Container\Container;
use Illuminate\Support\Facades\{Cache, Facade, Gate};
use Simplydigital\SecurityAuditor\Livewire\SecurityDashboard;
use Simplydigital\SecurityAuditor\Commands\{AuditCommand, FixCommand};
use Symfony\Component\Console\Tester\CommandTester;

$root = sys_get_temp_dir().'/auditor-scan-'.bin2hex(random_bytes(12));
if (!mkdir($root, 0700)) throw new RuntimeException('Fixture unavailable');
$container = new class extends Container {
    public function runningUnitTests(): bool { return true; }
};
function app(string $class): object { return $GLOBALS['container']->make($class); }
function base_path(string $file = ''): string { return $GLOBALS['root'].($file === '' ? '' : '/'.$file); }
function storage_path(string $file): string { return base_path(basename($file)); }
function auth(): object { return new class { public function check(): bool { return true; } }; }
function abort_unless(bool $ok, int $code): void { if (!$ok) throw new RuntimeException("Denied: $code"); }
function config(string $key): mixed {
    return match ($key) {
        'security-auditor.web_enabled'=>true,
        'security-auditor.executables.composer'=>base_path('composer-bin'),
        'security-auditor.executables.npm'=>base_path('npm'),
        'security-auditor.environment.npm_config_cache'=>base_path('private-cache'),
        default=>null,
    };
}
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    ++$GLOBALS['checks'];
}
function command(string $scanner, string $response, int $exit, bool $preview = false): string {
    file_put_contents(base_path('response'), $response);
    $command = $preview ? new FixCommand() : new AuditCommand();
    $command->setLaravel($GLOBALS['container']);
    $tester = new CommandTester($command);
    $actual = $tester->execute(['--'.$scanner=>true]);
    check($actual === $exit, "Expected $exit for $scanner, got $actual on $response");
    return $tester->getDisplay();
}
$checks = 0;
try {
    foreach (['node','npm','composer-bin'] as $name) {
        file_put_contents(base_path($name), <<<'SH'
#!/bin/sh
if [ "$1" = "--version" ]; then echo 11.19.1; exit 0; fi
if [ "$2" = "fix" ]; then
    [ "$npm_config_cache" = "$PWD/private-cache" ] || exit 3
    case "$*" in
        'audit fix --ignore-scripts --package-lock-only --dry-run'|'audit fix --ignore-scripts --package-lock-only --dry-run --json') ;;
        *) exit 4;;
    esac
    if [ -f fail ]; then echo SYNTHETIC_PRIVATE_OUTPUT >&2; exit 1; fi
    echo SYNTHETIC_PRIVATE_OUTPUT
    exit 0
fi
cat response
SH);
        chmod(base_path($name), 0700);
    }
    foreach (['package.json','package-lock.json','composer.lock'] as $name) file_put_contents(base_path($name), '{}');
    $npm = fn ($total, $records) => json_encode(['vulnerabilities'=>(object)$records,
        'metadata'=>['vulnerabilities'=>['total'=>$total]]], JSON_THROW_ON_ERROR);
    $package = ['@example/tool'=>['name'=>'@example/tool','severity'=>'high']];
    command('npm', $npm(0, []), 0);
    foreach (['unknown', '0', false, null, -1, 1, [], 0.25] as $bad) command('npm', $npm($bad, []), 2);
    foreach ([0, 2, '1'] as $bad) command('npm', $npm($bad, $package), 2);
    command('npm', $npm(1, ['tool'=>null]), 2);
    command('npm', $npm(1, ['tool'=>['name'=>'different']]), 2);
    command('npm', $npm(-1, []), 2, true);
    $output = command('npm', $npm(1, $package), 1);
    check(str_contains($output, '"@example/tool":'), 'npm package missing');
    $output = command('npm', $npm(1, $package), 0, true);
    check(str_contains($output, 'dry-run passed') && !str_contains($output, 'SYNTHETIC_PRIVATE_OUTPUT')
        && !str_contains($output, 'Composer'), 'npm preview diagnostics');
    // Exercise the real component action without requiring Livewire in CLI-only installs.
    if (!class_exists(\Livewire\Component::class)) {
        class AuditComponentStub {}
        class_alias(AuditComponentStub::class, \Livewire\Component::class);
    }
    Facade::setFacadeApplication($container);
    Cache::swap(new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore()));
    Gate::swap(new class {
        public function authorize(string $ability): void {
            if ($ability !== 'run-security-audit') throw new RuntimeException('Unexpected gate');
        }
    });
    $dashboard = new SecurityDashboard();
    foreach (['Dry-run completed.', 'npm dry-run returned exit 1.'] as $i=>$status) {
        if ($i) touch(base_path('fail'));
        $dashboard->previewRemediation('npm');
        check($dashboard->preview['status'] === $status, 'npm dashboard exit status');
        check(str_contains($dashboard->preview['output'], 'npm findings')
            && !str_contains($dashboard->preview['output'], 'SYNTHETIC_PRIVATE_OUTPUT')
            && $dashboard->previewNonce === null, 'npm dashboard disclosure or approval');
    }
    $failure = command('npm', $npm(1, $package), 2, true);
    check(str_contains($failure, 'Findings may remain') && !str_contains($failure, 'SYNTHETIC_PRIVATE_OUTPUT'), 'npm exit diagnostics');
    $output = command('composer', '{"advisories":{"demo/library":[{"title":"<info>Example</info>"}]}}', 1);
    check(str_contains($output, '"demo/library":') && str_contains($output, '<info>Example</info>'), 'Composer package or literal title missing');
    command('composer', '{"advisories":[]}', 0);
    command('composer', 'invalid', 2);
    foreach (['package.json','package-lock.json','composer.lock'] as $name) {
        check(file_get_contents(base_path($name)) === '{}', 'Manifest changed');
    }
    echo "PASS: $checks audit and preview checks\n";
} finally {
    foreach (glob($root.'/*') as $path) is_dir($path) ? rmdir($path) : unlink($path);
    rmdir($root);
}
