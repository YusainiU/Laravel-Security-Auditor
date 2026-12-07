<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Symfony\Component\Process\Process;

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
        $process=null;
        try {
            if (PHP_OS_FAMILY!=='Linux' || !app()->runningInConsole() || app()->environment('production')
                || config('security-auditor.orchestration.enabled')!==true
                || config('security-auditor.remediation.enabled')!==true
                || !OrchestrationServiceIdentity::allowed()
                || !HostQuiescenceProtocol::validRequest($action,$operationId)
                || !$this->trustedExecutable()) return null;
            $nonce=bin2hex(random_bytes(32));
            $request=HostQuiescenceWire::request($action,$operationId,$nonce);
            // Symfony merges the parent environment; explicitly remove inherited keys.
            $env=array_fill_keys(array_keys(array_merge(getenv(),$_ENV,$_SERVER)),false);
            $env['PATH']='/usr/bin:/bin';
            $env['LANG']='C';
            $process=new Process([self::EXECUTABLE,'exchange'],'/',$env,$request,40);
            $output='';
            $invalid=false;
            $process->run(function(string $type,string $chunk) use (&$output,&$invalid,$process): void {
                if ($type!==Process::OUT || strlen($output)+strlen($chunk)>HostQuiescenceWire::MAX_BYTES) {
                    $invalid=true;
                    throw new \RuntimeException('Native transport output refused.');
                }
                $output.=$chunk;
                $process->clearOutput();
            });
            if ($invalid || !$process->isSuccessful()) return null;
            return HostQuiescenceWire::response($action,$operationId,$nonce,$output);
        } catch (\Throwable) { return null; }
        finally {
            if ($process!==null) {
                try { if ($process->isRunning()) $process->stop(0); } catch (\Throwable) {}
            }
        }
    }
}
