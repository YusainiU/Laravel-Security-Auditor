<?php
require_once __DIR__.'/../src/Reporting/ComposerEnvironment.php';
use Simplydigital\SecurityAuditor\Reporting\ComposerEnvironment;
foreach (['COMPOSER','COMPOSER_VENDOR_DIR','COMPOSER_IGNORE_PLATFORM_REQS','COMPOSER_NO_AUDIT','COMPOSER_NO_DEV'] as $key) putenv($key.'=test');
putenv('COMPOSER_AUTH={}');
$_SERVER['COMPOSER_ROOT_VERSION']='test';
$_ENV['COMPOSER_SKIP_SCRIPTS']='test';
putenv('GIT_TERMINAL_PROMPT=1');
putenv('GIT_SSH_COMMAND=ssh');
putenv('SSH_ASKPASS_REQUIRE=force');
$env = ComposerEnvironment::sanitized();
if ($env['GIT_TERMINAL_PROMPT'] !== '0'
    || $env['GIT_SSH_COMMAND'] !== 'ssh -o BatchMode=yes -o ConnectTimeout=10 -o ServerAliveInterval=15 -o ServerAliveCountMax=2'
    || $env['SSH_ASKPASS_REQUIRE'] !== 'never'
    || $env['GIT_ASKPASS'] !== false
    || $env['SSH_ASKPASS'] !== false
) {
    throw new RuntimeException('Git authentication interaction policy failed');
}
foreach (['COMPOSER','COMPOSER_VENDOR_DIR','COMPOSER_IGNORE_PLATFORM_REQS','COMPOSER_NO_AUDIT','COMPOSER_NO_DEV','COMPOSER_ROOT_VERSION','COMPOSER_SKIP_SCRIPTS'] as $key) {
    if (($env[$key] ?? null) !== false) throw new RuntimeException('Override not removed: '.$key);
}
if (($env['COMPOSER_AUTH'] ?? null) !== false || $env['COMPOSER_NO_INTERACTION'] !== '1') {
    throw new RuntimeException('Authentication or interaction policy failed');
}
echo "Composer environment smoke checks passed\n";
