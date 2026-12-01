# Security audit foundation

Install in a Laravel 12/13 development project using a VCS repository for this package and `composer require simplydigital/laravel-security-auditor:dev-feature/security-audit-foundation --dev`.

Run `php artisan security:audit --composer` or `--npm` for live dependency advisory checks. The default command also inspects PHP CLI version; PHP CVE matching is not implemented and returns incomplete. Exit codes: 0 passed, 1 findings, 2 incomplete (takes precedence). No dependency updates are performed. Requires Composer and npm on PATH as applicable and network access. NPM audit sends dependency metadata to the configured registry. Composer audit disables plugins and scripts; private repositories requiring plugins may fail. Laravel 13 requires PHP 8.3 or higher according to the host framework's own constraints; Composer resolves the actual compatible version. This is a development foundation, not a release.

## Node.js and npm execution environments

NVM installations may work in an interactive shell but fail in PHP or Livewire with npm exit 127 because npm uses /usr/bin/env node. Configure a trusted Node/npm installation accessible to the executing account and ensure its bin directory is on that process's PATH. See [npm exit 127 troubleshooting in the README](../README.md#troubleshooting-npm-exit-127-nodejs--nvm) for diagnostic commands, current configuration and native NVM support.

## Backup management and manual rollback

See [Backup and recovery guide](backup-and-recovery.md) for SA-30 inventory, integrity checks, permissions, SA-31 opt-in rollback, migration, worker setup, recovery and testing limitations. The earlier read-only inventory description applies when rollback is disabled (the default). Rollback is experimental and development/testing only.

## Environment variables and application verification

See [complete environment reference](environment.md) and [commented .env example](../.env.example). Merge updated published configuration before using environment settings. SA-32 adds optional application verification, disabled by default. Run the new verification migration before restarting workers. Enable only on an isolated disposable host with no live credentials or service access; SQLite environment overrides alone do not guarantee isolation.
