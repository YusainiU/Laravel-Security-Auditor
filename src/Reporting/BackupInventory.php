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
