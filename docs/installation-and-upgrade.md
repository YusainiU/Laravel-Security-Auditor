# Installation, upgrade, and uninstall

## Install v1.0.0

Use these commands after the `v1.0.0` tag is available. Run them as a non-root account in a backed-up development checkout of the Laravel application, alongside `artisan`. The package supports Laravel 12 and 13 and PHP ^8.3, subject to the framework's platform requirements. Use Composer with locked audit support and, for npm projects, working Node.js and npm executables.

If the application does not already resolve the package through a trusted repository, add its public Git repository over HTTPS. Review the proposed Composer changes before installing.

```sh
composer config repositories.security-auditor git https://github.com/YusainiU/Laravel-Security-Auditor.git
composer require 'simplydigital/laravel-security-auditor:1.0.0' --dry-run
composer require 'simplydigital/laravel-security-auditor:1.0.0'
composer show --locked simplydigital/laravel-security-auditor
php artisan list security
php artisan security:audit --composer
```

Audit exit 0 means clean or not applicable, 1 means findings, and 2 means incomplete. Run `php artisan security:audit --npm` for npm projects. Use trusted executables and separate private audit caches for each executing account. See [configuration](environment.md) and [scheduled audits](cli-reference.md#scheduled-audits).

### Publish configuration and migrate

Publish defaults once with `php artisan vendor:publish --tag=security-auditor-config`. Before enabling database-backed features, review `php artisan migrate:status` and the pending migrations, back up the database, and run `php artisan migrate` through the application’s normal release procedure. The optional legacy retirement ledger is outside ordinary migrations.

For the optional dashboard, install compatible Livewire 4 and configure [administrator access](web-dashboard.md#configure-administrator-access). Keep mutation disabled on audit-only installations. [Production Composer remediation](production-remediation.md) requires separate opt-in and acceptance on that installation.

## Upgrade an existing installation

1. Record the installed version, read the [changelog](../CHANGELOG.md), and preserve configuration, snapshots, queue state, and remediation history. Resolve outstanding recovery and settle active work before upgrading.
2. In an isolated development checkout, use the reviewed v1.0.0 constraint above. Review the lockfile diff and pending migrations, verify platform requirements, run application tests, and repeat the audits. Merge changes into published configuration without overwriting local settings.
3. Deploy using the application's normal release procedure and keep activation disabled during the upgrade. Refresh affected caches and restart idle workers with the updated dependencies. Run `php artisan security:doctor` under the intended audit identity.

For a pre-release review, record the exact candidate commit in the application lockfile and verify its source reference. Review an Auditor upgrade separately from its dependency proposals. See [compatibility](compatibility.md) and [troubleshooting](troubleshooting.md).

## Uninstall safely

1. **Stop new work and settle existing operations.** Freeze new approvals and remove or pause Auditor-specific scheduled audit, remediation and retention tasks, including external timers. Keep the installed package, authorized review access and recovery configuration available while reviewing history and the dedicated queue. Finish an active protected operation or use the supported refusal and recovery procedures for unsettled work. Check for queued, reserved, and failed Auditor jobs. Preserve records of their disposition and ensure no old job can be retried after removal. Stop the dedicated worker once work is settled. Shared Laravel workers and schedulers may serve unrelated tasks.
2. **Resolve recovery holds before removal.** Preserve locks, journals, pending markers and maintenance ownership while following [backup and recovery](backup-and-recovery.md). For a verified automatic production restore, use the [restore review procedure](production-remediation.md#failed-updates-and-recovery). If restoration remains uncertain, keep the protective hold and postpone uninstall. An acknowledgement alone does not establish recovery.
3. **Retain evidence.** Export or back up remediation history, audit output, verification and approval records, operation evidence, and dependency snapshots. Protect credentials and private paths. Confirm that authorized operators can read the retained copies and that required backups verify before making changes.
4. **Remove application references, then remove the package.** Review schedule declarations, dedicated worker definitions, dashboard links and views, service-provider references, and package-specific gates. Remove the published `config/security-auditor.php` and unused `SECURITY_AUDITOR_*` settings while preserving shared application configuration. Clear or rebuild affected configuration, route and view caches through the normal application release procedure. In a development checkout run `composer remove simplydigital/laravel-security-auditor`, review the lockfile diff, and verify application boot and the remaining schedules before deploying. Remove a root Composer repository entry only if it served this package alone. Keep Livewire and other shared dependencies when the application still uses them.
5. **Decide separately whether to clean up stored data.** Composer removal leaves Auditor tables, migration records, and filesystem backups in place. Retaining them preserves history and simplifies later review. If retention and reinstatement requirements permit deletion, export and verify the records first and use an explicitly reviewed database cleanup limited to Auditor-owned tables and their matching migration records. Dropping those tables permanently removes stored remediation history, verification records, settings and any legacy orchestration state. Keep table and migration history consistent if reinstalling later. Avoid broad migration rollback, database resets, and deletion of shared queue, cache or application tables. Review artifact retention separately and preserve all required recovery evidence.
