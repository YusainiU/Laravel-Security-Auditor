<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class RecoveryIdentity
{
    public static function capture(string $path): array
    {
        clearstatcache(true);
        if (!WorkerPermissions::safePath($path)) throw new \RuntimeException('Unsafe identity path');
        $rows=[];
        $add=static function(string $p,string $name) use (&$rows): void {
            clearstatcache(true,$p);
            if (is_link($p) || !WorkerPermissions::safePath($p)) throw new \RuntimeException('Unsafe identity entry');
            $s=stat($p);
            if (!$s || (!is_dir($p) && !is_file($p))) throw new \RuntimeException('Invalid identity entry');
            $hash=is_file($p)?hash_file('sha256',$p):null;
            if ($hash===false) throw new \RuntimeException('Identity hash failed');
            $rows[$name]=[$s['dev'],$s['ino'],$s['mode'],$hash];
        };
        $add($path,'.');
        if (is_dir($path)) foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST) as $entry) {
            $add($entry->getPathname(),substr($entry->getPathname(),strlen($path)+1));
        }
        ksort($rows,SORT_STRING);
        return ['digest'=>hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR))];
    }
}
