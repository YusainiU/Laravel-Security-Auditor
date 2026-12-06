<?php

require_once __DIR__.'/../src/Reporting/OrchestrationPolicy.php';

use Simplydigital\SecurityAuditor\Reporting\OrchestrationPolicy;

$count = 0;
for ($mask = 0; $mask < 256; $mask++) {
    $flags = [];
    for ($bit = 0; $bit < 8; $bit++) {
        $flags[] = (bool) ($mask & (1 << $bit));
    }
    if (OrchestrationPolicy::mayPrepare(...$flags) !== ($mask === 253)) {
        throw new RuntimeException('Preparation policy failed: '.$mask);
    }
    $count++;
}
foreach (['completed', 'queued', 'running', 'refused', 'stopped', 'interrupted', 'rolled_back', 'recovery_failed', 'unknown'] as $status) {
    for ($mask = 0; $mask < 128; $mask++) {
        $flags = [];
        for ($bit = 0; $bit < 7; $bit++) {
            $flags[] = (bool) ($mask & (1 << $bit));
        }
        if (OrchestrationPolicy::mayReleaseMaintenance(...[...$flags, $status]) !== ($mask === 127 && $status === 'completed')) {
            throw new RuntimeException('Maintenance release policy failed: '.$status.' '.$mask);
        }
        $count++;
    }
}
echo "PASS: ".$count." orchestration policy combinations\n";
