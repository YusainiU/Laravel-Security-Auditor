# Security audit foundation

Install in a Laravel 12/13 development project using a VCS repository for this package and `composer require simplydigital/laravel-security-auditor:dev-feature/security-audit-foundation --dev`.

Run `php artisan security:audit --composer` or `--npm` for live dependency advisory checks. The default command also inspects PHP CLI version; PHP CVE matching is not implemented and returns incomplete. Exit codes: 0 passed, 1 findings, 2 incomplete (takes precedence). No dependency updates are performed. Requires Composer and npm on PATH as applicable and network access. NPM audit sends dependency metadata to the configured registry. Composer audit disables plugins and scripts; private repositories requiring plugins may fail. Laravel 13 requires PHP 8.3 or higher according to the host framework's own constraints; Composer resolves the actual compatible version. This is a development foundation, not a release.
