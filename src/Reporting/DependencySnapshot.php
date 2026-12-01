<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class DependencySnapshot
{
    private function inventory(string $root): array
    {
        if (!WorkerPermissions::safePath($root) || !is_dir($root)) throw new \RuntimeException('Unsafe snapshot root');
        $rows = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $entry) {
            $path = $entry->getPathname();
            $name = substr($path, strlen($root)+1);
            if ($entry->isLink() || (!$entry->isDir() && !$entry->isFile())) throw new \RuntimeException('Unsupported snapshot entry');
            $mode = $entry->getPerms() & 0777;
            if ($entry->isDir()) {
                $rows[$name] = ['type'=>'directory','mode'=>$mode];
            } else {
                $hash = hash_file('sha256',$path);
                if ($hash === false) throw new \RuntimeException('Snapshot hash failed');
                $rows[$name] = ['type'=>'file','mode'=>$mode,'bytes'=>$entry->getSize(),'sha256'=>$hash];
            }
        }
        ksort($rows, SORT_STRING);
        return $rows;
    }

    public function create(string $source, string $backup): void
    {
        if (!WorkerPermissions::safePath($backup) || !is_dir($backup)) throw new \RuntimeException('Unsafe backup directory');
        $rows = $this->inventory($source);
        $bytes = array_sum(array_column($rows,'bytes'));
        $free = disk_free_space($backup);
        if ($free === false || $free < $bytes * 1.2 + 67108864) throw new \RuntimeException('Insufficient snapshot disk space');
        $target = $backup.'/vendor';
        if (!mkdir($target,0700)) throw new \RuntimeException('Snapshot directory creation failed');
        foreach ($rows as $name=>$row) {
            $from = $source.'/'.$name;
            $to = $target.'/'.$name;
            if (!WorkerPermissions::safePath($from)) throw new \RuntimeException('Source changed');
            if ($row['type'] === 'directory') {
                if (!mkdir($to,0700)) throw new \RuntimeException('Snapshot directory failed');
            } else {
                if (!copy($from,$to) || !chmod($to,0600)) throw new \RuntimeException('Snapshot copy failed');
            }
        }
        $json = json_encode(['version'=>1,'entries'=>$rows], JSON_THROW_ON_ERROR);
        $manifest = $backup.'/vendor-inventory.json';
        if (file_put_contents($manifest,$json,LOCK_EX) !== strlen($json) || !chmod($manifest,0600)) throw new \RuntimeException('Snapshot inventory failed');
        $this->verify($backup);
        if ($this->inventory($source) !== $rows) throw new \RuntimeException('Source changed during snapshot');
    }

    public function verify(string $backup): void
    {
        $manifest = $backup.'/vendor-inventory.json';
        if (!WorkerPermissions::safePath($manifest) || !is_file($manifest)) throw new \RuntimeException('Snapshot inventory unavailable');
        $data = json_decode(file_get_contents($manifest),true,512,JSON_THROW_ON_ERROR);
        if (($data['version'] ?? null) !== 1 || !is_array($data['entries'] ?? null)) throw new \RuntimeException('Invalid snapshot inventory');
        $expected = $data['entries'];
        $actual = $this->inventory($backup.'/vendor');
        foreach ($expected as &$row) {
            $row['mode'] = $row['type'] === 'directory' ? 0700 : 0600;
        }
        unset($row);
        if ($actual !== $expected) throw new \RuntimeException('Snapshot verification failed');
    }
}
