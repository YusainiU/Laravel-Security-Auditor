<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class NativeHostQuiescenceTransport implements HostQuiescenceTransport
{
    private const EXECUTABLE = '/usr/local/libexec/security-auditor/host-transport';

    private function trustedExecutable(): bool
    {
        $path=self::EXECUTABLE;
        $leaf=true;
        while (true) {
            clearstatcache(true,$path);
            $stat=@lstat($path);
            if (!$stat || $stat['uid']!==0 || ($stat['mode'] & 0022)!==0
                || ($stat['mode'] & 0170000)!==($leaf?0100000:0040000)
                || ($leaf && (($stat['mode'] & 06000)!==0 || $stat['nlink']!==1 || !is_executable($path)))) return false;
            if ($path==='/') return true;
            $leaf=false;
            $path=dirname($path);
        }
    }

    public function exchange(string $action, ?string $operationId): ?string
    {
        try {
            if (PHP_OS_FAMILY!=='Linux' || !app()->runningInConsole() || app()->environment('production')
                || config('security-auditor.orchestration.enabled')!==true
                || config('security-auditor.remediation.enabled')!==true
                || !OrchestrationServiceIdentity::allowed()
                || !HostQuiescenceProtocol::validRequest($action,$operationId)
                || !$this->trustedExecutable()) return null;
            $nonce=bin2hex(random_bytes(32));
            return NativeTransportProcess::exchange([self::EXECUTABLE,'exchange'],$action,$operationId,$nonce);
        } catch (\Throwable) { return null; }
    }
}
