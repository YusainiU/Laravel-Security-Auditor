<?php

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\{DB, Facade, Schema};
use Simplydigital\SecurityAuditor\Commands\HistoryAcknowledgeCommand;
use Simplydigital\SecurityAuditor\Reporting\DependencySnapshot;
use Symfony\Component\Console\Tester\CommandTester;

$root = sys_get_temp_dir().'/auditor-ack-'.bin2hex(random_bytes(12));
register_shutdown_function(static function () use ($root): void {
    if (!is_dir($root)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
});

function base_path(string $path = ''): string { return $GLOBALS['root'].($path === '' ? '' : '/'.$path); }
function storage_path(string $path): string { return base_path('storage/'.$path); }
function config(string $key): mixed {
    return $key === 'security-auditor.orchestration.service_uid' && !$GLOBALS['denied'] ? posix_geteuid() : null;
}
function app(): object {
    return new class {
        public function runningInConsole(): bool { return true; }
        public function environment(string $name): bool { return false; }
        public function isDownForMaintenance(): bool { return true; }
    };
}

$container = new class extends Container {
    public function runningUnitTests(): bool { return true; }
};
Container::setInstance($container);
$capsule = new Manager($container);
$capsule->addConnection(['driver'=>'sqlite','database'=>':memory:']);
$container->instance('db', $capsule->getDatabaseManager());
$container->bind('db.schema', fn () => $capsule->getConnection()->getSchemaBuilder());
Facade::setFacadeApplication($container);
(require __DIR__.'/../database/migrations/2026_12_08_000001_create_history_acknowledgements.php')->up();
Schema::create('security_auditor_remediations', function ($table): void {
    $table->uuid('id')->primary();
    $table->string('scanner');
    $table->string('status');
    $table->string('message');
});

$id = '12345678-1234-1234-1234-123456789abc';
$backup = storage_path('app/security-auditor/backups/baseline');
mkdir($backup, 0700, true);
mkdir(storage_path('app/security-auditor/live-recovery'), 0700);
touch(storage_path('app/security-auditor/deployment.lock'));
mkdir(base_path('vendor'), 0700);
file_put_contents(base_path('vendor/example.php'), '<?php return true;');
foreach (['composer.json'=>'{}', 'composer.lock'=>'{"packages":[]}'] as $file=>$contents) {
    file_put_contents(base_path($file), $contents);
    file_put_contents($backup.'/'.$file, $contents);
    $checksums[$file] = hash('sha256', $contents);
}
file_put_contents($backup.'/checksums.json', json_encode($checksums, JSON_THROW_ON_ERROR));
(new DependencySnapshot())->create(base_path('vendor'), $backup);

$message = 'Historical rollback stopped';
$original = ['id'=>$id, 'scanner'=>'composer-rollback', 'status'=>'stopped', 'message'=>$message];
DB::table('security_auditor_remediations')->insert($original);
$args = ['id'=>$id, 'backup'=>'baseline', '--message-sha256'=>hash('sha256', $message),
    '--reason'=>'Verified review fixture', '--confirm-quiesced'=>true];
$run = static function (array $input, int $expected) use ($container): void {
    $command = new HistoryAcknowledgeCommand();
    $command->setLaravel($container);
    $tester = new CommandTester($command);
    if ($tester->execute($input, ['interactive'=>false]) !== $expected) {
        throw new RuntimeException('Unexpected acknowledgement outcome '.$tester->getDisplay());
    }
};

$denied = true;
$run($args, 1);
$denied = false;
$run(array_replace($args, ['--message-sha256'=>str_repeat('f', 64)]), 1);
file_put_contents(base_path('vendor/example.php'), '<?php return false;');
$run($args, 1);
file_put_contents(base_path('vendor/example.php'), '<?php return true;');
$run($args, 0);
$run($args, 0);
$run(array_replace($args, ['--reason'=>'Different review']), 1);
$rows = DB::table('security_auditor_history_acknowledgements')->get();
if ($rows->count() !== 1 || $rows[0]->original_message !== $message || $rows[0]->reason !== $args['--reason']
    || (array) DB::table('security_auditor_remediations')->first() !== $original) {
    throw new RuntimeException('Acknowledgement did not preserve history and original evidence.');
}
echo "PASS: acknowledgement authorization, evidence, replay and history preservation\n";
