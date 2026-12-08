<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Symfony\Component\Process\Process;

/** Internal subprocess primitive; callers must authenticate the executable first. */
final class NativeTransportProcess
{
    public static function exchange(array $command, string $action, ?string $id, string $nonce, int $timeout=40): ?string
    {
        $process=null;
        try {
            if ($timeout<1 || $timeout>40) return null;
            $request=HostQuiescenceWire::request($action,$id,$nonce);
            $env=array_fill_keys(array_keys(array_merge(getenv(),$_ENV,$_SERVER)),false);
            $env['PATH']='/usr/bin:/bin';
            $env['LANG']='C';
            $process=new Process($command,$action === 'verify_dependencies' ? base_path() : '/',$env,$request,$timeout);
            $output='';
            $process->run(function(string $type,string $chunk) use (&$output,$process): void {
                if ($type!==Process::OUT || strlen($output)+strlen($chunk)>HostQuiescenceWire::MAX_BYTES) {
                    throw new \RuntimeException('Native transport output refused.');
                }
                $output.=$chunk;
                $process->clearOutput();
            });
            if (!$process->isSuccessful()) return null;
            return HostQuiescenceWire::response($action,$id,$nonce,$output);
        } catch (\Throwable) { return null; }
        finally {
            if ($process!==null) {
                try { if ($process->isRunning()) $process->stop(0); } catch (\Throwable) {}
            }
        }
    }
}
