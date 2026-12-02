<?php
declare(strict_types=1);

use Simplydigital\SecurityAuditor\Reporting\InterruptedRecovery;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

function usage(): void {
    echo "Experimental fixture recovery utility (not for live applications).\n";
    echo "Usage:\n";
    echo "  php bin/recovery.php inspect <fixture-root> <transaction-id>\n";
    echo "  php bin/recovery.php reverse <fixture-root> <transaction-id> --confirm\n";
    echo "  php bin/recovery.php coordinate <fixture-root> [--confirm]\n";
    echo "Exit codes: 0 validated inspection or successful reversal; 1 refused or failed; 2 invalid usage.\n";
}
if ($argc===2 && in_array($argv[1],['--help','-h'],true)) { usage(); exit(0); }
$action=$argv[1] ?? '';
if (!(($action==='coordinate' && ($argc===3 || ($argc===4 && $argv[3]==='--confirm'))) || ($action==='inspect' && $argc===4) || ($action==='reverse' && $argc===5 && $argv[4]==='--confirm'))) {
    usage();
    exit(2);
}
try {
    if (PHP_VERSION_ID<80300 || !function_exists('posix_geteuid') || posix_geteuid()===0) {
        throw new RuntimeException('PHP 8.3+ and a non-root POSIX account are required');
    }
    foreach (['WorkerPermissions','DeploymentLock','RecoveryIdentity','RecoveryComponents','LinkedRecoveryInventory','InterruptedRecovery'] as $class) {
        require __DIR__.'/../src/Reporting/'.$class.'.php';
    }
    $service=new InterruptedRecovery();
    if ($action==='coordinate') {
        $result=$service->coordinateFixture($argv[2],$argc===4);
        echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
        exit($result['status']==='clear'?0:1);
    }
    $result=$action==='inspect'?$service->inspectFixture($argv[2],$argv[3]):$service->reverseFixture($argv[2],$argv[3]);
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
    exit(in_array($result['status'] ?? '',['interrupted','completed','reversed'],true) && ($result['identity_status'] ?? '')==='verified'?0:1);
} catch (Throwable $e) {
    fwrite(STDERR,"Recovery refused or failed: ".$e->getMessage()."\n");
    exit(1);
}
