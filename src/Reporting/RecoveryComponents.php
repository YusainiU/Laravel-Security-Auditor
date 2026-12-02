<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class RecoveryComponents
{
    private const BASE = ['composer.json','composer.lock','vendor'];

    // Structural validation only: callers must independently validate Composer
    // declarations, filesystem identities and ownership before any mutation.
    public static function fromTargets(array $targets): array
    {
        if (!array_is_list($targets) || count($targets)>128) {
            throw new \RuntimeException('Invalid recovery target list');
        }
        foreach ($targets as $target) {
            if (!is_string($target) || strlen($target)>512
                || !preg_match('~^packages/(?:[A-Za-z0-9_][A-Za-z0-9_.-]*/)*[A-Za-z0-9_][A-Za-z0-9_.-]*$~D',$target)) {
                throw new \RuntimeException('Unsafe recovery component');
            }
        }
        if (count(array_unique($targets,SORT_STRING))!==count($targets)) {
            throw new \RuntimeException('Duplicate recovery component');
        }
        sort($targets,SORT_STRING);
        foreach ($targets as $target) {
            foreach ($targets as $other) {
                if ($other!==$target && str_starts_with($other,$target.'/')) {
                    throw new \RuntimeException('Overlapping recovery components');
                }
            }
        }
        return [...self::BASE,...$targets];
    }
}
