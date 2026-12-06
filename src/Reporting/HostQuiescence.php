<?php

namespace Simplydigital\SecurityAuditor\Reporting;

/**
 * Infrastructure-owned adapter, never selected by a dashboard request.
 * No default implementation: unsupported hosts must refuse orchestration.
 *
 * A host adapter must prevent new competing work, drain existing HTTP,
 * scheduler and queue activity, and coordinate external deployments.
 * Protection must survive coordinator death until independent review.
 * A maintenance flag or a process-local mutex alone is insufficient.
 */
interface HostQuiescence
{
    public function supported(): bool;

    /** Establish durable host exclusion for this operation or throw. */
    public function acquire(string $operationId): void;

    /** Independently verify that exclusion and draining remain effective. */
    public function held(string $operationId): bool;

    /** Release only this operation's exclusion after verified completion. */
    public function release(string $operationId): void;
}
