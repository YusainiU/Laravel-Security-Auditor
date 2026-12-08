<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class LocalHostQuiescence implements ConfirmableHostQuiescence
{
    public function __construct(private readonly HostQuiescenceTransport $transport) {}

    private function state(string $action, ?string $id): ?string
    {
        if (!HostQuiescenceProtocol::validRequest($action,$id)) return null;
        try {
            if (!app()->runningInConsole() || app()->environment('production')
                || config('security-auditor.orchestration.enabled') !== true
                || config('security-auditor.remediation.enabled') !== true
                || !OrchestrationServiceIdentity::allowed()) return null;
            return $this->transport->exchange($action,$id);
        } catch (\Throwable) { return null; }
    }

    public function supported(): bool { return $this->state('capability',null)==='supported'; }
    public function acquire(string $operationId): void
    {
        if ($this->state('acquire',$operationId)!=='held') throw new \RuntimeException('Host exclusion uncertain.');
    }
    public function held(string $operationId): bool { return $this->state('inspect',$operationId)==='held'; }
    public function dependenciesReadable(string $operationId): bool
    {
        return $this->state('verify_dependencies', $operationId) === 'verified';
    }

    public function released(string $operationId): bool { return $this->state('inspect',$operationId)==='released'; }
    public function release(string $operationId): void
    {
        if ($this->state('release',$operationId)!=='released') throw new \RuntimeException('Host release uncertain.');
    }
}
