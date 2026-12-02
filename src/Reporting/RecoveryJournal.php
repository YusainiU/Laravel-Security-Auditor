<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class RecoveryJournal
{
    private $handle;
    public function __construct(string $directory)
    {
        $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
        if (!$uid || !WorkerPermissions::privateDirectory($directory,$uid)) throw new \RuntimeException('Unsafe journal directory');
        $this->handle = fopen($directory.'/journal.jsonl','xb');
        if (!$this->handle) throw new \RuntimeException('Cannot create recovery journal');
        if (!chmod($directory.'/journal.jsonl',0600)) {
            fclose($this->handle);
            throw new \RuntimeException('Cannot protect journal');
        }
    }

    public function record(string $event,array $details=[]): void
    {
        $line=json_encode(['event'=>$event,'at'=>gmdate('c'),'details'=>$details],JSON_THROW_ON_ERROR)."\n";
        if (fwrite($this->handle,$line)!==strlen($line) || !fflush($this->handle) || !fsync($this->handle)) {
            throw new \RuntimeException('Recovery journal write failed');
        }
    }

    public function __destruct()
    {
        if (is_resource($this->handle)) fclose($this->handle);
    }
}
