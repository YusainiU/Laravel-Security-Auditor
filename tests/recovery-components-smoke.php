<?php
declare(strict_types=1);
require __DIR__.'/../src/Reporting/RecoveryComponents.php';
use Simplydigital\SecurityAuditor\Reporting\RecoveryComponents;
$base=['composer.json','composer.lock','vendor'];
if (RecoveryComponents::fromTargets([])!==$base) throw new RuntimeException('Legacy inventory mismatch');
if (RecoveryComponents::fromTargets(['packages/Z/demo','packages/A/demo'])!==[...$base,'packages/A/demo','packages/Z/demo']) throw new RuntimeException('Ordering mismatch');
$invalid=[['/packages/demo'],['packages/../demo'],['packages/a/./b'],['packages/a//b'],['vendor/demo'],['packages/a','packages/a'],['packages/a','packages/a/b'],['packages/a\\b'],['packages/a/'],['packages'],[123],['key'=>'packages/a'],array_fill(0,129,'packages/a'),['packages/'.str_repeat('a',513)]];
foreach ($invalid as $targets) {
    $refused=false;
    try { RecoveryComponents::fromTargets($targets); } catch (RuntimeException) { $refused=true; }
    if (!$refused) throw new RuntimeException('Unsafe inventory accepted');
}
echo "All ".(count($invalid)+2)." recovery component checks passed.\n";
