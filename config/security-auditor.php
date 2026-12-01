<?php
return [
    'rollback' => ['enabled' => env('SECURITY_AUDITOR_ROLLBACK_ENABLED', false)],
    'web_enabled' => false,
    'remediation' => ['enabled' => false, 'connection' => 'database'],
    'executables' => [
        'composer' => env('SECURITY_AUDITOR_COMPOSER'),
        'node' => env('SECURITY_AUDITOR_NODE'),
        'npm' => env('SECURITY_AUDITOR_NPM'),
    ],
    'environment' => [
        'COMPOSER_HOME' => null,
        'COMPOSER_CACHE_DIR' => null,
        'npm_config_cache' => null,
    ],
];
