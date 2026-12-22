<?php

// Real CLI commands and subprocesses with deterministic, offline advisory data.
require __DIR__.'/../vendor/autoload.php';

use Illuminate\Container\Container;
use Illuminate\Support\Facades\{Cache, Facade, Gate};
use Simplydigital\SecurityAuditor\Livewire\SecurityDashboard;
use Simplydigital\SecurityAuditor\Reporting\ResolutionPlan;
use Simplydigital\SecurityAuditor\Commands\{AuditCommand, FixCommand};
use Symfony\Component\Console\Tester\CommandTester;

$root = sys_get_temp_dir().'/auditor-scan-'.bin2hex(random_bytes(12));
if (!mkdir($root, 0700)) throw new RuntimeException('Fixture unavailable');
$container = new class extends Container {
    public function runningUnitTests(): bool { return true; }
    public function environment(string $name): bool { return false; }
};
function app(?string $class = null): object { return $class === null ? $GLOBALS['container'] : $GLOBALS['container']->make($class); }
function base_path(string $file = ''): string { return $GLOBALS['root'].($file === '' ? '' : '/'.$file); }
function storage_path(string $file): string { return base_path(basename($file)); }
function auth(): object {
    return new class {
        public function check(): bool { return true; }
        public function id(): string { return '1'; }
        public function user(): object { return (object) ['id' => $this->id()]; }
    };
}
function abort_unless(bool $ok, int $code): void { if (!$ok) throw new RuntimeException("Denied: $code"); }
function config(string $key, mixed $default = null): mixed {
    return match ($key) {
        'security-auditor.web_enabled', 'security-auditor.remediation.enabled'=>true,
        'security-auditor.orchestration.enabled'=>$GLOBALS['orchestration'] ?? false,
        'queue.connections.database.driver'=>'database',
        'queue.connections.database.retry_after'=>2000,
        'security-auditor.executables.composer'=>base_path('composer-bin'),
        'security-auditor.executables.npm'=>base_path('npm'),
        'security-auditor.environment.npm_config_cache'=>base_path('private-cache'),
        default=>$default,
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
case " $* " in
    *" update "*)
        case " $* " in *" --dry-run "*) ;; *) exit 97;; esac
        cat solver-stderr >&2
        exit 0;;
    *" audit "*) cat response;;
    *) exit 98;;
esac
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
    Cache::swap(new class {
        private Illuminate\Cache\Repository $repository;
        public function __construct() {
            $this->repository = new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore());
        }
        public function store(): Illuminate\Cache\Repository { return $this->repository; }
        public function lock(string $name, int $seconds): Illuminate\Contracts\Cache\Lock {
            return $this->repository->getStore()->lock($name, $seconds);
        }
    });
    Gate::swap(new class {
        public function authorize(string $ability): void {
            if ($ability !== 'run-security-audit') throw new RuntimeException('Unexpected gate');
        }
        public function forUser(object $user): self { return $this; }
        public function allows(string $ability): bool { return true; }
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
    mkdir(base_path('vendor'), 0700);
    mkdir(base_path('vendor/composer'), 0700);
    file_put_contents(base_path('vendor/composer/installed.json'), '{"dev":false,"packages":[]}');
    file_put_contents(base_path('composer.json'), '{}');
    $advisories = '{"advisories":{"demo/library":[{"advisoryId":"TEST-1"}]}}';
    file_put_contents(base_path('response'), $advisories);
    $privateUrl = 'https://user:secret@private.example/repository';
    $colored = "\033[32mLock file operations: 0 installs, 1 update, 0 removals\033[39m\r\n"
        ."  - Upgrading \033[32mdemo/library\033[39m (\033[33m1.0.0\033[39m => \033[33m1.0.1\033[39m)\r\n"
        ."Package operations: 1 install, 0 updates, 0 removals\r\n"
        ."  - Installing unrelated/library (2.0.0)\r\n".$privateUrl."\n";
    file_put_contents(base_path('solver-stderr'), $colored);
    $dashboard->previewRemediation('composer');
    $display = isset($dashboard->preview['operations'])
        ? ResolutionPlan::display($dashboard->preview['operations']) : $dashboard->preview['output'];
    check($display === '- Upgrading demo/library (1.0.0 => 1.0.1)', 'Complete ANSI-colored lock plan must be displayed once');
    $fingerprint = ResolutionPlan::fingerprint(['demo/library'=>['before'=>'1.0.0', 'after'=>'1.0.1']]);
    check($dashboard->resolutionPlan === $fingerprint && $dashboard->previewNonce !== null, 'Approval matches the displayed plan');

    $output = command('composer', $advisories, 0, true);
    check(str_contains($output, 'Composer dry-run passed') && !str_contains($output, $privateUrl), 'CLI recognizes the colored plan without exposing raw output');

    $dashboard->preview = ['status' => 'Dry-run completed.', 'output' => 'Legacy preview'];
    foreach ([false, true] as $orchestration) {
        try {
            $dashboard->applyRemediation();
            check(false, 'Legacy preview without a complete display approved');
        } catch (RuntimeException $e) {
            check($e->getMessage() === 'Denied: 422', 'Legacy preview refused before queue or orchestration');
            check(Cache::store()->has('security-auditor:preview:'.$dashboard->previewNonce), 'Invalid display refused before approval consumption');
        }
    }
    $orchestration = false;

    $many = "Lock file operations: 0 installs, 201 updates, 0 removals\n";
    for ($i = 1; $i <= 201; $i++) {
        $many .= "  - Upgrading demo/library$i (1.0.0 => 1.0.1)\n";
    }
    file_put_contents(base_path('solver-stderr'), $many);
    $dashboard->previewRemediation('composer');
    $display = ResolutionPlan::display($dashboard->preview['operations']);
    check(substr_count($display, "\n") === 200 && str_contains($display, 'demo/library201 ')
        && $dashboard->previewNonce !== null, 'Approval covers the full list beyond 200 operations');

    foreach ([
        str_replace('1 update', '2 updates', $colored) => 'incomplete',
        "Lock file operations: 0 installs, 1 update, 0 removals\n  - Upgrading demo/library (1.0.0 => $privateUrl)\n" => 'unsupported',
        "Lock file operations: 0 installs, 1 update, 0 removals\n  - Upgrading demo/library (1.0.0 => 1.0.1) from $privateUrl\n" => 'unsupported',
        "Lock file operations: 0 installs, 2 updates, 0 removals\n  - Upgrading demo/library (1.0.0 => 1.0.1)\n  - Upgrading demo/library (1.0.0 => 1.0.1)\n" => 'repeated',
        "Solver diagnostic $privateUrl\n" => 'summary',
    ] as $invalid => $diagnostic) {
        file_put_contents(base_path('solver-stderr'), $invalid);
        $dashboard->previewRemediation('composer');
        check(str_contains(strtolower($dashboard->preview['output']), $diagnostic)
            && !str_contains(json_encode($dashboard->preview), $privateUrl)
            && !isset($dashboard->preview['operations']), 'Invalid plan gets a sanitized diagnostic');
        check($dashboard->previewNonce === null && $dashboard->previewFingerprint === null
            && $dashboard->resolutionPlan === null, 'Invalid plan cannot retain approval from previous run');
        try {
            $dashboard->applyRemediation();
            check(false, 'Incomplete plan approved');
        } catch (RuntimeException $e) {
            check($e->getMessage() === 'Denied: 422', 'Incomplete plan approval is denied');
        }
        $output = command('composer', $advisories, 2, true);
        check(str_contains(strtolower($output), $diagnostic) && !str_contains($output, $privateUrl), 'CLI reports the same safe diagnostic');
    }

    file_put_contents(base_path('solver-stderr'), "Nothing to modify in lock file\n");
    $dashboard->previewRemediation('composer');
    check($dashboard->preview['status'] === 'No Composer lockfile changes proposed.' && $dashboard->previewNonce === null, 'No-change preview cannot be approved');
    $output = command('composer', $advisories, 0, true);
    check(str_contains($output, 'No Composer lockfile changes proposed.'), 'CLI recognizes a no-change dry run');
    foreach (['package.json','package-lock.json','composer.lock'] as $name) {
        check(file_get_contents(base_path($name)) === '{}', 'Manifest changed');
    }
    echo "PASS: $checks audit and preview checks\n";
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    rmdir($root);
}
