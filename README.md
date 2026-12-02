# Laravel Security Auditor

A reusable Laravel package for auditing locked Composer and npm dependencies, reviewing security findings and previewing dependency updates.

**Current release: v0.2.0 — audit-focused release.** Licensed under GPL-3.0-or-later.

## Contents

- [Requirements](#requirements)
- [Install from GitHub](#install-from-github)
- [Run security audits](#run-security-audits)
- [Optional web dashboard](#optional-web-dashboard)
- [Deploy to production](#deploy-to-production)
- [Update the package](#update-the-package)
- [Optional dependency backups](#optional-dependency-backups)
- [Experimental features](#experimental-features)
- [Troubleshooting](#troubleshooting)

## Features and release boundaries

| Feature | Availability |
| --- | --- |
| Composer and npm dependency audits | Supported |
| PHP CLI version inspection | Informational; not CVE verification |
| Installation diagnostics | Supported |
| Authenticated Livewire dashboard | Optional |
| Composer and npm remediation previews | Dry run only |
| Dependency snapshots and verification | Optional; private non-root POSIX storage required |
| History and backup inventory | Optional; administrator authorization required |
| Background Composer remediation, rollback, retention and recovery | Experimental; isolated non-production testing only |
| Production automatic remediation | Unsupported and prohibited |
| Direct CLI apply and npm apply | Disabled / not implemented |

An audit is not a complete security assessment. A clean advisory report does not prove that the application is secure.

## Requirements

- An existing, working Laravel 12 or 13 application.
- PHP 8.3 or later **and** the version/extensions required by your host application and Laravel version (Laravel 13 requires PHP 8.3 or later; Composer is authoritative for the complete dependency set).
- A current Composer 2 release supporting audit, locked JSON output and minimal-change updates.
- Git and access to GitHub and the configured advisory/package services.
- A valid composer.json and composer.lock.
- For npm auditing: compatible Node.js and npm, and package-lock.json.
- For the optional dashboard: compatible Livewire 4, existing authentication and administrator authorization.
- For optional snapshots and experimental recovery: Linux/POSIX, non-root ownership, supported filesystem layout and sufficient disk space.

The normal CLI audit does not require a remediation queue worker, a new Node installation for PHP-only projects, or changes to your application's authentication.

## Install from GitHub

Perform installation on a development or staging copy first. Do not resolve new dependencies directly on a live production application. Run commands as your normal application/deployment account, not root. Stop on any unexpected error; do not continue to the next step.

### Step 1 — Locate and protect your application

Replace the example directory with your own existing Laravel application root.

```bash
cd /var/www/my-laravel-app &&
test -f artisan &&
test -f composer.json &&
test -f composer.lock &&
pwd
```

If any check fails, stop and locate the correct directory. Do not run these commands inside vendor, a package checkout or a parent directory. If Composer asks to use a parent composer.json, decline.

Make a verified application and database backup using your existing backup procedure. Include private configuration, uploaded files and the current dependency lock file; protect credentials. For a Git-managed application:

```bash
git status
```

Commit or otherwise preserve intended changes before starting. Create a dedicated integration branch if appropriate:

```bash
git switch -c feature/security-auditor-integration
```

Check the existing application before changing dependencies:

```bash
php -v
composer --version
git --version
php artisan --version
composer validate
composer check-platform-reqs
```

Run your existing application tests on an isolated test database. If the application is already broken, resolve that first.

### Step 2 — Register the GitHub repository and install

Inspect existing Composer repositories:

```bash
composer config repositories
```

If a previous local path or development repository supplies this same package, remove or replace only that entry after reviewing composer.json. Preserve unrelated repositories.

```bash
composer config repositories.security-auditor vcs https://github.com/YusainiU/Laravel-Security-Auditor.git &&
composer require 'simplydigital/laravel-security-auditor:^0.2.0'
```

Composer installs the tagged release into the host application's vendor directory. No manual clone, copy into packages, or service-provider registration is necessary. The constraint permits compatible 0.2.x releases, not 0.3.x.

Alternatively, if the package is available through Packagist and no conflicting repository entry exists, the require command alone is sufficient. Choose one installation method.

Do not use --ignore-platform-reqs, disable Composer security blocking, or run a blanket composer update to force installation. If Composer fails, review the error and git diff before retrying.

### Step 3 — Verify installation

```bash
composer show simplydigital/laravel-security-auditor &&
composer show --locked simplydigital/laravel-security-auditor &&
php artisan list security
```

Confirm the installed and locked versions agree and are a tagged 0.2.x release. Confirm security:audit, security:fix and security:doctor appear. Stop if the package is absent or still uses a dev branch.

### Step 4 — Publish and configure

For a new installation with no existing config/security-auditor.php:

```bash
php artisan vendor:publish --tag=security-auditor-config
```

If the file already exists, compare it with vendor/simplydigital/laravel-security-auditor/config/security-auditor.php and merge missing keys manually. Never force-publish over custom settings.

Edit the existing host .env (do not replace it). Add or update each key once:

```dotenv
SECURITY_AUDITOR_WEB_ENABLED=false
SECURITY_AUDITOR_REMEDIATION_ENABLED=false
SECURITY_AUDITOR_ALLOW_PRODUCTION_REMEDIATION=false
SECURITY_AUDITOR_ROLLBACK_ENABLED=false
SECURITY_AUDITOR_TEST_ENABLED=false
SECURITY_AUDITOR_TEST_ISOLATED_HOST=false
```

Keep existing APP_KEY, APP_ENV, database, cache and queue settings. Never regenerate an existing key or change APP_ENV to bypass safety restrictions. Do not commit .env.

```bash
php artisan config:clear
```

### Step 5 — Review and apply migrations

The package automatically loads its migrations for remediation history, verification and retention. Do not publish, copy or recreate them manually.

```bash
php artisan migrate:status
```

Review **all** pending migrations, including unrelated host migrations, and confirm the selected database and backup. Then:

```bash
php artisan migrate &&
php artisan migrate:status
```

If database cache is configured, cache and cache_locks must exist. If absent, inspect existing host migrations before generating a cache migration. Never use migrate:fresh, migrate:reset or db:wipe on an existing database. If migration fails, stop and investigate; do not blindly roll back a batch.

### Step 6 — Prepare private audit directories

Run as the non-root account that will execute CLI audits. For the default storage layout, inspect existing paths and ownership first. If missing, create private directories:

```bash
mkdir -p storage/app/security-auditor &&
install -d -m 0700 storage/app/security-auditor/composer &&
install -d -m 0700 storage/app/security-auditor/composer-cache &&
install -d -m 0700 storage/app/security-auditor/npm-cache
```

Do not run these commands over directories owned by another account; arrange separate private directories instead. Keep them outside public web roots. Never use chmod 777 or recursively change application ownership.

If executable discovery fails, set the relevant SECURITY_AUDITOR_COMPOSER, SECURITY_AUDITOR_NODE or SECURITY_AUDITOR_NPM to trusted absolute executable paths obtained using command -v. For custom audit directories use SECURITY_AUDITOR_COMPOSER_HOME, SECURITY_AUDITOR_COMPOSER_CACHE_DIR and SECURITY_AUDITOR_NPM_CACHE.

### Step 7 — Verify and run your first audit

```bash
php artisan security:doctor
php artisan security:audit --composer
composer check-platform-reqs
```

If the host has npm dependencies and a lock file:

```bash
php artisan security:audit --npm
```

Doctor checks the current execution account, configuration, tables, executables and permissions. Review all failures. Queue/worker/lock warnings can be expected for audit-only installations; do not enable remediation merely to eliminate them. Doctor is not proof of recovery readiness.

Run the host application's existing test command (for example vendor/bin/phpunit or vendor/bin/pest, whichever is installed). Verify normal application functions. Commit reviewed composer.json, composer.lock and published configuration changes to the host repository. CLI-only installation is now complete.

## Run security audits

| Command | Purpose |
| --- | --- |
| php artisan security:audit --composer | Audit locked PHP dependencies |
| php artisan security:audit --npm | Audit locked frontend dependencies |
| php artisan security:audit --composer --npm | Audit both dependency sets |
| php artisan security:audit --php | Inspect PHP CLI version |
| php artisan security:doctor | Installation diagnostics |
| php artisan security:fix --composer | Preview Composer changes |
| php artisan security:fix --npm | Preview npm changes |

Audit exit codes: 0 = passed/not applicable; 1 = findings; 2 = incomplete or failed. The default security:audit includes PHP inspection, which returns 2 because PHP CVEs are not verified. Prefer explicit dependency scanner options. An incomplete audit takes precedence over findings.

A finding is not an installation failure. Review the affected packages and advisory details. Preview changes, then resolve vulnerabilities using normal Composer/npm workflows in development, review the lock-file diff, run platform checks and application tests, and deploy the tested lock file. Never apply an unreviewed update on production.

## Optional web dashboard

### Step 1 — Check Livewire and authentication

```bash
composer show livewire/livewire
```

If absent, install compatible Livewire 4 on the development copy only, after reviewing the dependency plan:

```bash
composer require 'livewire/livewire:^4.0' --dry-run
```

If compatible, run the same command without --dry-run and retest the host. Do not upgrade an existing incompatible Livewire installation just to enable this dashboard; CLI auditing remains available.

The application must already provide authentication and a login route.

### Step 2 — Authorize access before enabling routes

In the existing boot method of app/Providers/AppServiceProvider.php, integrate these gate names with your application's real administrator policy. This safe example denies access until you implement that policy:

```php
\Illuminate\Support\Facades\Gate::define('run-security-audit', fn ($user) => false);
\Illuminate\Support\Facades\Gate::define('run-security-remediation', fn ($user) => false);
\Illuminate\Support\Facades\Gate::define('run-security-rollback', fn ($user) => false);
```

Replace the audit gate's false with your verified administrator permission check. Do not duplicate existing gates, replace the provider or authorize all authenticated users. No universal admin field is assumed. History and backup inventory require both audit and remediation gates; granting the latter is optional and does not enable mutation while remediation is disabled. Keep rollback denied for normal use. These pages are application-wide, not tenant-scoped.

### Step 3 — Prepare web account permissions

On Apache/PHP-FPM or other multi-account deployments, identify the actual PHP execution account. CLI success does not establish web access. Inspect the application and storage ancestors with ls -ld and namei -l on Linux.

For example, on Ubuntu with PHP running as www-data, create a separate private subtree (only after confirming the account and parent traversal permissions):

```bash
sudo install -d -o www-data -g www-data -m 0700 storage/app/security-auditor/web &&
sudo install -d -o www-data -g www-data -m 0700 \
    storage/app/security-auditor/web/composer \
    storage/app/security-auditor/web/composer-cache \
    storage/app/security-auditor/web/npm-cache
```

Do not change existing unrelated ownership. Arrange narrowly scoped ancestor traversal with your administrator if necessary. Verify access as the actual web account. Use absolute paths in .env, replacing the generic example:

```dotenv
SECURITY_AUDITOR_COMPOSER_HOME=/var/www/my-laravel-app/storage/app/security-auditor/web/composer
SECURITY_AUDITOR_COMPOSER_CACHE_DIR=/var/www/my-laravel-app/storage/app/security-auditor/web/composer-cache
SECURITY_AUDITOR_NPM_CACHE=/var/www/my-laravel-app/storage/app/security-auditor/web/npm-cache
```

These settings also affect CLI invocations. For CLI audits as the deployment account, retain the private CLI directories created in installation step 6. With uncached configuration, use process-local overrides as shown below. If production configuration is cached, also set APP_CONFIG_CACHE to an unused path in a private directory owned by the CLI account for that invocation rather than clearing live caches just to audit.

```bash
SECURITY_AUDITOR_COMPOSER_HOME="$PWD/storage/app/security-auditor/composer" \
SECURITY_AUDITOR_COMPOSER_CACHE_DIR="$PWD/storage/app/security-auditor/composer-cache" \
SECURITY_AUDITOR_NPM_CACHE="$PWD/storage/app/security-auditor/npm-cache" \
php artisan security:audit --composer
```

Verify web directory access before enabling the dashboard (replace www-data if necessary):

```bash
for dir in composer composer-cache npm-cache; do
    sudo -u www-data test -x "storage/app/security-auditor/web/$dir" &&
    sudo -u www-data test -w "storage/app/security-auditor/web/$dir" || exit 1
done
```

Run the access check in a separate shell or script; a nonzero result means stop and correct permissions. Do not share private Composer credentials or grant the web account write access to source/vendor. Preserve these permissions during deployments.

### Step 4 — Enable and test

Set SECURITY_AUDITOR_WEB_ENABLED=true in the host .env. Keep remediation, production opt-in, rollback and test verification false.

```bash
php artisan config:clear &&
php artisan route:clear &&
php artisan view:clear &&
php artisan route:list --name=security-auditor
```

Sign in as an authorized administrator and visit /security-auditor relative to the application base URL. Optional history and backup pages are /security-auditor/history and /security-auditor/backups. Test guest and non-admin denial, authorized access and the Composer audit. If applicable test npm auditing too. A worker is not required for read-only audits or previews. Web scans run synchronously and may encounter request timeouts.

## Deploy to production

Use your existing tested deployment procedure and maintenance/release strategy. Back up the application and database first. Deploy the reviewed host commit and lock file, not a development branch or a manually copied vendor directory.

Keep APP_ENV=production, APP_DEBUG=false and all mutation/test flags false. Enable the web flag only after implementing authorization and account permissions.

With the application safely quiesced according to your deployment procedure, run from the deployed application root:

```bash
composer install --no-dev --optimize-autoloader &&
php artisan config:clear &&
php artisan migrate:status
```

Review pending migrations against the intended database before proceeding:

```bash
php artisan migrate --force &&
php artisan route:clear &&
php artisan view:clear &&
php artisan config:cache &&
composer check-platform-reqs
```

Rebuild any other caches required by the host, restart its long-running processes using its normal procedure, and verify login, core functions, authorized dashboard access and dependency audits using the correct execution account. Do not run development tests against production data. Do not start a remediation worker on production. If deployment fails, keep the application in its safe maintenance/release state and use the host's verified recovery procedure; do not improvise a database rollback.

## Update the package

### Step 1 — Prepare

Update on a development/staging copy. Back up application and database, review release notes and ensure a clean working tree. Stop any experimental remediation worker when idle; confirm no queued, running or unresolved recovery operations. If a recovery marker exists, stop and investigate before changing dependencies. Keep experimental features disabled.

### Step 2 — Preview and install the update

From the host application root:

```bash
composer show simplydigital/laravel-security-auditor
composer outdated simplydigital/laravel-security-auditor
composer update simplydigital/laravel-security-auditor --dry-run
```

Review the proposed changes. If compatible:

```bash
composer update simplydigital/laravel-security-auditor
```

This updates within the existing version constraint. For migration from a dev branch or older release to the 0.2 series, use composer require 'simplydigital/laravel-security-auditor:^0.2.0' instead. For future release series, review their upgrade instructions before changing constraints. If dependency resolution fails, investigate with composer why-not and review any additional dependency changes; do not force a broad update.

### Step 3 — Synchronize configuration and database

Compare published config/security-auditor.php with the new vendor default and merge new keys, preserving custom settings. Review the new release's environment reference; do not overwrite .env.

```bash
php artisan config:clear &&
php artisan migrate:status
```

After reviewing all pending migrations and confirming backups:

```bash
php artisan migrate &&
php artisan route:clear &&
php artisan view:clear &&
composer check-platform-reqs
```

### Step 4 — Verify and deploy

```bash
composer show simplydigital/laravel-security-auditor
composer audit
php artisan security:audit --composer
php artisan security:doctor
```

Run the host test suite, verify the web interface if enabled, and review git diff. Commit the tested manifests, configuration and any intended host changes. Deploy using [Deploy to production](#deploy-to-production). Production uses composer install from the tested lock file, not composer update.

If verification fails, do not deploy. Restore the known-good application and database state using your verified host backup/release procedure. Restoring only composer.lock does not reverse database changes.

## Optional dependency backups

For isolated non-production use, the package can create and verify private snapshots of Composer manifests, the default vendor directory and certain explicitly declared linked path packages. These are not full application or database backups.

Stop concurrent dependency changes and local package edits. Run as the non-root owner of the private backup directory. Inspect existing paths first; do not change another account's ownership. On a new single-account Linux setup:

```bash
install -d -m 0700 storage/app/security-auditor/backups
```

Provision the deployment lock **once**, only if absent, while all related operations are stopped:

```bash
(umask 077; set -C; : > storage/app/security-auditor/deployment.lock)
```

Never replace, truncate or remove an existing lock. If it already exists, skip creation and verify its safety and access. All cooperating operations must use the same inode. The lock is advisory, not a guarantee against concurrent external changes.

```bash
php artisan security:deployment-lock &&
php artisan security:backup-create
```

Copy the actual backup ID printed by the command and substitute it below:

```bash
php artisan security:backup-verify BACKUP_ID
```

Verification records the latest result in the database; it checks local integrity, not authenticity or recoverability. Snapshots require sufficient free disk space, reject unsupported links/layouts, and may contain sensitive files. Keep them private and maintain independent full backups. Do not enable automatic retention or delete recovery evidence as part of normal installation or updates.

## Experimental features

Background Composer remediation, rollback, automatic retention, offline staging and external live recovery are **not part of the normal installation workflow**. Keep them disabled on real applications. They require a disposable isolated host, reviewed authorization, non-root ownership, private storage, shared queue/cache, deployment coordination, maintenance mode and independent recovery capability.

For laboratory testing only, the dedicated worker uses the configured database or Redis connection, retry_after greater than 1900 seconds (2100 recommended), timeout 1800 and tries 1. A worker readiness acknowledgement is valid for up to 300 seconds. A successful diagnostic does not establish safe live mutation. Never change the host's default queue/cache just to install the auditor.

See [environment reference](docs/environment.md), [backup and recovery notes](docs/backup-and-recovery.md) and [external recovery notes](docs/external-recovery.md). These include historical development milestones; where older instructions conflict, this release guide takes precedence. Do not execute historical apply or recovery examples against a real application. Direct security:fix --apply is disabled. PHP CVE matching, npm apply and production automatic remediation are not supported. Recovery fixture tests do not establish live crash or power-loss safety.

## Troubleshooting

If a database-backed cache is configured but its tables are missing, use php artisan config:clear before attempting reviewed migrations. Do not run optimize:clear until the cache backend is available: it also clears the application cache. If setup is still blocked, investigate the host's cache configuration rather than changing the production cache or queue driver.


| Problem | Safe next action |
| --- | --- |
| Package not found | Check application root, repository URL, available tags and conflicting path repositories. |
| Dependency conflict | Inspect Composer output and composer why-not simplydigital/laravel-security-auditor 0.2.0. Never bypass platform/security checks. |
| Package missing after deployment | Check it is in require, not require-dev, and install the tested lock file. |
| No security Artisan commands | Check package installation and dont-discover exclusions; run composer dump-autoload and php artisan package:discover, investigate errors. |
| Missing cache or package table | Review existing migrations and database connection; apply reviewed pending migrations after backup. |
| Dashboard 404 | Check web flag, Livewire availability and route cache/list. |
| Dashboard 403 | Check the actual administrator gate; do not remove authorization. |
| Composer home/cache error | Check execution account, private directory ownership, executable path and ancestor traversal. |
| npm exit 127 | Check Node/npm paths for the actual execution account; NVM paths may differ from PHP-FPM PATH. |
| Audit incomplete | Check lock files, registry connectivity, executable permissions and scanner output. |
| Worker warning | Expected when not configured for audit-only use; no worker is required. |
| Pending recovery marker | Stop dependency changes; preserve evidence and seek recovery review. Never delete the marker to bypass protection. |

## Uninstall

Disable web and experimental features, stop idle experimental workers and confirm no pending jobs or recovery markers. Preserve backups/history and review host references to package routes, classes and gates. On a development copy, run composer remove simplydigital/laravel-security-auditor, remove only its obsolete repository entry if applicable, and retest the host. Review removal of published configuration and environment keys separately. Package tables and backup files are not automatically removed; do not drop them or roll back unrelated migrations. Deploy the tested removal through the normal host procedure.

## Contributing and licence

For package development (not installation into an application), clone https://github.com/YusainiU/Laravel-Security-Auditor.git into a separate directory. Review the source and tests; run standalone recovery smoke tests only as a non-root user against their synthetic fixtures. Host integration tests require a separate disposable Laravel application and database.

See [GitHub releases and tags](https://github.com/YusainiU/Laravel-Security-Auditor/tags) and [issues](https://github.com/YusainiU/Laravel-Security-Auditor/issues). Licensed under [GPL-3.0-or-later](LICENSE).
