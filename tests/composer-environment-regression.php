<?php

require_once __DIR__.'/../src/Reporting/ComposerEnvironment.php';

use Simplydigital\SecurityAuditor\Reporting\ComposerEnvironment;

$old = getenv('COMPOSER_AUTH');
try {
    putenv('COMPOSER_AUTH={"github-oauth":{"github.com":"synthetic-test-only"}}');
    $environment = ComposerEnvironment::sanitized();
    foreach (['COMPOSER_AUTH'=>false, 'COMPOSER'=>false, 'COMPOSER_NO_INTERACTION'=>'1', 'GIT_TERMINAL_PROMPT'=>'0'] as $key=>$expected) {
        if (!array_key_exists($key, $environment) || $environment[$key] !== $expected) {
            throw new RuntimeException('Unexpected sanitized environment setting: '.$key);
        }
    }
    if (str_contains(serialize($environment), 'synthetic-test-only')) {
        throw new RuntimeException('Credential value leaked into environment overrides.');
    }
    echo "Composer environment regression passed.\n";
} finally {
    putenv($old === false ? 'COMPOSER_AUTH' : 'COMPOSER_AUTH='.$old);
}
