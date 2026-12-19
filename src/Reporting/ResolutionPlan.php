<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class ResolutionPlan
{
    public static function fingerprint(array $changes): string
    {
        ksort($changes, SORT_STRING);
        foreach ($changes as &$change) {
            $change = ['before'=>$change['before'], 'after'=>$change['after']];
        }
        unset($change);
        return hash('sha256', json_encode($changes, JSON_THROW_ON_ERROR));
    }

    /** Accept only complete, unambiguous Composer lock-operation summaries. */
    public static function fromDryRun(string $output): string
    {
        $output = preg_replace('/\x1b\[[0-9;]*m/', '', $output);
        if (preg_match_all('/^Lock file operations: (\d+) installs?, (\d+) updates?, (\d+) removals?\s*$/m', $output, $summary, PREG_SET_ORDER) !== 1) {
            throw new \RuntimeException('Unrecognized lock operation summary');
        }
        $counts = [0,0,0];
        $changes = [];
        $section = preg_split('/^Package operations:|^Installing dependencies|^Writing lock file/m', $output, 2)[0];
        $section = substr($section, strpos($section, $summary[0][0]));
        foreach (preg_split('/\R/', $section) as $line) {
            if (!preg_match('~^\s*-\s+(Locking|Upgrading|Downgrading|Removing)\s+([a-z0-9_.-]+/[a-z0-9_.-]+)\s+\(([^()]+)\)\s*$~D', $line, $m)) continue;
            // Package installation summaries can repeat update/remove lines; only parse the lock section below.
            if (isset($changes[$m[2]])) throw new \RuntimeException('Duplicate package operation');
            $versions = explode(' => ', $m[3]);
            $change = match ($m[1]) {
                'Locking' => count($versions)===1 ? [null,$versions[0],0] : null,
                'Removing' => count($versions)===1 ? [$versions[0],null,2] : null,
                default => count($versions)===2 ? [$versions[0],$versions[1],1] : null,
            };
            if ($change === null) throw new \RuntimeException('Unrecognized version transition');
            $counts[$change[2]]++;
            $changes[$m[2]]=['before'=>$change[0],'after'=>$change[1]];
        }
        if ($counts !== array_map('intval',array_slice($summary[0],1))) throw new \RuntimeException('Incomplete lock operation plan');
        return self::fingerprint($changes);
    }

    public static function assertMatches(string $expected, array $before, array $after): void
    {
        if (!hash_equals($expected, self::fingerprint(RemediationSnapshot::changes($before,$after)))) {
            throw new \RuntimeException('Resolved package versions differ from approved plan');
        }
    }
    public static function assertUnchangedEntries(string $baseline, string $candidate): void
    {
        $read = static fn (string $file): array => json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $before = $read($baseline);
        $after = $read($candidate);
        $entries = array_column(array_merge($before['packages'], $before['packages-dev']), null, 'name');
        foreach (array_merge($after['packages'], $after['packages-dev']) as $entry) {
            $previous = $entries[$entry['name']] ?? null;
            if ($previous !== null && $previous['version'] === $entry['version'] && $previous !== $entry) {
                throw new \RuntimeException('Lock entry changed without an approved version change.');
            }
        }
    }

}
