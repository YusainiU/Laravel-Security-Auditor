<?php

require_once __DIR__.'/../src/Reporting/OrchestrationState.php';

use Simplydigital\SecurityAuditor\Reporting\OrchestrationState;

$edges = [
    'requested' => ['preparing', 'refused', 'review_required'],
    'preparing' => ['quiesced', 'refused', 'review_required'],
    'quiesced' => ['executing', 'review_required'],
    'executing' => ['verifying', 'review_required'],
    'verifying' => ['release_pending', 'review_required'],
    'release_pending' => ['completed', 'review_required'],
    'completed' => [],
    'refused' => [],
    'review_required' => [],
    'retired' => [],
    'unknown' => [],
];
$count = 0;
foreach ($edges as $from => $targets) {
    foreach (array_keys($edges) as $to) {
        $expected = in_array($to, $targets, true);
        if (OrchestrationState::allows($from, $to) !== $expected) {
            throw new RuntimeException('Unexpected transition: '.$from.' -> '.$to);
        }
        $accepted = true;
        try {
            OrchestrationState::assertTransition($from, $to);
        } catch (LogicException) {
            $accepted = false;
        }
        if ($accepted !== $expected) {
            throw new RuntimeException('Transition assertion mismatch.');
        }
        $count++;
    }
    if (OrchestrationState::requiresIndependentReview($from) !== !in_array($from, ['requested', 'completed', 'refused'], true)) {
        throw new RuntimeException('Restart review mismatch: '.$from);
    }
    $count++;
}
echo "PASS: ".$count." orchestration lifecycle cases\n";
