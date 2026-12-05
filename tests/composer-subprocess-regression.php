<?php
require $argv[1] ?? __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../src/Reporting/ComposerEnvironment.php';

use Symfony\Component\Process\Process;
use Simplydigital\SecurityAuditor\Reporting\ComposerEnvironment;

$old = getenv('COMPOSER_AUTH');
try {
    putenv('COMPOSER_AUTH=synthetic-test-only');
    $process = new Process([PHP_BINARY, '-r', 'exit(getenv("COMPOSER_AUTH") === false && getenv("COMPOSER_NO_INTERACTION") === "1" ? 0 : 1);'], null, ComposerEnvironment::sanitized(), null, 10);
    $process->run();
    if (!$process->isSuccessful()) {
        throw new RuntimeException('Subprocess environment isolation failed.');
    }
    echo "Composer subprocess credential isolation passed.\n";
} finally {
    putenv($old === false ? 'COMPOSER_AUTH' : 'COMPOSER_AUTH='.$old);
}
