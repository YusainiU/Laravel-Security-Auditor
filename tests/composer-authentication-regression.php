<?php

require_once __DIR__.'/../src/Reporting/ComposerAuthentication.php';

use Simplydigital\SecurityAuditor\Reporting\ComposerAuthentication;

$home = sys_get_temp_dir().'/auditor-auth-test-'.bin2hex(random_bytes(12));
if (!mkdir($home, 0700)) {
    throw new RuntimeException('Cannot create test directory.');
}
$path = $home.'/auth.json';
$check = static function (string $expected) use ($home): void {
    if (ComposerAuthentication::inspect($home) !== $expected) {
        throw new RuntimeException('Authentication safety regression: '.$expected);
    }
};
try {
    $check('absent');
    file_put_contents($path, '{"github-oauth":{"github.com":"synthetic-test-only"}}');
    chmod($path, 0600);
    $check('configured');
    chmod($path, 0644);
    $check('unsafe');
    chmod($path, 0600);
    file_put_contents($path, 'invalid');
    $check('invalid');
    file_put_contents($path, '[]');
    $check('invalid');
    file_put_contents($path, str_repeat('x', 1048577));
    $check('invalid');
    unlink($path);
    if (!symlink($home.'/missing', $path)) {
        throw new RuntimeException('Cannot create test symlink.');
    }
    $check('unsafe');
    echo "Composer authentication: 7 checks passed.\n";
} finally {
    if (is_link($path) || is_file($path)) {
        unlink($path);
    }
    rmdir($home);
}
