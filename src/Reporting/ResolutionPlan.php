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

    public static function fromDryRun(string $output): string
    {
        $operations = self::operationsFromDryRun($output);
        if (!$operations) {
            throw new \RuntimeException('Composer did not propose lockfile changes.');
        }
        return self::fingerprint($operations);
    }

    /** Accept only displayable operations from a complete Composer lock plan. */
    public static function operationsFromDryRun(string $output): array
    {
        $output = str_replace(["\r\n", "\r"], "\n", $output);
        $output = preg_replace('/\x1b\[[0-9;:]*m/', '', $output);
        $summaries = preg_match_all('/^Lock file operations: (\d+) installs?, (\d+) updates?, (\d+) removals?[ \t]*$/m', $output, $summary, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $noChanges = preg_match_all('/^Nothing to modify in lock file[ \t]*$/m', $output);
        if ($summaries === 0 && $noChanges === 1) {
            return [];
        }
        if ($summaries !== 1 || $noChanges !== 0) {
            throw new \RuntimeException('Composer did not provide a single recognized lock operation summary.');
        }

        [$header, $offset] = $summary[0][0];
        $section = substr($output, $offset + strlen($header));
        $section = preg_split('/^Package operations:|^Installing dependencies|^Writing lock file|^Nothing to install, update or remove/m', $section, 2)[0];
        $counts = [0, 0, 0];
        $operations = [];
        // Accept version tokens that can be compared to the lockfile and safely shown.
        $version = '(?:[vV]?\d[a-zA-Z0-9._+-]*|dev-[a-zA-Z0-9._+-]+)';
        foreach (explode("\n", $section) as $line) {
            if (!preg_match('/^[ \t]*- /', $line)) continue;
            if (!preg_match("~^[ \t]*- (Locking|Upgrading|Downgrading|Removing) ([a-z0-9_.-]+/[a-z0-9_.-]+) \(($version)(?: => ($version))?\)[ \t]*$~D", $line, $m)) {
                throw new \RuntimeException('Composer proposed an unsupported lock operation or version format.');
            }

            [, $action, $package, $first] = $m;
            $second = $m[4] ?? null;
            if (isset($operations[$package])) {
                throw new \RuntimeException('Composer repeated a package in its lock operation plan.');
            }
            $isUpdate = $action === 'Upgrading' || $action === 'Downgrading';
            if ($isUpdate !== ($second !== null) || $first === $second) {
                throw new \RuntimeException('Composer proposed an unsupported version transition.');
            }
            [$before, $after, $index] = match ($action) {
                'Locking' => [null, $first, 0],
                'Removing' => [$first, null, 2],
                default => [$first, $second, 1],
            };
            $counts[$index]++;
            $operations[$package] = ['action' => $action, 'before' => $before, 'after' => $after];
        }
        $expected = array_map(static fn (array $count): int => (int) $count[0], array_slice($summary[0], 1));
        if ($counts !== $expected) {
            throw new \RuntimeException('Composer returned an incomplete lock operation plan.');
        }
        return $operations;
    }

    public static function display(array $operations): string
    {
        $lines = [];
        foreach ($operations as $package => $operation) {
            $versions = $operation['before'] !== null && $operation['after'] !== null
                ? $operation['before'].' => '.$operation['after']
                : ($operation['before'] ?? $operation['after']);
            $lines[] = "- {$operation['action']} $package ($versions)";
        }
        return implode("\n", $lines);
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
