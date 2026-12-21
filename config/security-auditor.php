<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Web dashboard
    |--------------------------------------------------------------------------
    | Enables Livewire dashboard, history and backup routes. Requires Livewire,
    | authentication and the appropriate host authorization gates.
    */
    'web_enabled' => env('SECURITY_AUDITOR_WEB_ENABLED', false),

    // Optional explicit user IDs from the default Laravel web session guard.
    // Use strings. Existing application gates take precedence.
    'authorization' => [
        'run-security-audit' => [],
        'run-security-remediation' => [],
        'run-production-security-remediation' => [],
        'run-security-rollback' => [],
        'run-production-security-rollback' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Background Composer remediation
    |--------------------------------------------------------------------------
    */
    'remediation' => [
        // Opt in to background Composer updates.
        // Requires run-security-audit and run-security-remediation permissions.
        'enabled' => env('SECURITY_AUDITOR_REMEDIATION_ENABLED', false),

        // Separate production opt-in. The host must also define a production gate.
        'allow_production' => env('SECURITY_AUDITOR_ALLOW_PRODUCTION_REMEDIATION', false),
        'production_worker_uid' => env('SECURITY_AUDITOR_PRODUCTION_WORKER_UID'),
        'production_scheduled' => env('SECURITY_AUDITOR_PRODUCTION_SCHEDULED', false),
        // Use security-health:database or a read-only application check that works in file maintenance mode.
        'production_health_command' => env('SECURITY_AUDITOR_PRODUCTION_HEALTH_COMMAND'),


        // Named Laravel queue connection using the database or Redis driver.
        // Requires retry_after > 1900 seconds and a dedicated worker listening
        // on security-remediation (timeout 1800 seconds, tries 1).
        // Host database queues need a valid DB_QUEUE_CONNECTION (or null),
        // DB_QUEUE_TABLE and DB_QUEUE; see security:doctor and README.
        'connection' => env('SECURITY_AUDITOR_QUEUE_CONNECTION', 'database'),
        // Host queue.failed must use a valid persistent driver; e.g. QUEUE_FAILED_DRIVER=database-uuids.
    ],

    // Experimental coordinator; no automatic execution until integration is complete.
    'orchestration' => [
        'enabled' => env('SECURITY_AUDITOR_ORCHESTRATION_ENABLED', false),
        // Explicit effective UID of the dedicated non-root service account.
        'service_uid' => env('SECURITY_AUDITOR_ORCHESTRATION_SERVICE_UID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Manual rollback
    |--------------------------------------------------------------------------
    | Restore a verified Composer backup. Production rollback additionally
    | requires a run-production-security-rollback gate.
    | Requires remediation enabled and the additional run-security-rollback gate.
    | Disabled by default; restoration may reintroduce vulnerabilities.
    */
    'rollback' => [
        'enabled' => env('SECURITY_AUDITOR_ROLLBACK_ENABLED', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Executable paths
    |--------------------------------------------------------------------------
    | Optional trusted absolute paths accessible to the executing account.
    | Null enables automatic discovery. Explicit paths help with NVM and
    | differences between terminal, PHP-FPM and queue worker environments.
    */
    'executables' => [
        // Composer executable; discovered from PATH when omitted.
        'composer' => env('SECURITY_AUDITOR_COMPOSER'),

        // Node.js executable; npm's sibling node is preferred before PATH.
        'node' => env('SECURITY_AUDITOR_NODE'),

        // npm executable; discovered from PATH when omitted.
        'npm' => env('SECURITY_AUDITOR_NPM'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Private audit environment directories
    |--------------------------------------------------------------------------
    | Optional absolute writable directories. Keep outside public web roots.
    | Null uses the storage/app/security-auditor defaults shown below.
    | Composer audit and mutation workers use these paths; provision private directories for each executing identity.
    */
    'environment' => [
        // Composer home: storage/app/security-auditor/composer.
        'COMPOSER_HOME' => env('SECURITY_AUDITOR_COMPOSER_HOME'),

        // Composer cache: storage/app/security-auditor/composer-cache.
        'COMPOSER_CACHE_DIR' => env('SECURITY_AUDITOR_COMPOSER_CACHE_DIR'),

        // npm cache: storage/app/security-auditor/npm-cache.
        'npm_config_cache' => env('SECURITY_AUDITOR_NPM_CACHE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Automated application verification (experimental)
    |--------------------------------------------------------------------------
    | Runs Artisan tests after background dependency changes. Requires a
    | disposable local/testing host, PDO SQLite and uncached configuration.
    | Test environment overrides are NOT a security sandbox.
    */
    'verification' => [
        // Remediation and rollback tests before and after changes.
        // Enable the supported Pest/PHPUnit runner with --stop-on-failure. A failed test or timeout
        // triggers an attempt to recover the previous dependency state.
        'enabled' => env('SECURITY_AUDITOR_TEST_ENABLED', false),

        // Required true when verification is enabled. Operator attestation
        // that the host has no live credentials or access to live services.
        // This flag does not create or enforce isolation.
        'isolated_host' => env('SECURITY_AUDITOR_TEST_ISOLATED_HOST', false),

        // Maximum test subprocess runtime in seconds; valid range 1–120.
        // Does not change the overall queue worker timeout.
        'timeout' => (int) env('SECURITY_AUDITOR_TEST_TIMEOUT', 120),
    ],
];
