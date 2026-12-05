<?php

namespace Simplydigital\SecurityAuditor\Reporting;

final class ComposerFailure
{
    public static function classify(string $output): string
    {
        $output = strtolower($output);
        foreach ([
            'rate_limit' => ['rate limit', 'rate-limit', 'http 429', 'http/2 429', 'too many requests'],
            'authentication' => ['permission denied (publickey)', 'authentication failed', 'invalid credentials', 'bad credentials', 'could not authenticate', 'http 401', 'http 403', 'could not read from remote repository'],
            'network' => ['could not resolve host', 'connection timed out', 'connection refused', 'network is unreachable', 'ssl certificate problem', 'curl error'],
            'dependency' => ['could not be resolved to an installable set', 'your requirements could not be resolved'],
        ] as $category => $patterns) {
            foreach ($patterns as $pattern) {
                if (str_contains($output, $pattern)) {
                    return $category;
                }
            }
        }
        return 'unknown';
    }

    public static function message(string $category): string
    {
        return match ($category) {
            'rate_limit' => 'Repository API rate limit reached. Retry later or check dedicated authentication.',
            'authentication' => 'Repository access or authentication failed. Check dedicated Composer credentials and repository permissions.',
            'network' => 'Repository connectivity failed. Check network, DNS and TLS configuration.',
            'dependency' => 'Dependency resolution failed. Review package constraints in the terminal.',
            'timeout' => 'Composer operation timed out. Check repository connectivity before retrying.',
            default => 'Composer operation failed. Review diagnostics privately in the terminal.',
        };
    }
}
