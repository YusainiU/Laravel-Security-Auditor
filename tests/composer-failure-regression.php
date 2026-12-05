<?php

require_once __DIR__.'/../src/Reporting/ComposerFailure.php';

use Simplydigital\SecurityAuditor\Reporting\ComposerFailure;

$secret = 'synthetic-secret-not-for-display';
$cases = [
    'Permission denied (publickey)' => 'authentication',
    'API rate limit exceeded' => 'rate_limit',
    'HTTP 429' => 'rate_limit',
    '[429]' => 'rate_limit',
    'X-RateLimit-Remaining: 0' => 'rate_limit',
    '[403]' => 'access_denied',
    'Could not authenticate against github.com [403]' => 'authentication',
    'Process exceeded the timeout' => 'timeout',
    'Could not resolve host' => 'network',
    'Your requirements could not be resolved to an installable set' => 'dependency',
    'Unexpected process failure' => 'unknown',
];

foreach ($cases as $input => $expected) {
    $actual = ComposerFailure::classify($input.' '.$secret);
    if ($actual !== $expected || str_contains(ComposerFailure::message($actual), $secret)) {
        throw new RuntimeException('Composer failure classification regression: '.$expected);
    }
}
if (!str_contains(ComposerFailure::message('timeout'), 'timed out')) {
    throw new RuntimeException('Timeout diagnostic regression.');
}
echo "Composer failure classification: 12 checks passed.\n";
