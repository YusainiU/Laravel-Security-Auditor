<?php

namespace Simplydigital\SecurityAuditor\Reporting;

final class ComposerAuthentication
{
    public static function inspect(string $home): string
    {
        $path = rtrim($home, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'auth.json';
        clearstatcache(true, $path);
        if (is_link($path)) {
            return 'unsafe';
        }
        if (!file_exists($path)) {
            return 'absent';
        }
        $mode = @fileperms($path);
        if (!is_file($path) || !is_readable($path) || $mode === false || ($mode & 0077) !== 0) {
            return 'unsafe';
        }
        $size = @filesize($path);
        if ($size === false || $size > 1048576) {
            return 'invalid';
        }
        $raw = @file_get_contents($path, false, null, 0, 1048577);
        if ($raw === false || strlen($raw) > 1048576) {
            return 'invalid';
        }
        try {
            $data = json_decode($raw, false, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return 'invalid';
        }
        return $data instanceof \stdClass ? 'configured' : 'invalid';
    }
}
