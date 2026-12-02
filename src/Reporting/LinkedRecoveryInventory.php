<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class LinkedRecoveryInventory
{
    // Validate journal topology without resolving links that may be temporarily dangling.
    public static function journalPlan(array $topology): array
    {
        $targets=[];
        $links=[];
        foreach ($topology as $name=>$entry) {
            if (!is_string($name) || !preg_match('~^[a-z0-9_][a-z0-9_.-]*/[a-z0-9_][a-z0-9_.-]*$~D',$name)
                || !is_array($entry) || !is_string($entry['link'] ?? null)
                || !is_string($entry['target'] ?? null)) throw new \RuntimeException('Invalid journal link topology');
            $raw=$entry['link'];
            if (strlen($raw)>1024 || !preg_match('~^\.\./\.\./packages/[A-Za-z0-9_./-]+$~D',$raw)
                || rtrim(substr($raw,6),'/')!==$entry['target']) throw new \RuntimeException('Unsupported journal link destination');
            $targets[]=$entry['target'];
            $links[$name]=$raw;
        }
        $names=RecoveryComponents::fromTargets(array_values(array_unique($targets,SORT_STRING)));
        ksort($links,SORT_STRING);
        return ['names'=>$names,'links'=>$links];
    }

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
        return [...self::journalPlan($expected),'topology'=>$expected];
    }
}
