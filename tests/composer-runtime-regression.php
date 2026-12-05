<?php
require $argv[1] ?? __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../src/Reporting/ComposerRuntime.php';
use Simplydigital\SecurityAuditor\Reporting\ComposerRuntime;

$root = sys_get_temp_dir().'/auditor-runtime-'.bin2hex(random_bytes(12));
mkdir($root,0700);
$binary = $root.'/composer-fixture';
try {
    foreach ([
        ['OK',0,'reported_clean'],
        ['FAIL',1,'security_review_required'],
        ['WARNING',0,'security_review_required'],
        ['unrecognized',0,'inconclusive'],
        ['OK',1,'reported_clean_with_warnings'],
        ['WARNING',1,'security_review_required'],
        ['unrecognized',1,'inconclusive'],
    ] as [$status,$exit,$expected]) {
        $script = "#!/bin/sh\ncase \"$*\" in\n*--version*) echo 'Composer version 2.11.1 2026-01-01'; exit 0;;\nesac\n";
        $script .= "echo 'Checking Composer and its dependencies for vulnerabilities: ".$status."'\nexit ".$exit."\n";
        file_put_contents($binary,$script);
        chmod($binary,0700);
        if (ComposerRuntime::version($binary,$root,[]) !== '2.11.1' || ComposerRuntime::diagnose($binary,$root,[]) !== $expected) {
            throw new RuntimeException('Runtime diagnostic regression: '.$expected);
        }
    }
    echo "Composer runtime diagnostic regression: 7 cases passed.\n";
} finally {
    if (is_file($binary)) unlink($binary);
    rmdir($root);
}
