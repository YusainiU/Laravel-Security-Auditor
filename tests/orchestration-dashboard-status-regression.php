<?php
require __DIR__.'/../src/Reporting/OrchestrationDashboardStatus.php';
use Simplydigital\SecurityAuditor\Reporting\OrchestrationDashboardStatus as Status;

$states = ['requested','preparing','quiesced','executing','verifying','release_pending','completed','refused','review_required'];
$messages = array_map([Status::class,'message'],$states);
if (count(array_unique($messages)) !== count($states)) throw new RuntimeException('Ambiguous lifecycle messages.');
if (Status::message('secret diagnostic') !== Status::message(null)) throw new RuntimeException('Unexpected state disclosed.');
if (!str_contains(Status::message('review_required'),'Do not manually reopen')) throw new RuntimeException('Missing recovery warning.');
foreach (array_slice($states,0,6) as $state) {
    if (str_contains(Status::message($state),'recorded as completed')) throw new RuntimeException('Premature completion.');
}
echo "PASS: dashboard lifecycle messages\n";
