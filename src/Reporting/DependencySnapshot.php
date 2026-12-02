<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class DependencySnapshot
{
    private function inventory(string $root, bool $allowLinks = false): array
    {
        if (!WorkerPermissions::safePath($root) || !is_dir($root)) throw new \RuntimeException('Unsafe snapshot root');
        $rows = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $entry) {
            $path = $entry->getPathname();
            $name = substr($path, strlen($root)+1);
            if ($entry->isLink() && $allowLinks) {
                $rows[$name] = ['type'=>'link', ...(new ComposerPathLinks())->resolve($root,$name)];
                continue;
            }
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
        $rows = $this->inventory($source,true);
        $linked = [];
        foreach ($rows as $name=>$row) {
            if ($row['type'] !== 'link') continue;
            $target = $row['target'];
            if (!isset($linked[$target])) $linked[$target] = $this->inventory(dirname($source).'/'.$target);
        }
        ksort($linked,SORT_STRING);
        $bytes = array_sum(array_column($rows,'bytes'));
        foreach ($linked as $entries) $bytes += array_sum(array_column($entries,'bytes'));
        $free = disk_free_space($backup);
        if ($free === false || $free < $bytes * 1.2 + 67108864) throw new \RuntimeException('Insufficient snapshot disk space');
        $target = $backup.'/vendor';
        if (!mkdir($target,0700)) throw new \RuntimeException('Snapshot directory creation failed');
        foreach ($rows as $name=>$row) {
            if ($row['type'] === 'link') continue;
            $from = $source.'/'.$name;
            $to = $target.'/'.$name;
            if (!WorkerPermissions::safePath($from)) throw new \RuntimeException('Source changed');
            if ($row['type'] === 'directory') {
                if (!mkdir($to,0700)) throw new \RuntimeException('Snapshot directory failed');
            } else {
                if (!copy($from,$to) || !chmod($to,0600)) throw new \RuntimeException('Snapshot copy failed');
            }
        }
        if ($linked) {
            if (!mkdir($backup.'/linked-packages',0700)) throw new \RuntimeException('Linked snapshot directory failed');
            foreach ($linked as $path=>$entries) {
                $dest = $backup.'/linked-packages/'.hash('sha256',$path);
                if (!mkdir($dest,0700)) throw new \RuntimeException('Linked package directory failed');
                foreach ($entries as $name=>$row) {
                    $from = dirname($source).'/'.$path.'/'.$name;
                    if (!WorkerPermissions::safePath($from)) throw new \RuntimeException('Linked source changed');
                    if ($row['type'] === 'directory') {
                        if (!mkdir($dest.'/'.$name,0700)) throw new \RuntimeException('Linked directory failed');
                    } elseif (!copy($from,$dest.'/'.$name) || !chmod($dest.'/'.$name,0600)) throw new \RuntimeException('Linked copy failed');
                }
                if ($this->inventory(dirname($source).'/'.$path) !== $entries) throw new \RuntimeException('Linked source changed');
            }
        }
        $json = json_encode(['version'=>2,'entries'=>$rows,'linked'=>$linked], JSON_THROW_ON_ERROR);
        $manifest = $backup.'/vendor-inventory.json';
        if (file_put_contents($manifest,$json,LOCK_EX) !== strlen($json) || !chmod($manifest,0600)) throw new \RuntimeException('Snapshot inventory failed');
        $this->verify($backup);
        if ($this->inventory($source,true) !== $rows) throw new \RuntimeException('Source changed during snapshot');
    }

    public function verify(string $backup): void
    {
        $manifest = $backup.'/vendor-inventory.json';
        if (!WorkerPermissions::safePath($manifest) || !is_file($manifest)) throw new \RuntimeException('Snapshot inventory unavailable');
        $data = json_decode(file_get_contents($manifest),true,512,JSON_THROW_ON_ERROR);
        if (!in_array($data['version'] ?? null,[1,2],true) || !is_array($data['entries'] ?? null)) throw new \RuntimeException('Invalid snapshot inventory');
        $expected = $data['entries'];
        $linked = $data['linked'] ?? [];
        if (!is_array($linked)) throw new \RuntimeException('Invalid linked inventory');
        $targets = [];
        foreach ($expected as $name=>$row) {
            if (($row['type'] ?? null) !== 'link') continue;
            if (($data['version'] ?? null) !== 2 || !is_string($row['target'] ?? null) || !isset($linked[$row['target']]) || !is_string($row['link'] ?? null)) throw new \RuntimeException('Invalid link inventory');
            $targets[$row['target']] = true;
            unset($expected[$name]);
        }
        if (array_keys($linked) !== array_keys(array_intersect_key($linked,$targets)) || count($targets) !== count($linked)) throw new \RuntimeException('Linked inventory mismatch');
        if ($linked) {
            $root = $backup.'/linked-packages';
            if (!WorkerPermissions::safePath($root)) throw new \RuntimeException('Unsafe linked backup');
            $names = [];
            foreach (new \FilesystemIterator($root,\FilesystemIterator::SKIP_DOTS) as $entry) $names[] = $entry->getFilename();
            $wanted = array_map(fn($path)=>hash('sha256',$path),array_keys($linked));
            sort($names); sort($wanted);
            if ($names !== $wanted) throw new \RuntimeException('Linked backup completeness failed');
            foreach ($linked as $path=>$entries) {
                foreach ($entries as &$row) $row['mode'] = $row['type'] === 'directory' ? 0700 : 0600;
                unset($row);
                if ($this->inventory($root.'/'.hash('sha256',$path)) !== $entries) throw new \RuntimeException('Linked backup verification failed');
            }
        } elseif (file_exists($backup.'/linked-packages') || is_link($backup.'/linked-packages')) throw new \RuntimeException('Unexpected linked backup');
        $actual = $this->inventory($backup.'/vendor');
        foreach ($expected as &$row) {
            $row['mode'] = $row['type'] === 'directory' ? 0700 : 0600;
        }
        unset($row);
        if ($actual !== $expected) throw new \RuntimeException('Snapshot verification failed');
    }
}
