<?php
namespace Simplydigital\SecurityAuditor\Reporting;

interface HostQuiescenceTransport
{
    public function exchange(string $action, ?string $operationId): ?string;
}
