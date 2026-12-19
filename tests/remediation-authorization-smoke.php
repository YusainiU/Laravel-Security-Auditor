<?php
require_once __DIR__.'/../src/Authorization/RemediationAuthorization.php';
use Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization;

for ($mask = 0; $mask < 64; $mask++) {
    $flags = [];
    for ($i = 0; $i < 6; $i++) {
        $flags[] = (bool) ($mask & (1 << $i));
    }
    [$enabled, $production, $optIn, $audit, $remediation, $productionGate] = $flags;
    $expected = $enabled && $audit && $remediation && (!$production || ($optIn && $productionGate));
    if (RemediationAuthorization::permitted(...$flags) !== $expected) {
        throw new RuntimeException('Authorization matrix failed at case '.$mask);
    }
}
echo "Remediation authorization smoke checks passed (64 combinations)\n";
