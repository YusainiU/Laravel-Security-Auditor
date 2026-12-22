<?php
require __DIR__.'/../src/Reporting/RemediationSnapshot.php';
require __DIR__.'/../src/Reporting/ResolutionPlan.php';
use Simplydigital\SecurityAuditor\Reporting\ResolutionPlan;

function refuses(callable $fn): void {
    try { $fn(); } catch (RuntimeException) { return; }
    throw new LogicException('Expected refusal');
}
$output = "Lock file operations: 1 install, 1 update, 1 removal\n"
    ."  - Removing vendor/old (1.0.0)\n"
    ."  - Locking vendor/new (2.0.0)\n"
    ."  - Upgrading twig/twig (v3.31.0 => v3.31.1)\n"
    ."Package operations: 1 install, 1 update, 1 removal\n"
    ."  - Upgrading twig/twig (v3.31.0 => v3.31.1)\n";
$plan = ResolutionPlan::fromDryRun($output);
$before = ['vendor/old'=>'1.0.0','twig/twig'=>'v3.31.0'];
$after = ['vendor/new'=>'2.0.0','twig/twig'=>'v3.31.1'];
ResolutionPlan::assertMatches($plan,$before,$after);
refuses(fn()=>ResolutionPlan::assertMatches($plan,$before,array_merge($after,['vendor/extra'=>'1.0.0'])));
refuses(fn()=>ResolutionPlan::assertMatches($plan,$before,['vendor/new'=>'2.0.0','twig/twig'=>'v3.31.2']));
refuses(fn()=>ResolutionPlan::fromDryRun(str_replace('1 install, 1 update','2 installs, 1 update',$output)));
refuses(fn()=>ResolutionPlan::fromDryRun('Unrecognized output'));
refuses(fn()=>ResolutionPlan::fromDryRun('Nothing to modify in lock file'));
echo "Resolution plan smoke checks passed\n";
