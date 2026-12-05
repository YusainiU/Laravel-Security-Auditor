<?php
require __DIR__.'/../vendor/autoload.php';
use Simplydigital\SecurityAuditor\Reporting\{ComposerPathLinks,BackupFailure};
$root = sys_get_temp_dir().'/auditor-link-'.bin2hex(random_bytes(8));
mkdir($root,0700);
mkdir($root.'/app/vendor/example',0700,true);
mkdir($root.'/external',0700);
$link = $root.'/app/vendor/example/package';
try {
    if (!symlink('../../../external',$link)) throw new RuntimeException('Fixture link failed');
    try {
        (new ComposerPathLinks())->resolve($root.'/app/vendor','example/package');
        throw new LogicException('External link accepted');
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'Unsafe local package target') throw $e;
        if (!str_contains(BackupFailure::message($e),'Unsupported Composer package link')) throw new LogicException('Classification failed');
    }
    if (str_contains(BackupFailure::message(new RuntimeException('synthetic-secret')), 'synthetic-secret')) throw new LogicException('Diagnostic leak');
    echo "External package rejection and safe diagnostics passed.\n";
} finally {
    if (is_link($link)) unlink($link);
    foreach (['/app/vendor/example','/app/vendor','/app','/external',''] as $path) rmdir($root.$path);
}
