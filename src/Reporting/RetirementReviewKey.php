<?php

namespace Simplydigital\SecurityAuditor\Reporting;

final class RetirementReviewKey
{
    // Never accept a key from the command line, the application or its environment.
    public static function publicKey(): string
    {
        $path = '/etc/security-auditor/retirement.pub';
        clearstatcache(true);
        foreach (['/etc', dirname($path), $path] as $entry) {
            $s = lstat($entry);
            $type = $entry === $path ? 0100000 : 0040000;
            if (!$s || $s['uid'] !== 0 || ($s['mode'] & 0170022) !== $type) {
                throw new \RuntimeException('Untrusted retirement key path.');
            }
        }
        if ($s['nlink'] !== 1 || $s['size'] > 65) throw new \RuntimeException('Unsafe review key.');
        $key = rtrim((string) file_get_contents($path), "\n");
        if (!preg_match('/^[a-f0-9]{64}$/D', $key)) throw new \RuntimeException('Invalid review key.');
        return $key;
    }
}
