<?php
namespace Simplydigital\SecurityAuditor\Reporting;

interface ConfirmableHostQuiescence extends HostQuiescence
{
    // Positive durable evidence of this operation's release, not merely !held().
    // Unknown, missing or contradictory evidence must return false or throw.
    public function released(string $operationId): bool;
}
