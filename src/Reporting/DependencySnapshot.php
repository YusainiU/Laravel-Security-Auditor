<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class DependencySnapshot
{
    private function inventory(string $root, bool $allowLinks = false, bool $rejectCredentials = false): array
    {
        if (!WorkerPermissions::safePath($root) || !is_dir($root)) throw new \RuntimeException('Unsafe snapshot root');
        $rows = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $entry) {
            $path = $entry->getPathname();
            $name = substr($path, strlen($root)+1);
            if ($rejectCredentials && in_array(strtolower($entry->getFilename()), ['auth.json', '.env', '.npmrc', '.netrc', '.git-credentials'], true)) {
                throw new \RuntimeException('Potential credential file in dependency snapshot; review privately before remediation.');
            }
            if ($entry->isLink() && $allowLinks) {
                $rows[$name] = ['type'=>'link', ...(new ComposerPathLinks())->resolve($root,$name)];
                continue;
            }
            if ($entry->isLink()) throw new \RuntimeException('Nested snapshot link');
            if (!$entry->isDir() && !$entry->isFile()) throw new \RuntimeException('Unsupported snapshot entry');
            $mode = $entry->getPerms() & 0777;
            if ($entry->isDir()) {
                $rows[$name] = ['type'=>'directory','mode'=>$mode];
            } else {
                $hash = @hash_file('sha256',$path);
                if ($hash === false) throw new \RuntimeException('Snapshot hash failed');
                $rows[$name] = ['type'=>'file','mode'=>$mode,'bytes'=>$entry->getSize(),'sha256'=>$hash];
            }
        }
        ksort($rows, SORT_STRING);
        return $rows;
    }

    private function liveInventory(string $source): array
    {
        $rows = $this->inventory($source, true, true);
        $linked = [];
        foreach ($rows as $row) {
            if ($row['type'] !== 'link') continue;
            $target = $row['target'];
            if (!isset($linked[$target])) $linked[$target] = $this->inventory(dirname($source).'/'.$target, false, true);
        }
        ksort($linked, SORT_STRING);
        return [$rows, $linked];
    }

    public function liveDigest(string $source): string
    {
        return hash('sha256', json_encode($this->liveInventory($source), JSON_THROW_ON_ERROR));
    }

    public function assertMatchesLive(string $source, string $backup): void
    {
        $this->verify($backup);
        $data = json_decode(file_get_contents($backup.'/vendor-inventory.json'), true, 512, JSON_THROW_ON_ERROR);
        [$entries, $linked] = $this->liveInventory($source);
        if ($entries !== $data['entries'] || $linked !== ($data['linked'] ?? [])) {
            throw new \RuntimeException('Live dependencies differ from the verified backup.');
        }
    }

    public function preflight(string $source, string $backup): array
    {
        if (!WorkerPermissions::safePath($backup) || !is_dir($backup)) throw new \RuntimeException('Unsafe backup directory');
        [$rows, $linked] = $this->liveInventory($source);
        $bytes = array_sum(array_column($rows,'bytes'));
        foreach ($linked as $entries) $bytes += array_sum(array_column($entries,'bytes'));
        $free = disk_free_space($backup);
        if ($free === false || $free < $bytes * 1.2 + 67108864) throw new \RuntimeException('Insufficient snapshot disk space');
        return [$rows, $linked];
    }

    public function create(string $source, string $backup): void
    {
        if (!WorkerPermissions::safePath($backup) || !is_dir($backup)) throw new \RuntimeException('Unsafe backup directory');
        [$rows, $linked] = $this->preflight($source, $backup);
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
                if ($this->inventory(dirname($source).'/'.$path,false,true) !== $entries) throw new \RuntimeException('Linked source changed');
            }
        }
        $json = json_encode(['version'=>2,'entries'=>$rows,'linked'=>$linked], JSON_THROW_ON_ERROR);
        $manifest = $backup.'/vendor-inventory.json';
        if (file_put_contents($manifest,$json,LOCK_EX) !== strlen($json) || !chmod($manifest,0600)) throw new \RuntimeException('Snapshot inventory failed');
        $this->verify($backup);
        if ($this->inventory($source,true,true) !== $rows) throw new \RuntimeException('Source changed during snapshot');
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

    public function captureRuntimePermissions(string $app, string $backup, ?string $recoveryWorkspace = null): array
    {
        $inventory = json_decode(file_get_contents($backup.'/vendor-inventory.json'), true, 512, JSON_THROW_ON_ERROR);
        return $this->runtimePermissions($app, $inventory['entries'], $inventory['linked'] ?? [], $recoveryWorkspace);
    }

    public function runtimePermissions(string $app, array $entries, array $linked, ?string $recoveryWorkspace): array
    {
        $paths = ['composer.json', 'composer.lock', 'vendor', ...array_keys($linked)];
        foreach (['vendor' => $entries, ...$linked] as $root => $tree) {
            foreach ($tree as $name => $entry) {
                if ($entry['type'] !== 'link') $paths[] = $root.'/'.$name;
            }
        }

        clearstatcache(true);
        if ($recoveryWorkspace !== null) {
            $workspaceStat = WorkerPermissions::safePath($recoveryWorkspace) && is_dir($recoveryWorkspace)
                ? @stat($recoveryWorkspace) : false;
            if (!$workspaceStat) throw new \RuntimeException('Runtime recovery filesystem unavailable');
            $device = $workspaceStat['dev'];
            $uid = posix_geteuid();
        }

        $permissions = [];
        $unsafeMode = false;
        foreach ($paths as $name) {
            $path = $app.'/'.$name;
            $stat = WorkerPermissions::safePath($path) ? @stat($path) : false;
            if (!$stat) throw new \RuntimeException('Runtime dependency metadata unavailable');
            if ($recoveryWorkspace !== null) {
                if ($stat['uid'] !== $uid) throw new \RuntimeException('Runtime dependency owner mismatch');
                if ($stat['dev'] !== $device) throw new \RuntimeException('Runtime dependency device mismatch');
                $unsafeMode = $unsafeMode || ($stat['mode'] & 0022) !== 0;
                if (is_file($path) && $stat['nlink'] !== 1) throw new \RuntimeException('Runtime dependency hard link');
            }
            $permissions[$name] = [$stat['gid'], $stat['mode'] & (is_dir($path) ? 02777 : 0777)];
        }
        if ($unsafeMode) throw new \RuntimeException('Runtime dependency unsafe mode');
        return $permissions;
    }

    // Build an isolated application-shaped tree; never replace live files.
    public function stage(string $backup,string $destination,array $runtimePermissions=[]): void
    {
        $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
        if (!$uid || !WorkerPermissions::privateDirectory($backup,$uid)
            || !WorkerPermissions::privateDirectory(dirname($destination),$uid)
            || !preg_match('/^restore-[a-f0-9]{32}$/D',basename($destination))
            || file_exists($destination) || is_link($destination)) throw new \RuntimeException('Unsafe staging destination');
        $this->verify($backup);
        $row = (new BackupInventory())->inspect(dirname($backup),basename($backup));
        if (($row['status'] ?? null)!=='verified') throw new \RuntimeException('Manifest verification failed');
        $data = json_decode(file_get_contents($backup.'/vendor-inventory.json'),true,512,JSON_THROW_ON_ERROR);
        $entries = $data['entries'];
        $linked = $data['linked'] ?? [];
        $safeRelative = static function(string $path): bool {
            return $path!=='' && !str_contains($path,"\0") && !str_contains($path,'\\') &&
                !array_intersect(explode('/',$path),['','.','..']);
        };
        $bytes = 0;
        foreach ([$entries,...array_values($linked)] as $tree) {
            foreach ($tree as $name=>$entry) {
                if (!is_string($name) || !$safeRelative($name)) throw new \RuntimeException('Unsafe inventory path');
                if ($entry['type']==='link') continue;
                if (!is_int($entry['mode'] ?? null) || $entry['mode']<0 || $entry['mode']>0777
                    || !in_array($entry['type'],['file','directory'],true)) throw new \RuntimeException('Invalid inventory mode');
                // Stage only modes that permit owner verification and cleanup.
                if (($entry['mode'] & ($entry['type']==='directory' ? 0700 : 0400)) !== ($entry['type']==='directory' ? 0700 : 0400)) throw new \RuntimeException('Unsupported original permissions');
                $bytes += $entry['bytes'] ?? 0;
            }
        }
        foreach ($linked as $target=>$tree) {
            if (!is_string($target) || !$safeRelative($target) || !str_starts_with($target,'packages/')) throw new \RuntimeException('Unsafe linked target');
            foreach ($tree as $entry) if ($entry['type']==='link') throw new \RuntimeException('Nested links unsupported');
            foreach (array_keys($linked) as $other) if ($other!==$target && str_starts_with($other,$target.'/')) throw new \RuntimeException('Overlapping linked targets');
        }
        foreach ($entries as $name=>$entry) {
            if ($entry['type']!=='link') continue;
            if (!preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D',$name) || !isset($linked[$entry['target']])) throw new \RuntimeException('Invalid package link');
            if (ComposerPathLinks::relativeTarget($name, $entry['link']) !== $entry['target']) {
                throw new \RuntimeException('Link target mismatch');
            }
        }
        $free=disk_free_space(dirname($destination));
        if ($free===false || $free<$bytes*1.2+67108864) throw new \RuntimeException('Insufficient staging disk space');
        if (!mkdir($destination,0700)) throw new \RuntimeException('Cannot create staging directory');
        $copyTree = static function(string $source,string $target,array $tree): void {
            if (!mkdir($target,0700,true)) throw new \RuntimeException('Cannot create staged tree');
            foreach ($tree as $name=>$entry) {
                if ($entry['type']==='link') continue;
                $from=$source.'/'.$name; $to=$target.'/'.$name;
                if (!WorkerPermissions::safePath($from) || file_exists($to) || is_link($to)) throw new \RuntimeException('Unsafe staged entry');
                if ($entry['type']==='directory') {
                    if (!mkdir($to,0700)) throw new \RuntimeException('Staged directory failed');
                } elseif (!copy($from,$to) || !chmod($to,$entry['mode'])) throw new \RuntimeException('Staged copy failed');
            }
            foreach (array_reverse($tree,true) as $name=>$entry) if ($entry['type']==='directory' && !chmod($target.'/'.$name,$entry['mode'])) throw new \RuntimeException('Staged permissions failed');
        };
        foreach (['composer.json','composer.lock'] as $name) {
            if (!copy($backup.'/'.$name,$destination.'/'.$name) || !chmod($destination.'/'.$name,0600)
                || hash_file('sha256',$destination.'/'.$name)!==$row['files'][$name]['sha256']) throw new \RuntimeException('Staged manifest failed');
        }
        $copyTree($backup.'/vendor',$destination.'/vendor',$entries);
        foreach ($linked as $target=>$tree) {
            $copyTree($backup.'/linked-packages/'.hash('sha256',$target),$destination.'/'.$target,$tree);
        }
        foreach ($entries as $name=>$entry) {
            if ($entry['type']!=='link') continue;
            $path=$destination.'/vendor/'.$name;
            if (!WorkerPermissions::safePath(dirname($path)) || file_exists($path) || is_link($path)
                || !symlink($entry['link'],$path)) throw new \RuntimeException('Staged link failed');
        }
        clearstatcache(true);
        if ($this->inventory($destination.'/vendor',true)!==$entries) throw new \RuntimeException('Staged vendor verification failed');
        foreach ($linked as $target=>$tree) if ($this->inventory($destination.'/'.$target)!==$tree) throw new \RuntimeException('Staged linked verification failed');
        foreach ($runtimePermissions as $name => [$group, $mode]) {
            if (!$safeRelative($name)) throw new \RuntimeException('Unsafe runtime permission path');
            $path = $destination.'/'.$name;
            if (!WorkerPermissions::safePath($path)
                || (filegroup($path) !== $group && !chgrp($path, $group))
                || !chmod($path, $mode)) {
                throw new \RuntimeException('Runtime dependency permissions could not be restored');
            }
        }
        $this->verify($backup);
    }
}
