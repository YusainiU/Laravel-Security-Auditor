<?php

namespace Simplydigital\SecurityAuditor\Reporting;

final class HistoryPersistenceFailure extends \RuntimeException
{
    public const MESSAGE = 'Terminal remediation history could not be verified. Keep traffic held and inspect operation history and recovery evidence before retrying.';

    public function __construct()
    {
        // Database exceptions can include SQL bindings. Never chain them into the worker failure.
        parent::__construct(self::MESSAGE);
    }
}
