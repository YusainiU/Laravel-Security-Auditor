<?php
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/fixtures/orchestration-command-runtime.php';
use Illuminate\Container\Container;
use Simplydigital\SecurityAuditor\Commands\RemediateCommand;
use Symfony\Component\Console\Tester\CommandTester;

$container = new class extends Container {
    public function runningUnitTests(): bool { return true; }
    public function runningInConsole(): bool { return true; }
};
Container::setInstance($container);
$count=0;
$check=function(bool $ok,string $label) use (&$count) {
    if (!$ok) throw new RuntimeException($label);
    $count++;
};
$run=function(array $options,string $result,int $exit,array $calls,string $output) use ($container,$check) {
    CommandFixture::$calls=[];
    CommandFixture::$result=$result;
    $command=new RemediateCommand();
    $command->setLaravel($container);
    $tester=new CommandTester($command);
    $actual=$tester->execute($options,['interactive'=>false]);
    $check($actual===$exit,'Exit code '.json_encode($options).' '.$result);
    $check(CommandFixture::$calls===$calls,'Routing');
    $check(str_contains($tester->getDisplay(),$output),'Output');
    $check(!str_contains($tester->getDisplay(),'PRIVATE_FIXTURE_SECRET'),'Sanitization');
};
foreach ([[],['--check'=>true,'--inspect-request'=>true],['--check'=>true,'--run-once'=>true],['--inspect-request'=>true,'--run-once'=>true],['--check'=>true,'--inspect-request'=>true,'--run-once'=>true]] as $options) {
    $run($options,'throw',2,[],'Select exactly one explicit operation.');
}
foreach ([
    'check'=>['preflight_passed'=>0,'disabled'=>2,'identity_refused'=>2,'throw'=>2],
    'inspect-request'=>['no_request'=>0,'request_inspected'=>0,'identity_refused'=>2,'throw'=>2],
    'run-once'=>['no_request'=>0,'completed'=>0,'disabled'=>2,'identity_refused'=>2,'review_required'=>2,'shutdown_requested'=>2,'throw'=>2],
] as $mode=>$cases) {
    foreach ($cases as $result=>$exit) {
        $output=$result==='throw' ? match($mode) {
            'check'=>'preflight_unavailable',
            'inspect-request'=>'request_inspection_unavailable',
            default=>'review_required',
        } : $result;
        $run(['--'.$mode=>true],$result,$exit,[$mode],$output);
    }
}
echo "PASS: ".$count." command security assertions\n";
