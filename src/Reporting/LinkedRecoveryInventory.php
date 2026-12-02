<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class LinkedRecoveryInventory
{
    public static function validate(string $app,string $stage,array $inventory): array
    {
        $expected=[];
        foreach ($inventory['entries'] ?? [] as $name=>$entry) {
            if (($entry['type'] ?? null)!=='link') continue;
            $expected[$name]=['link'=>$entry['link'] ?? null,'target'=>$entry['target'] ?? null];
        }
        ksort($expected,SORT_STRING);
        $targets=array_values(array_unique(array_column($expected,'target'),SORT_STRING));
        $names=RecoveryComponents::fromTargets($targets);
        $linked=$inventory['linked'] ?? [];
        $keys=array_keys($linked);
        sort($keys,SORT_STRING);
        sort($targets,SORT_STRING);
        if ($keys!==$targets) throw new \RuntimeException('Linked target inventory mismatch');
        foreach ([$app,$stage] as $root) {
            $vendor=$root.'/vendor';
            if (!WorkerPermissions::safePath($vendor) || !is_dir($vendor)) throw new \RuntimeException('Unsafe vendor inventory');
            $actual=[];
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($vendor,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST) as $entry) {
                if (!$entry->isLink()) continue;
                $name=substr($entry->getPathname(),strlen($vendor)+1);
                if (!isset($expected[$name]) || !WorkerPermissions::safePath(dirname($entry->getPathname()))) throw new \RuntimeException('Unexpected vendor link');
                $actual[$name]=(new ComposerPathLinks())->resolve($vendor,$name);
            }
            ksort($actual,SORT_STRING);
            if ($actual!==$expected) throw new \RuntimeException('Live and staged link topology must match');
        }
        return ['names'=>$names,'links'=>array_map(static fn(array $entry)=>$entry['link'],$expected),'topology'=>$expected];
    }
}
