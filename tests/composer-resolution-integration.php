<?php
use Simplydigital\SecurityAuditor\Reporting\ResolutionPlan;
use Simplydigital\SecurityAuditor\Reporting\RemediationSnapshot;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\ExecutableFinder;

if ($argc !== 2 || !is_file($argv[1])) throw new RuntimeException('Supply trusted Laravel vendor/autoload.php');
require $argv[1];
foreach (['ResolutionPlan','RemediationSnapshot','ComposerEnvironment'] as $file) require __DIR__.'/../src/Reporting/'.$file.'.php';
$root = sys_get_temp_dir().'/auditor-solver-'.bin2hex(random_bytes(12));
if (!mkdir($root,0700)) throw new RuntimeException('Cannot create fixture');
function cleanup(string $path): void {
    if (is_dir($path) && !is_link($path)) {
        foreach (scandir($path) as $name) if ($name!=='.' && $name!=='..') cleanup($path.'/'.$name);
        rmdir($path);
    } else unlink($path);
}
function check(bool $ok): void { if (!$ok) throw new LogicException('Assertion failed'); }
try {
    mkdir($root.'/home',0700);
    mkdir($root.'/cache',0700);
    $binary = (new ExecutableFinder())->find('composer');
    if (!$binary) throw new RuntimeException('Composer unavailable');
    $env = \Simplydigital\SecurityAuditor\Reporting\ComposerEnvironment::sanitized();
    $env = array_replace($env,['COMPOSER_HOME'=>$root.'/home','COMPOSER_CACHE_DIR'=>$root.'/cache','COMPOSER_DISABLE_NETWORK'=>'1','COMPOSER_AUTH'=>false,'COMPOSER_NO_DEV'=>'0']);
    $run = function(array $args, string $ansi = '--no-ansi') use ($binary,$root,$env): string {
        $p = new Process([$binary,'--no-plugins','--no-scripts','--no-interaction',$ansi,...$args],$root,$env,null,60);
        $p->mustRun();
        return $p->getErrorOutput()."\n".$p->getOutput();
    };
    $manifest = function(array $versions) use ($root): void {
        $packages = array_map(fn($v)=>['name'=>'fixture/dependency','version'=>$v,'type'=>'metapackage'],$versions);
        file_put_contents($root.'/composer.json',json_encode(['name'=>'fixture/solver','require'=>['fixture/dependency'=>'^1.0'],'repositories'=>[['type'=>'package','package'=>$packages],['packagist.org'=>false]]],JSON_THROW_ON_ERROR));
    };
    $manifest(['1.0.0']);
    $run(['update','--no-install','--no-audit']);
    $manifest(['1.0.0','1.1.0']);
    $before = RemediationSnapshot::versions($root.'/composer.lock');
    $hash = hash_file('sha256',$root.'/composer.lock');
    $args = ['update','fixture/dependency','--with-all-dependencies','--minimal-changes','--no-install','--no-audit'];
    $plan = ResolutionPlan::fromDryRun($run([...$args,'--dry-run']));
    check(hash_file('sha256',$root.'/composer.lock')===$hash);
    echo "PASS actual Composer dry-run parsing\n";
    $colored = $run([...$args,'--dry-run'], '--ansi');
    check(str_contains($colored, "\x1b["));
    $operations = ResolutionPlan::operationsFromDryRun($colored);
    check(hash_equals($plan, ResolutionPlan::fingerprint($operations)));
    check(ResolutionPlan::display($operations) === '- Upgrading fixture/dependency (1.0.0 => 1.1.0)');
    check(hash_file('sha256',$root.'/composer.lock')===$hash);
    echo "PASS ANSI and plain Composer dry runs display and approve the same lock changes\n";
    $manifest(['1.0.0','1.2.0']);
    $changed = ResolutionPlan::fromDryRun($run([...$args,'--dry-run']));
    check(!hash_equals($plan,$changed) && hash_file('sha256',$root.'/composer.lock')===$hash);
    echo "PASS changed solver plan detected without lock mutation\n";
    $manifest(['1.0.0','1.1.0']);
    $run($args);
    $after = RemediationSnapshot::versions($root.'/composer.lock');
    ResolutionPlan::assertMatches($plan,$before,$after);
    check($after['fixture/dependency']==='1.1.0');
    echo "PASS actual resolved lock matches approved plan\n";
    $hash = hash_file('sha256',$root.'/composer.lock');
    check(ResolutionPlan::operationsFromDryRun($run([...$args,'--dry-run'])) === []);
    check(hash_file('sha256',$root.'/composer.lock')===$hash);
    echo "PASS actual Composer dry run with no lock changes\n";
} finally { cleanup($root); }
