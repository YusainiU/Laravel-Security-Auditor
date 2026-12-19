<?php
require_once __DIR__.'/../src/Authorization/RemediationAuthorization.php';
require_once __DIR__.'/../src/Authorization/RollbackAuthorization.php';

use Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization;
use Simplydigital\SecurityAuditor\Authorization\RollbackAuthorization;

for ($mask = 0; $mask < 256; $mask++) {
    $flags = [];
    for ($i = 0; $i < 8; $i++) $flags[] = (bool) ($mask & (1 << $i));
    [$enabled,$production,$optIn,$audit,$remediation,$productionGate,$rollback,$rollbackGate] = $flags;
    $allowed = RemediationAuthorization::permitted($enabled,$production,$optIn,$audit,$remediation,$productionGate);
    foreach ([false,true] as $productionRollbackGate) {
        $expected = $enabled && $audit && $remediation && $rollback && $rollbackGate
            && (!$production || ($optIn && $productionGate && $productionRollbackGate));
        if (RollbackAuthorization::permitted($rollback,$allowed,$rollbackGate,$production,$productionRollbackGate) !== $expected) {
            throw new RuntimeException('Combined rollback policy failed at '.$mask);
        }
    }
}
for ($mask = 0; $mask < 32; $mask++) {
    $flags = [];
    for ($i = 0; $i < 5; $i++) $flags[] = (bool) ($mask & (1 << $i));
    [$enabled,$remediation,$gate,$production,$productionGate] = $flags;
    if (RollbackAuthorization::permitted(...$flags) !== ($enabled && $remediation && $gate && (!$production || $productionGate))) {
        throw new RuntimeException('Rollback policy failed at '.$mask);
    }
}
echo "Rollback authorization smoke checks passed (544 combinations)\n";
