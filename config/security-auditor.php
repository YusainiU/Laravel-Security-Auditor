<?php
return [
    'web_enabled' => false,
    'remediation' => ['enabled' => false, 'connection' => 'database'],
    'executables' => [
        'composer' => null,
        'npm' => null,
    ],
    'environment' => [
        'COMPOSER_HOME' => null,
        'COMPOSER_CACHE_DIR' => null,
        'npm_config_cache' => null,
    ],
];
