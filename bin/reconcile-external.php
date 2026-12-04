<?php
// Run from a trusted separate source checkout, never from a web request.
if (PHP_SAPI !== 'cli' || $argc < 3) exit(2);
$appRoot = realpath($argv[1]);
if ($appRoot === false || !is_file($appRoot.'/vendor/autoload.php') || !is_file($appRoot.'/bootstrap/app.php')) exit(2);
$source = realpath(__DIR__.'/../src');
if ($source === false || str_starts_with($source.'/', $appRoot.'/')) exit(2);
if (!chdir($appRoot)) exit(2);
// Load only the reconciliation classes from the trusted external checkout.
$classes = [
    'Simplydigital\SecurityAuditor\Reporting\LiveDependencyRestore'=>'Reporting/LiveDependencyRestore.php',
    'Simplydigital\SecurityAuditor\Reporting\FinalizedRecoveryEvidence'=>'Reporting/FinalizedRecoveryEvidence.php',
    'Simplydigital\SecurityAuditor\Reporting\AbandonedDatabaseJob'=>'Reporting/AbandonedDatabaseJob.php',
    'Simplydigital\SecurityAuditor\Reporting\RecoveryQueueCleanup'=>'Reporting/RecoveryQueueCleanup.php',
    'Simplydigital\SecurityAuditor\Reporting\RecoveryFinalReview'=>'Reporting/RecoveryFinalReview.php',
    'Simplydigital\SecurityAuditor\Commands\RecoveryReconcileCommand'=>'Commands/RecoveryReconcileCommand.php',
];
spl_autoload_register(static function ($class) use ($classes,$source): void {
    if (isset($classes[$class])) require $source.'/'.$classes[$class];
}, true, true);
require $appRoot.'/vendor/autoload.php';
// Composer prepends its loader, so explicitly load the selected external classes.
foreach ($classes as $class=>$file) {
    if (class_exists($class,false)) {
        fwrite(STDERR,"Unexpected preloaded reconciliation class\n");
        exit(2);
    }
    require_once $source.'/'.$file;
}
$app = require $appRoot.'/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
$kernel->registerCommand($app->make(\Simplydigital\SecurityAuditor\Commands\RecoveryReconcileCommand::class));
$input = new \Symfony\Component\Console\Input\ArgvInput(array_merge([$argv[0],'security:recovery-reconcile'],array_slice($argv,2)));
$output = new \Symfony\Component\Console\Output\ConsoleOutput();
$status = $kernel->handle($input,$output);
$kernel->terminate($input,$status);
exit($status);
