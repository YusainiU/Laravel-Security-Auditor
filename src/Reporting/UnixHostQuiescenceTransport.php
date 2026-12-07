<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class UnixHostQuiescenceTransport implements HostQuiescenceTransport
{
    // Infrastructure-owned socket under /run; root controller only.
    public function __construct(private readonly string $path, private readonly int $timeoutSeconds = 30) {}

    private function safeSocket(): bool
    {
        if (!preg_match('#^/run/(?:[A-Za-z0-9_-]+/)+[A-Za-z0-9_.-]+\\.sock$#D',$this->path)
            || strlen($this->path)>107) return false;
        $path=$this->path;
        $socket=true;
        while ($path!=='/') {
            clearstatcache(true,$path);
            $stat=@lstat($path);
            if (!$stat || $stat['uid']!==0 || ($stat['mode'] & 0002)!==0
                || ($stat['mode'] & 0170000)!==($socket?0140000:0040000)
                || (!$socket && ($stat['mode'] & 0020)!==0)
                || ($socket && ($stat['mode'] & 0007)!==0)) return false;
            $socket=false;
            $path=dirname($path);
        }
        return true;
    }

    private function wait(\Socket $socket, bool $write, int $deadline): bool
    {
        $remaining=$deadline-hrtime(true);
        if ($remaining<=0) return false;
        $r=$write?[]:[$socket]; $w=$write?[$socket]:[]; $e=[$socket];
        return @socket_select($r,$w,$e,intdiv($remaining,1000000000),intdiv($remaining%1000000000,1000))===1
            && $e===[] && hrtime(true)<$deadline;
    }

    public function exchange(string $action, ?string $operationId): ?string
    {
        $socket=null;
        try {
            if (PHP_OS_FAMILY!=='Linux' || !extension_loaded('sockets') || !defined('SO_PEERCRED')
                || $this->timeoutSeconds<1 || $this->timeoutSeconds>120
                || !HostQuiescenceProtocol::validRequest($action,$operationId) || !$this->safeSocket()) return null;
            $nonce=bin2hex(random_bytes(32));
            $request=HostQuiescenceWire::request($action,$operationId,$nonce);
            $deadline=hrtime(true)+$this->timeoutSeconds*1000000000;
            $socket=@socket_create(AF_UNIX,SOCK_STREAM,0);
            if (!$socket || !socket_set_nonblock($socket)) return null;
            if (!@socket_connect($socket,$this->path)) {
                if (!$this->wait($socket,true,$deadline) || socket_get_option($socket,SOL_SOCKET,SO_ERROR)!==0) return null;
            }
            $peer=@socket_get_option($socket,SOL_SOCKET,constant('SO_PEERCRED'));
            if (!is_array($peer) || ($peer['uid']??null)!==0 || !$this->safeSocket()) return null;
            while ($request!=='') {
                if (!$this->wait($socket,true,$deadline)) return null;
                $written=@socket_write($socket,$request);
                if (!is_int($written) || $written<=0) return null;
                $request=substr($request,$written);
            }
            if (!@socket_shutdown($socket,1)) return null;
            $response='';
            while (true) {
                if (!$this->wait($socket,false,$deadline)) return null;
                $chunk=@socket_read($socket,HostQuiescenceWire::MAX_BYTES+1-strlen($response),PHP_BINARY_READ);
                if ($chunk===false) return null;
                if ($chunk==='') break;
                $response.=$chunk;
                if (strlen($response)>HostQuiescenceWire::MAX_BYTES) return null;
            }
            return HostQuiescenceWire::response($action,$operationId,$nonce,$response);
        } catch (\Throwable) { return null; }
        finally { if ($socket instanceof \Socket) socket_close($socket); }
    }
}
