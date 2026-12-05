<?php

namespace Simplydigital\SecurityAuditor\Reporting;

final class ComposerFailure
{
    public static function classify(string $output): string
    {
        $output = strtolower($output);
        foreach ([
            'rate_limit' => ['rate limit', 'rate-limit', 'http 429', 'http/2 429', '[429]', 'x-ratelimit-remaining: 0', 'secondary rate limit', 'too many requests'],
            'authentication' => ['permission denied (publickey)', 'authentication failed', 'invalid credentials', 'bad credentials', 'could not authenticate', 'http 401', 'could not read from remote repository'],
            'access_denied' => ['http 403', 'http/2 403', '[403]'],
            'timeout' => ['exceeded the timeout', 'operation timed out'],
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
            'access_denied' => 'Repository access denied. Check permissions and API allowance; HTTP 403 alone does not establish the cause.',
            'network' => 'Repository connectivity failed. Check network, DNS and TLS configuration.',
            'dependency' => 'Dependency resolution failed. Review package constraints in the terminal.',
            'timeout' => 'Composer operation timed out. Check repository connectivity before retrying.',
            default => 'Composer operation failed. Review diagnostics privately in the terminal.',
        };
    }
}
