<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class BackupInventory
{
    public function inspect(string $root, string $id): ?array
    {
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,95}$/D', $id)) return null;
        $dir = $root.'/'.$id;
        if (is_link($root) || is_link($dir) || !is_dir($dir) || realpath($dir) !== realpath($root).DIRECTORY_SEPARATOR.$id) return null;
        $files = []; $complete = true;
        foreach (['composer.json','composer.lock'] as $name) {
            $path = $dir.'/'.$name;
            if (is_link($path) || !is_file($path) || !is_readable($path) || filesize($path) > 33554432) {
                $complete = false; continue;
            }
            $raw = file_get_contents($path);
            if ($raw === false) { $complete = false; continue; }
            $data = json_decode($raw, true);
            if (!is_array($data) || ($name === 'composer.lock' && !is_array($data['packages'] ?? null))) $complete = false;
            $files[$name] = ['bytes'=>strlen($raw),'sha256'=>hash('sha256',$raw)];
        }
        $manifest = $dir.'/checksums.json';
        $status = $complete ? 'unverified' : 'incomplete';
        if ($complete && is_file($manifest) && is_readable($manifest) && !is_link($manifest) && filesize($manifest) <= 4096) {
            $expected = json_decode(file_get_contents($manifest), true);
            $status = 'verified';
            foreach ($files as $name=>$file) {
                if (!is_string($expected[$name] ?? null) || !hash_equals($expected[$name],$file['sha256'])) $status = 'mismatch';
            }
        }
        return ['id'=>$id,'modified'=>filemtime($dir),'files'=>$files,'status'=>$status,'bytes'=>array_sum(array_column($files,'bytes'))];
    }

    public function storageDetails(string $root, string $id): array
    {
        $result = ['total_bytes'=>null,'type'=>'unavailable','snapshot_status'=>'unavailable','linked'=>false];
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,95}$/D',$id)) return $result;
        $dir = $root.'/'.$id;
        if (!WorkerPermissions::safePath($dir) || !is_dir($dir) || !is_readable($dir)) return $result;
        try {
            $bytes = 0;
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST) as $entry) {
                if ($entry->isLink() || (!$entry->isFile() && !$entry->isDir())) return $result;
                if ($entry->isFile()) $bytes += $entry->getSize();
            }
            $manifest = $dir.'/vendor-inventory.json';
            $vendor = is_dir($dir.'/vendor');
            $linked = is_dir($dir.'/linked-packages');
            $present = is_file($manifest);
            $type = ($vendor || $present || $linked) ? 'dependency snapshot' : 'manifest only';
            $status = $type === 'manifest only' ? 'not included' : 'incomplete';
            if ($vendor && $present) $status = 'not checked';
            return ['total_bytes'=>$bytes,'type'=>$type,'snapshot_status'=>$status,'linked'=>$linked];
        } catch (\Throwable) {
            return $result;
        }
    }

    public function ids(string $root): array
    {
        if (!is_dir($root) || !is_readable($root) || is_link($root)) return [];
        $ids = [];
        foreach (new \FilesystemIterator($root, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if (!$entry->isLink() && $entry->isDir() && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,95}$/D',$entry->getFilename())) $ids[] = $entry->getFilename();
        }
        rsort($ids);
        return $ids;
    }
}
