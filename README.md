# Laravel Security Auditor

A reusable Laravel package for security auditing of Composer and NPM dependencies and PHP runtime inspection.

**Release status.** The repository contains a v0.3.0 stable tag and the v0.4.0-rc.2 orchestration candidate. The current recovery and runtime permission changes are under development. Production use is limited to auditing. PHP CVE matching and npm apply remain outside the current scope.

## Documentation

- [Installation and upgrade](docs/installation-and-upgrade.md)
- [CLI reference](docs/cli-reference.md)
- [Web dashboard and worker](docs/web-dashboard.md)
- [Environment configuration](docs/environment.md)
- [Backup and recovery](docs/backup-and-recovery.md)
- [Troubleshooting](docs/troubleshooting.md)
- [Compatibility](docs/compatibility.md)
- [Security architecture](docs/security-architecture.md)
- [Security policy](SECURITY.md) and [changelog](CHANGELOG.md)

The historical development checkpoints below are retained as evidence, not current operating instructions. Prefer the current guides when older milestones differ.

## Requirements

- PHP 8.3 or later, subject to the host Laravel framework's requirements
- Laravel 12 or 13
- Composer with support for `audit --locked --format=json`
- Node.js and npm for frontend auditing
- Internet access to configured advisory services
- A Composer lock file and, for NPM auditing, a package-lock.json

## Tested compatibility (v0.3.0 development candidate)

Operator integration evidence covers Laravel 12.75.0 on PHP 8.3.37 and 8.4.28, and Laravel 13.45.0 on PHP 8.4.28, with Composer 2.11.3 and Livewire 4.4.11. PHP 8.5 is permitted by the package constraint subject to host dependencies, but formal testing is deferred. Production remediation and rollback are unsupported. See [release readiness](docs/INT17-RELEASE-READINESS.md) for scope and limitations.

## Complete installation guide

Run every command below from the **host Laravel application root** (where artisan and composer.json reside), not from the package checkout. Back up the application and database first. Use a development copy to prepare and test the dependency lock file before production deployment.

### 0. Change to the host application root (required)

Before running any Composer installation commands, change to the directory containing the host application's artisan and composer.json files. For example, on Ubuntu:

```bash
cd /var/www/your-laravel-app
pwd
ls -l composer.json artisan
```

Replace the example path with your own Laravel application root. Both files must exist in the current directory.

**Do not run the installation from packages/Simplydigital, vendor, or the Security Auditor repository itself.** If Composer displays "No composer.json in current directory, do you want to use the one at ...?", answer n, change to the correct application root and rerun the command. Accepting the prompt can use the parent project, but explicitly selecting the root avoids ambiguity.

This is an external Composer dependency. Composer automatically installs it into vendor/simplydigital/laravel-security-auditor (with the default vendor directory). Do not manually clone or copy it into packages/Simplydigital. The host application's composer.json and composer.lock track the dependency.

After installation, complete the mandatory verification in step 1A before publishing configuration or running migrations.

### 1. Install the public release

The GitHub repository is public. Packagist registration is not assumed; the following VCS method works without it.

```bash
composer config repositories.security-auditor vcs https://github.com/YusainiU/Laravel-Security-Auditor.git
composer require simplydigital/laravel-security-auditor:^0.2.0
composer show simplydigital/laravel-security-auditor
```

If replacing a local path repository, inspect `composer config repositories` and remove only the old security-auditor entry (edit composer.json if it is an indexed entry). Preserve unrelated repositories. If prompted to move the package from require-dev to require, answer yes for production dashboard use. Public downloads normally need no private repository credentials, although GitHub API rate limits may require authentication.

For CLI-only development use, --dev is optional; such installations are omitted by composer install --no-dev.

### 1A. Mandatory installation verification — do not skip

The repository configuration command only tells Composer where to find the package. It does not install it. The require command must finish successfully; Composer may revert composer.json and composer.lock if dependency resolution fails.

Immediately after composer require, check its exit status in the same shell:

```bash
echo $?
```

Expected: 0. If nonzero, stop and inspect the original Composer error.

Verify the installed package, locked version, files and Laravel discovery:

```bash
composer show simplydigital/laravel-security-auditor
composer show --locked simplydigital/laravel-security-auditor
ls -ld vendor/simplydigital/laravel-security-auditor
php artisan list security
```

Expected: installed and locked version satisfying the requested ^0.2.0 constraint, an existing vendor directory (assuming Composer's default vendor-dir), and the security:audit and security:fix commands. **Do not proceed to configuration, migrations or worker setup until these checks pass.**

If the package is missing:

- Inspect the original require output. Do not assume a repository configuration entry means installation succeeded.
- Run composer config repositories and composer show --all simplydigital/laravel-security-auditor to check repository selection and available versions. Remove any obsolete local path entry for this package only; preserve unrelated repositories.
- If the requested version is unavailable, verify the public release tag and repository URL. For dependency conflicts, use composer why-not simplydigital/laravel-security-auditor 0.2.0. Do not bypass platform or security checks.
- Check whether the package is under require-dev rather than require. Production composer install --no-dev excludes development dependencies.
- If the package is locked but not installed, check the deployment's Composer install output and install the tested lock file using composer install --no-dev --optimize-autoloader for production (composer install for development). Do not resolve new dependencies on production merely to repair an incomplete deployment.
- If installed but commands are missing, check composer.json for extra.laravel.dont-discover exclusions, then run composer dump-autoload, php artisan package:discover and php artisan config:clear. Recheck php artisan list security. Investigate any discovery errors before continuing.

A missing dashboard route alone may mean the web dashboard is disabled or Livewire is absent; missing security commands indicate a separate installation/discovery problem. A remediation worker is not an installation check and must not be started for production auditing.

### 2. Publish configuration

```bash
php artisan vendor:publish --tag=security-auditor-config
php artisan config:clear
```

For an existing published configuration, compare and merge the vendor defaults rather than overwriting custom settings. See [environment reference](docs/environment.md) and [.env.example](.env.example).

### 3. Prepare the database and run migrations

Ensure the host .env has a valid APP_KEY and working database connection. Do not regenerate an existing application key. Back up the database and inspect all pending host and package migrations.

```bash
php artisan migrate:status
php artisan migrate
php artisan migrate:status
```

The service provider automatically loads the package migrations for security_auditor_remediations, source_backup_id and verification. Do not copy or generate duplicate package migrations. On production, after reviewing the pending migrations and backing up, use php artisan migrate --force instead.

If the host uses CACHE_STORE=database, ensure cache and cache_locks exist. If missing, inspect existing migrations first; only generate php artisan make:cache-table if no existing migration creates them. Temporarily use CACHE_STORE=file and php artisan config:clear if missing cache tables prevent setup; restore the intended cache setting after migrating. Never use migrate:fresh on an existing database.

### 4. Configure executables and permissions

```bash
command -v composer
command -v node
command -v npm
```

Set optional SECURITY_AUDITOR_COMPOSER, SECURITY_AUDITOR_NODE and SECURITY_AUDITOR_NPM in the host .env to the actual trusted absolute paths if automatic discovery fails. Node/npm and package-lock.json are needed only for npm auditing. Ensure the executing account can read the application lock files, access advisory services and write its private audit cache directories. Default directories are storage/app/security-auditor/composer, composer-cache and npm-cache. CLI and web accounts may require separate private cache directories or an explicitly managed access policy. Do not grant the web account write access to source/vendor, use chmod 777, or expose private storage publicly.

#### 4A. Ubuntu / Apache / PHP-FPM: prepare private web audit directories

Required when the dashboard runs under a different OS account from the deployment user. A successful CLI audit does not prove that PHP-FPM can access its audit directories. The error "Cannot create audit directory for COMPOSER_HOME" commonly means missing write or parent traversal permission. Default audit directories are private (0700); a CLI audit may create them before the web account can use them.

From the host application root, identify the actual PHP worker account and inspect permissions:

```bash
ps -eo user,group,comm | grep php-fpm
ls -ld storage storage/app storage/app/security-auditor
namei -l storage/app/security-auditor
```

The following example assumes Ubuntu, deployment user deploy, PHP workers www-data, and parent directories owned by deploy:www-data. Adapt these to your host; do not blindly change unrelated directory ownership. If the auditor parent does not exist, create it as the deployment user first.

```bash
mkdir -p storage/app/security-auditor
sudo chgrp www-data storage/app storage/app/security-auditor
sudo chmod g+x storage/app storage/app/security-auditor
sudo install -d -o www-data -g www-data -m 0700 storage/app/security-auditor/web
sudo install -d -o www-data -g www-data -m 0700 \
    storage/app/security-auditor/web/composer \
    storage/app/security-auditor/web/composer-cache \
    storage/app/security-auditor/web/npm-cache
```

Group execute allows traversal, not directory listing or writing. An uppercase S in drwx--S--- means setgid is present but group execute is missing. Preserve existing necessary host permissions. Verify all ancestor directories are traversable by the worker; do not expose private storage or use chmod 777.

Set the following in the host .env, replacing the example absolute application path:

```dotenv
SECURITY_AUDITOR_COMPOSER_HOME=/var/www/your-laravel-app/storage/app/security-auditor/web/composer
SECURITY_AUDITOR_COMPOSER_CACHE_DIR=/var/www/your-laravel-app/storage/app/security-auditor/web/composer-cache
SECURITY_AUDITOR_NPM_CACHE=/var/www/your-laravel-app/storage/app/security-auditor/web/npm-cache
```

Verify actual access as the web account:

```bash
for dir in composer composer-cache npm-cache; do
    sudo -u www-data test -x "storage/app/security-auditor/web/$dir" &&
    sudo -u www-data test -w "storage/app/security-auditor/web/$dir" &&
    echo "$dir: OK" || echo "$dir: FAILED"
done
php artisan config:clear
```

All three must report OK. Check the published config maps these environment variables, and rebuild configuration cache if used by the deployment. Test the dashboard as an authorized administrator. Do not give the web account write access to application source or vendor.

**CLI versus web:** these .env settings apply to both execution contexts. For CLI audits as the deployment user, create separate private directories and use process-local overrides while configuration is uncached:

```bash
mkdir -p storage/app/security-auditor/cli
chmod 700 storage/app/security-auditor/cli
SECURITY_AUDITOR_COMPOSER_HOME="$PWD/storage/app/security-auditor/cli/composer" \
SECURITY_AUDITOR_COMPOSER_CACHE_DIR="$PWD/storage/app/security-auditor/cli/composer-cache" \
SECURITY_AUDITOR_NPM_CACHE="$PWD/storage/app/security-auditor/cli/npm-cache" \
php artisan security:audit --composer
```

With cached configuration these overrides are not read by Laravel. On a cached production deployment, use the authorized web dashboard or arrange a separate CLI configuration cache path (APP_CONFIG_CACHE pointing to a private, nonexistent file) for the CLI invocation, rather than clearing live configuration solely to run an audit. Ensure the CLI account can read the application and use its configured cache/database. Do not share private Composer credentials between accounts.

**Deployment persistence:** if your host has restore-permissions.sh, deployment hooks or recursive ownership/permission resets, preserve the web audit subtree's owner and 0700 permissions and the necessary parent traversal permissions. Re-run the access checks after each deployment. The package does not change host OS ownership automatically. These steps apply to read-only production auditing; no remediation worker is required.

#### 4B. Run installation diagnostics (development branch)

From the host Laravel application root, run `php artisan security:doctor` after configuring the package and applying reviewed migrations. It checks executable availability, lock files, existing audit directory access, database tables, queue driver and retry timeout, production settings and duplicate environment key names. It does not create directories, run updates or start workers. Missing directories must be prepared before this check passes. Exit 1 indicates failed checks; exit 0 means no failed checks, but warnings may remain. Duplicate detection is a line-based heuristic, not a full dotenv parser. No environment values are printed.

Run under the relevant execution account and configuration; a CLI pass does not establish PHP-FPM or worker readiness. Registry connectivity, actual worker availability, database write permissions and production recovery readiness are not verified. Production remediation remains prohibited in this milestone.

### 5. Verify CLI installation

If you configured dedicated web audit directories in step 4A, use its separate CLI environment instructions for the audit commands below.

```bash
php artisan config:clear
php artisan list security
php artisan security:audit --composer
php artisan security:audit --npm
```

Exit 0 means clean or not applicable, 1 means findings, 2 means incomplete. PHP inspection is not CVE verification and returns 2. CLI-only users can stop here.

### 6. Enable the optional web dashboard

Install Livewire 4 if not already present and compatible with the host:

```bash
composer require livewire/livewire:^4.0
```

The host must already provide authentication and a login route. In .env:

```dotenv
SECURITY_AUDITOR_WEB_ENABLED=true
SECURITY_AUDITOR_REMEDIATION_ENABLED=false
SECURITY_AUDITOR_ROLLBACK_ENABLED=false
SECURITY_AUDITOR_TEST_ENABLED=false
```

Use a cache store supporting atomic locks (shared across web workers; database or Redis recommended). For database cache, complete step 3 first.

In the host app/Providers/AppServiceProvider.php boot method, define gates using the application's real administrator policy. This example deliberately denies access until each policy is implemented:

```php
\Illuminate\Support\Facades\Gate::define('run-security-audit', fn ($user) => false);
\Illuminate\Support\Facades\Gate::define('run-security-remediation', fn ($user) => false);
\Illuminate\Support\Facades\Gate::define('run-security-rollback', fn ($user) => false);
```

Replace false with verified administrator permission checks. Never grant access merely because a user is authenticated. History and backup inventory require both audit and remediation gates even when remediation is disabled; rollback additionally requires the rollback gate. These pages are application-wide, not tenant-scoped.

```bash
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan route:list --name=security-auditor
```

Sign in as an authorized administrator and visit /security-auditor relative to the application base URL (including any deployment subpath). History is at /security-auditor/history and backups at /security-auditor/backups. Test guest and non-admin denial as well as authorized access and both scanners. A queue worker is not needed for read-only auditing or previews. Web scans run synchronously and may encounter request timeouts.

### 7. Optional background remediation and rollback (non-production only)

Only on a backed-up disposable development/testing host, configure the database queue and shared cache as described in [Preparing Laravel queue and cache infrastructure](#preparing-laravel-queue-and-cache-infrastructure). Publish queue configuration if absent (php artisan config:publish queue), ensure jobs, failed_jobs, cache and cache_locks exist, and run pending migrations. Generate missing host migrations only after checking existing ones. Configure database retry_after to read DB_QUEUE_RETRY_AFTER and verify its effective value is 2100.

```dotenv
APP_ENV=local
CACHE_STORE=database
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=2100
QUEUE_FAILED_DRIVER=database-uuids
SECURITY_AUDITOR_QUEUE_CONNECTION=database
SECURITY_AUDITOR_REMEDIATION_ENABLED=true
SECURITY_AUDITOR_ROLLBACK_ENABLED=false
```

Do not change a production application's APP_ENV to bypass restrictions. Configure the gates from step 6 and ensure the non-root CLI worker has the necessary project write access, trusted queue/cache access and PHP pcntl support. Clear configuration before starting the dedicated worker:

```bash
php artisan config:clear
php artisan queue:work database --queue=security-remediation --timeout=1800 --tries=1
```

Keep the worker running, or use the systemd instructions below. Audit Composer, preview remediation, review changes and confirm apply. Check history and backups, run application tests and composer check-platform-reqs. Enable rollback only after reviewing [backup and recovery](docs/backup-and-recovery.md). Optional automated tests require an isolated disposable host, PDO SQLite, uncached configuration and a test runner; see [environment reference](docs/environment.md). Recovery is best effort, not a full application backup.

### 8. Production deployment

Keep APP_ENV=production, APP_DEBUG=false, remediation/rollback/test verification disabled. Commit the tested composer.json and composer.lock, relevant host migrations and safe configuration/gate changes to the host repository; never commit .env or credentials. Deploy using the host's normal release process:

```bash
composer install --no-dev --optimize-autoloader
php artisan config:clear
php artisan migrate:status
php artisan migrate --force
php artisan route:clear
php artisan view:clear
php artisan config:cache
php artisan route:list --name=security-auditor
php artisan security:audit --composer
```

Run migrations only after backup and review. Verify web access and npm audit if applicable. Restart long-running host workers as appropriate. Do not start a remediation worker on production. Resolve vulnerabilities in development, test and deploy the updated lock file.

## Running the package

Laravel auto-discovery registers the Artisan command. Verify it from the application root:

```bash
php artisan list security
```

| Command | Purpose |
| --- | --- |
| `php artisan security:audit` | Run all scanners |
| `php artisan security:audit --composer` | Audit locked PHP and Laravel dependencies |
| `php artisan security:audit --npm` | Audit frontend dependencies |
| `php artisan security:audit --php` | Inspect PHP CLI version |
| `php artisan security:audit --composer --npm` | Run both dependency scanners |
| `php artisan security:audit --help` | Show command options |

Example:

```bash
php artisan security:audit --composer
echo $?
```

### Exit codes

| Code | Meaning |
| --- | --- |
| 0 | Selected audits passed or are not applicable |
| 1 | Dependency issues detected |
| 2 | Audit incomplete or failed |

An incomplete audit takes precedence over findings. The PHP scanner currently reports the CLI version only and returns code 2 because it cannot verify runtime CVEs. Consequently the default full audit currently returns 2. PHP-FPM and Apache runtime versions may differ from CLI PHP.

## Updating the package in your Laravel application

Run Composer and Artisan commands from the **host Laravel application root** (the directory containing artisan), not the package repository.

### Option A: GitHub / VCS installation

If the application uses the GitHub VCS repository:

```bash
composer update simplydigital/laravel-security-auditor
php artisan optimize:clear
composer show simplydigital/laravel-security-auditor
php artisan list security
```

This updates the package within the existing version constraint. If Composer reports a dependency conflict, review it before considering --with-all-dependencies, which may update additional packages. Review composer.lock changes and test before deploying.

### Option B: Local path installation

First update the package checkout. The following example assumes you start in the host Laravel application root, with the package checkout in a sibling directory. Adjust the checkout path as needed; `cd -` returns to the host application:

```bash
cd ../Laravel-Security-Auditor
git switch main
git pull --ff-only origin main
cd -
```

If Composer installed the package as a symbolic link, source changes are immediately available. If it mirrored the package, or package metadata/dependencies changed, run:

```bash
composer update simplydigital/laravel-security-auditor
```

Check whether the package is symlinked:

```bash
ls -ld vendor/simplydigital/laravel-security-auditor
```

For a mirrored path package that remains stale after updating, use `composer reinstall simplydigital/laravel-security-auditor` after confirming the local checkout is current.

### Configuration and verification (both methods)

Published configuration files are not automatically overwritten during updates. Compare config/security-auditor.php with vendor/simplydigital/laravel-security-auditor/config/security-auditor.php and merge any new settings manually. Preserve web_enabled, executable paths and environment settings. Do not force-publish over custom configuration without a backup.

```bash
php artisan optimize:clear
php artisan list security
php artisan security:audit --composer
php artisan test
```

If the web dashboard is enabled, also run:

```bash
php artisan route:list --name=security-auditor
```

Open the dashboard as an authorized administrator and test each scanner. Audit exit code 1 means findings were detected, not that the update failed; exit code 2 means the audit was incomplete.

Run php artisan migrate:status and review and apply pending migrations after updating; stop active remediation workers before updating and restart afterward. In production, deploy tested lock files using composer install rather than resolving updates on the server. Install as a regular dependency for production dashboard use; development dependencies are omitted by composer install --no-dev.

## Uninstalling

From the Laravel application root:

```bash
composer remove simplydigital/laravel-security-auditor
composer config --unset repositories.security-auditor
```

## Package development

From the security auditor repository itself:

```bash
composer validate --strict
composer install
find src -name '*.php' -exec php -l {} \;
```

Do not run composer require for this package inside its own directory. Composer will report that the root package cannot require itself. Install it in a separate Laravel application to exercise Artisan commands.

## Troubleshooting

- **Root package cannot require itself:** change to the Laravel application's directory.
- **Package not found:** check the configured repository, branch name, authentication and local path.
- **Command not found:** run `composer dump-autoload` and `php artisan package:discover` in the application.
- **Audit incomplete:** verify Composer/npm availability, lock files and network access. PHP runtime verification is not implemented yet.
- **Dependency conflict:** inspect Composer's error and use `composer why-not` with the desired package version. Do not bypass platform or security requirements.


### Installation troubleshooting — observed WSL and Ubuntu issues

Run commands from the **host Laravel application root**, not the package checkout or a nested packages directory. Keep experimental integrations on a separate host Git branch. Back up the database and review migrations before applying them. Do not use migrate:fresh to repair an existing installation.

#### Package not found or Artisan security namespace missing

Symptoms: Composer reports that simplydigital/laravel-security-auditor could not be found, or Artisan reports no commands in the security namespace. A public GitHub repository is not automatically a Packagist package.

```bash
pwd
ls -l composer.json artisan
composer config repositories
composer config repositories.security-auditor vcs https://github.com/YusainiU/Laravel-Security-Auditor.git
composer clear-cache
composer show simplydigital/laravel-security-auditor --all
```

Preserve unrelated repositories. Remove an obsolete Security Auditor path repository if it shadows the VCS repository. A cache directory does not exist message during clear-cache is harmless. Install the intended version from the host root (see installation guide); for local testing of this development branch only, use:

```bash
composer require simplydigital/laravel-security-auditor:dev-feature/production-remediation
composer show simplydigital/laravel-security-auditor
php artisan config:clear
php artisan list security
```

The asterisk in Composer's version list denotes the installed version, not necessarily the desired branch. If the package is installed but commands are missing, check package discovery and autoloading as described in step 1A. Do not change global minimum-stability or bypass security checks merely to install an explicit development branch.

If Git refuses to switch to an existing integration branch because composer.json has local changes, inspect git status and git diff first. Save the changes with git stash push -m "Security Auditor repository configuration" -- composer.json, then git switch to the existing branch. Reconfigure the repository there if needed; retain the stash until reviewed rather than blindly popping it onto conflicting changes.

#### COMPOSER_HOME directory creation or audit permission errors

Symptoms: the web dashboard reports Cannot create audit directory for COMPOSER_HOME or an incomplete audit. A CLI audit may work while PHP-FPM fails. Check the actual service account and directory traversal permissions; an uppercase S in a directory's group permission field means setgid is set but group execute is absent.

Follow step 4A for private web audit directories, ancestor traversal and separate CLI paths. Do not grant the web account write access to application source or use chmod 777. Recheck effective configuration after clearing configuration cache.

#### Queue submission failed or missing cache/jobs tables

A generic Queue submission failed message or SQLSTATE[42S02] may indicate missing tables, invalid queue configuration or inaccessible database infrastructure. Check the host Laravel log privately; do not publish raw logs or secrets. In the development branch, run:

```bash
php artisan security:doctor
php artisan migrate:status
ls -l database/migrations/ | grep -E 'jobs|queue|batches|cache'
```

The doctor is not available in v0.1.0. If migrations exist and are pending, review and apply them using php artisan migrate (production deployments require reviewed migrations and --force). Generate only genuinely missing migrations; the queue migration generator may already include failed_jobs and job_batches. If cache tables are absent and prevent cache clearing, follow the missing cache table procedure below. Do not recreate tables merely because the doctor reports a failure.

#### Queue jobs table FAIL even though migrations have run

Observed on a local Laravel 13 installation: jobs, failed_jobs and job_batches existed and migrations were recorded as Ran, but the effective database queue connection, table and queue settings were empty strings. The doctor reported Queue jobs table FAIL. This was a configuration issue, not a missing migration.

```bash
php artisan tinker --execute="dump(config('queue.connections.database'));"
php artisan tinker --execute="dump(['jobs'=>Schema::hasTable('jobs'),'failed_jobs'=>Schema::hasTable('failed_jobs'),'job_batches'=>Schema::hasTable('job_batches')]);"
grep -nE '^(QUEUE_CONNECTION|DB_QUEUE_[A-Z_]+|CACHE_STORE)=' .env
```

For a host using the standard Laravel database queue configuration and a MySQL connection named mysql, set each variable once:

```dotenv
QUEUE_CONNECTION=database
DB_QUEUE_CONNECTION=mysql
DB_QUEUE_TABLE=jobs
DB_QUEUE=default
DB_QUEUE_RETRY_AFTER=2100
QUEUE_FAILED_DRIVER=database-uuids
CACHE_STORE=database
```

Use the actual configured database connection name (not the database name), table and default queue for your host. A null database connection may legitimately select the default connection; an empty table or queue name is not a suitable default. Verify config/queue.php maps these environment variables, and that the configured queue database actually contains the jobs table. The remediation worker listens on security-remediation, not the default queue.

```bash
php artisan config:clear
php artisan tinker --execute="dump(config('queue.connections.database'));"
php artisan security:doctor
echo $?
```

In the observed installation, correcting these settings resolved the failed check without further migrations. Restart any existing workers after configuration changes, only when no remediation is active.

#### Duplicate environment variables and unsafe production settings

The doctor detected duplicate QUEUE_CONNECTION, CACHE_STORE and DB_QUEUE_RETRY_AFTER definitions on WSL; a remote installation also contained conflicting SECURITY_AUDITOR_REMEDIATION_ENABLED entries. List duplicate names without exposing values:

```bash
grep -E '^[A-Za-z_][A-Za-z0-9_]*=' .env | cut -d= -f1 | sort | uniq -d
php artisan env
```

Edit .env privately, retaining one intended definition per key. On a live server use APP_ENV=production and APP_DEBUG=false. In v0.1.0 and this diagnostic milestone, production remediation, rollback and automated application tests remain disabled; do not mislabel production as local to bypass restrictions. Clear configuration cache, verify effective settings and rebuild the cache if appropriate for the deployment. See step 8.

#### Interpreting a successful doctor result

The observed local installation returned 16 PASS, zero FAIL, one WARNING and exit code 0 after correcting duplicate keys and queue settings. The exact count depends on configuration. Worker readiness is not yet automatically verified; this warning is expected in SA-44.1. A CLI pass does not prove PHP-FPM or worker permissions, actual queue consumption, registry connectivity or production recovery readiness. Follow the dedicated worker setup below for non-production remediation only.


## Security and limitations

Audits retrieve current advisories through Composer and npm. They are read-only with respect to project dependencies; npm may write its own cache/logs and sends dependency metadata to its configured registry. Composer plugins and scripts are disabled during auditing, which may affect private repositories that depend on plugins.

A passing dependency audit does not prove that the application or operating system is secure. Check PHP and OS vendor advisories separately. Audits do not apply updates. Optional remediation modifies Composer dependencies; package migrations must be run separately. No OS upgrades are performed.

See [foundation documentation](docs/foundation.md) for additional details.

## Licence

GPL-3.0-or-later.

## Optional web dashboard

Install Livewire in the host Laravel application if it is not already installed (the initial interface targets Livewire 4; integration testing is pending):

```bash
composer require livewire/livewire:^4.0
php artisan vendor:publish --tag=security-auditor-config
```

Set `web_enabled` to true in config/security-auditor.php. The dashboard is disabled by default.

Define a gate in the host application's AppServiceProvider boot method using your actual administrator authorization policy:

```php
\Illuminate\Support\Facades\Gate::define('run-security-audit', function ($user) {
    return false; // Replace with your verified administrator permission check.
});
```

The example intentionally denies access until you implement your policy. Authentication alone is insufficient. The route and Livewire lifecycle/actions enforce the gate.

```bash
php artisan optimize:clear
php artisan route:list --name=security-auditor
```

Visit /security-auditor relative to your application URL while signed in as an authorized administrator.

To embed the dashboard in your own protected Blade layout (with Livewire assets loaded):

```blade
<x-security-auditor::dashboard />
```

Or use the Livewire component directly:

```blade
<livewire:security-auditor.dashboard />
```

The interface executes read-only scans synchronously under the web server account. Composer and npm must be available on its PATH, with appropriate read access and network connectivity. Use a shared cache driver supporting atomic locks to prevent overlapping scans across workers. Long scans may exceed HTTP/PHP timeouts; queued execution is planned. Do not grant the web server write access to application source or sudo privileges. Audit results are transient and are not persisted. Read-only remediation previews are available; background apply requires separate opt-in and authorization and is prohibited in production. Keep the dashboard disabled on production until authorization, runtime limits and integration tests have been verified.

### Dashboard reporting

The dashboard displays summary counts, severity filters, search, locked package versions, advisory links, affected ranges, raw JSON and terminal-only remediation previews. Composer counts individual advisories; npm counts package vulnerability records. Unknown severity is not a risk assessment. Patched Composer versions are not automatically resolved. NPM lockfile version lookup is best effort.

If Composer reports a missing home directory, the scanner now defaults to isolated directories under storage/app/security-auditor. Configure absolute paths using the executables and environment keys in config/security-auditor.php; null selects automatic defaults. Private repository credentials are not automatically copied. Ensure the executing account can write the audit directories.

Run the standalone report regression check from the package root:

```bash
php tests/report-smoke.php
```

## Remediation (development environments)

Direct CLI mutation is disabled in this candidate. Use preview only:

```bash
php artisan security:fix --composer
php artisan security:fix --npm
```

Select exactly one scanner. --apply is refused. The CLI Composer preview uses the dedicated sanitized environment and preserves installation mode. Composer and npm previews suppress raw subprocess diagnostics; use the protected web preview for recognized Composer operations. Background Composer mutation is restricted to non-production; npm apply is unsupported.

### Web remediation preview

After auditing, use the Composer or NPM remediation preview button. It re-audits, runs the solver with --dry-run, and displays status and recognized Composer package operations. Full solver diagnostics and npm change details remain terminal-only. The action requires the existing audit gate, shares the audit lock, and never applies updates. Long previews can exceed web request timeouts; use the CLI in that case.

## Experimental background Composer remediation

This opt-in feature is for disposable development/staging copies only, not production. Back up the entire project and database first. Do not run other Composer commands or deployments concurrently. The worker must be a non-root CLI account with project write access; the web account should not have that access. Queue and cache storage must be trusted and shared between web and CLI. Never expose queue write access to untrusted users.

Merge into the published security-auditor configuration:

```php
'remediation' => ['enabled' => true, 'connection' => 'database'],
```

Define the separate run-security-remediation gate using your application's actual administrator policy, in addition to run-security-audit. The worker rechecks both gates against the requesting user. Configure the database queue retry_after to 2100 seconds in config/queue.php (or DB_QUEUE_RETRY_AFTER=2100 if supported by your application). Ensure jobs and cache tables exist and use a shared database or Redis cache, not array cache. Clear configuration cache.

```bash
php artisan optimize:clear
php artisan queue:work database --queue=security-remediation --timeout=1800 --tries=1
```

Keep the worker terminal open. Run Composer audit, preview, then Apply Composer remediation and confirm. Status is polled on the current page and retained in cache for 24 hours. The job rechecks manifests, audits and previews, backs up manifests, updates with scripts/plugins disabled, audits again and checks platform requirements. On caught update or verification failures it restores manifests and runs Composer install. This is best-effort recovery, not atomic deployment or full vendor backup. Worker termination or timeout can interrupt recovery; do not retry blindly. Restart the worker after dependency changes.

Manual recovery: stop the worker and application traffic, locate storage/app/security-auditor/backups/JOB-ID, restore composer.json and composer.lock from that directory, then run composer install in a controlled environment and test. Preserve the backup until verified. Run independent application tests after success or recovery; optional automated verification is described below. Preview is not a pinned solver transaction. NPM apply is unsupported; background jobs have persistent history.

### Preparing Laravel queue and cache infrastructure

Run all commands below from the host Laravel application root, not the package checkout. Back up the database and review pending migrations before running them.

#### Missing config/queue.php

Laravel 12 and 13 may use framework defaults without a published queue configuration. If the file is absent, run:

```bash
php artisan config:publish queue
```

In config/queue.php, ensure the database connection includes:

```php
'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 90),
```

Keep other existing connection settings unchanged. The remediation worker timeout is 1800 seconds; configure retry_after to 2100 seconds, longer than the worker timeout and remediation lock lifetime.

#### Missing cache table or SQLSTATE[42S02] during optimize:clear

If CACHE_STORE=database was enabled before the cache tables existed, optimize:clear can fail with a missing cache table error. Temporarily set CACHE_STORE=file in .env, then run:

```bash
php artisan config:clear
php artisan optimize:clear
php artisan migrate:status
ls database/migrations | grep cache
```

Check whether cache and cache_locks already exist, including migrations supplied by other packages:

```bash
php artisan tinker --execute="dump(\Illuminate\Support\Facades\Schema::hasTable('cache'), \Illuminate\Support\Facades\Schema::hasTable('cache_locks'));"
```

If an existing migration is pending, review it and run php artisan migrate. If neither table nor its migration exists, generate the migration:

```bash
php artisan make:cache-table
php artisan migrate
```

This creates cache and cache_locks. If only one table exists, or migration history disagrees with the schema, investigate and reconcile before generating a new migration. Do not use migrate:fresh or migrate:reset on an existing application.

#### Check queue tables

```bash
php artisan tinker --execute="dump(\Illuminate\Support\Facades\Schema::hasTable('jobs'), \Illuminate\Support\Facades\Schema::hasTable('failed_jobs'));"
```

If jobs is missing and no migration already creates it, run php artisan make:queue-table. If failed_jobs is missing and no migration creates it, run php artisan make:queue-failed-table. Inspect generated migrations first because some Laravel migrations create multiple queue tables. Then run php artisan migrate after reviewing all pending migrations.

Commit newly generated host application migrations to the host repository so future installations can create the infrastructure.

#### Enable and verify shared database cache and queue

Once tables exist, set in .env (example for a MySQL connection named mysql; adapt to your host and verify config/queue.php):

```ini
CACHE_STORE=database
QUEUE_CONNECTION=database
DB_QUEUE_CONNECTION=mysql
DB_QUEUE_TABLE=jobs
DB_QUEUE=default
DB_QUEUE_RETRY_AFTER=2100
QUEUE_FAILED_DRIVER=database-uuids
```

```bash
php artisan optimize:clear
php artisan config:show queue
php artisan tinker --execute="dump(config('queue.connections.database.retry_after'));"
php artisan tinker --execute="cache()->put('security-auditor-test', 'working', 60); dump(cache()->get('security-auditor-test'));"
```

Expected retry_after: 2100. Expected cache value: working. Verify cache_locks exists as well. Web and worker must use the same cache and queue database and cache prefix. Do not clear the shared cache while remediation is running, as this can remove active locks and job status.

If Tinker is not installed, use the application's database client to verify the tables and config:show to verify configuration.

#### Start and test the worker

After enabling remediation and configuring the authorization gates described above, start the dedicated worker as a non-root development user:

```bash
php artisan queue:work database --queue=security-remediation --timeout=1800 --tries=1
```

Keep the terminal open. Run Composer audit, preview remediation, review proposed changes, then confirm Apply Composer remediation. Wait for the worker status before running another audit. Run php artisan test and composer check-platform-reqs after completion. Restart the worker after dependency changes. Use only a backed-up development copy; automatic recovery is best-effort.


### Running the remediation worker automatically (Ubuntu / systemd)

A manually started Artisan worker is useful for testing but stops when its terminal closes. Supervisor or systemd can keep a worker running and restart it after failures. The following systemd example is for a backed-up development or testing installation only: background remediation remains experimental and is blocked in production.

First complete the queue/cache setup above, including the database queue, shared cache, authorization gates and retry_after of 2100 seconds. Stop any manually started dedicated remediation worker before enabling the service. Confirm the PHP CLI has pcntl support for worker timeouts (php -m), and locate PHP with command -v php. On WSL, systemd must be enabled and running; the service runs when the WSL distribution is running, not necessarily when Windows boots.

Create the service:

```bash
sudo nano /etc/systemd/system/security-auditor-worker.service
```

Example unit (replace the username, group, application path and PHP executable with your actual values):

```ini
[Unit]
Description=Laravel Security Auditor Queue Worker
After=network.target mysql.service

[Service]
Type=simple
User=deploy
Group=www-data
WorkingDirectory=/var/www/your-laravel-app
ExecStart=/usr/bin/php artisan queue:work database --queue=security-remediation --timeout=1800 --tries=1 --sleep=3
Restart=always
RestartSec=5
TimeoutStopSec=1900
KillSignal=SIGTERM

[Install]
WantedBy=multi-user.target
```

Adjust the database service dependency if using a remote database or another database service. The worker must run as a non-root account with access to the application, Composer executable and its home/cache, and permission to update Composer manifests and vendor files and write backups. Do not grant the web server write access to application source code. Ensure the worker and web process can access their required audit directories and share the same cache and queue configuration. Do not weaken permissions globally to solve access errors.

Enable and start:

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now security-auditor-worker
sudo systemctl status security-auditor-worker
sudo journalctl -u security-auditor-worker -f
```

The service should be active (running). It waits for jobs on the dedicated security-remediation queue and returns to waiting after each job. An active service alone does not prove that it can successfully process jobs; verify using the dashboard and worker logs.

| Action | Command |
| --- | --- |
| Start | `sudo systemctl start security-auditor-worker` |
| Stop | `sudo systemctl stop security-auditor-worker` |
| Restart | `sudo systemctl restart security-auditor-worker` |
| Status | `sudo systemctl status security-auditor-worker` |
| Disable automatic startup | `sudo systemctl disable security-auditor-worker` |
| Recent logs | `sudo journalctl -u security-auditor-worker -n 100` |
| Live logs | `sudo journalctl -u security-auditor-worker -f` |

After changing the unit, run systemctl daemon-reload. Restart the worker after application or dependency changes, once active remediation has finished. Avoid forcibly terminating a running remediation or clearing the shared cache while it is active. The longer stop timeout allows time for graceful shutdown but does not guarantee recovery from interruptions.

To remove the service, wait for active jobs to finish, then run:

```bash
sudo systemctl disable --now security-auditor-worker
sudo rm /etc/systemd/system/security-auditor-worker.service
sudo systemctl daemon-reload
```

This removes only the service, not the application, queue records or backups. Use a distinct service name for each application if hosting multiple installations.

Planned enhancements (not yet implemented): guided install-worker.sh and uninstall-worker.sh scripts, a reusable systemd unit template, dashboard worker health monitoring and offline warnings.

## Troubleshooting npm exit 127 (Node.js / NVM)

If the dashboard reports `npm returned empty JSON (exit 127; stdout 0 bytes; stderr 48 bytes)`, a required executable may be missing from the PHP process environment. With NVM, npm often starts with `#!/usr/bin/env node`, so locating npm alone does not guarantee that Node.js is available.

From the host application directory, diagnose:

```bash
node -v
npm -v
command -v node
command -v npm
head -n 1 "$(command -v npm)"
npm audit --json --ignore-scripts
php artisan security:audit --npm
```

A successful terminal audit with zero vulnerabilities does not establish that the web audit ran successfully. PHP-FPM, Apache, WSL development servers and systemd workers may have different PATH values and filesystem permissions.

The current package supports an absolute npm executable in the published config/security-auditor.php:

```php
'executables' => [
    'composer' => null,
    'npm' => '/home/your-user/.nvm/versions/node/v22.21.0/bin/npm',
],
```

Replace the example with your actual path. The runtime resolver now discovers Node beside npm or on the process PATH and prepends its directory to a controlled subprocess PATH. For local development, start the Laravel development server from a shell where NVM is loaded and restart it after changing PATH. For a managed service, configure its execution environment with the trusted Node bin directory and normal system paths, then restart the relevant service. Prefer a system-wide or dedicated service-accessible Node installation for Apache/PHP-FPM rather than granting web accounts broad access to personal home directories. Never make executable directories writable by untrusted accounts. Clear Laravel configuration with php artisan config:clear after editing configuration; do not clear shared cache during active remediation.

### Native NVM support (SA-29A)

Set the following in the host application's .env (replace example paths):
```ini
SECURITY_AUDITOR_NODE=/home/your-user/.nvm/versions/node/v22.21.0/bin/node
SECURITY_AUDITOR_NPM=/home/your-user/.nvm/versions/node/v22.21.0/bin/npm
```
For an existing published config, merge the executable settings from the package config: composer => env('SECURITY_AUDITOR_COMPOSER'), node => env('SECURITY_AUDITOR_NODE'), npm => env('SECURITY_AUDITOR_NPM'). Existing hardcoded settings override these defaults. Run php artisan config:clear and restart the web process if necessary. The resolver uses trusted absolute executable paths, checks Node and npm versions, and shares its PATH with CLI and web npm previews. It does not search arbitrary NVM home directories. npm apply remains unsupported. Run php tests/npm-runtime-smoke.php from the package checkout after composer install. Verify both CLI and dashboard audits in the host application. NVM upgrades can change paths; update them when necessary.

## Persistent remediation history (SA-29 backend)

Before upgrading, finish all queued and running remediation jobs and stop the dedicated worker. Back up the application and database. Update the package, then run:

```bash
php artisan migrate:status
php artisan migrate
php artisan migrate:status
```

The package automatically loads its migration for security_auditor_remediations. Do not publish a duplicate migration. Review all pending host migrations before running migrate. Restart the dedicated worker after the migration and code update. Old queued jobs without a history row are not executed by the new worker.

New background Composer requests create a database record before dispatch. The worker claims a queued record once, checks authorization, records advisory counts (excluding abandoned packages), attempted locked version changes including transitive dependencies, backup ID, start/end timestamps and terminal status. Duration is derived from timestamps. Null counts mean unavailable, not zero. After count and package changes describe the attempted update, even if subsequently rolled back. Recovery count is reserved for future verification; rollback currently restores manifests and runs Composer install, not a new advisory audit. Run independent audits and tests after recovery.

Cache remains the live progress channel. History is not backfilled from older cache entries. Database failures or hard worker termination may leave queued/running records; inspect worker logs and backups before retrying. Do not manually reset a running record. Retention, reconciliation and full integration tests are future work. CLI remediation and npm previews are not recorded by this backend. No raw subprocess output or credentials are stored in history. The user identifier is retained as a string without a foreign key to support host-specific user models.

Inspect recent rows locally using Tinker:

```bash
php artisan tinker --execute="dump(\\Simplydigital\\SecurityAuditor\\Models\\Remediation::query()->latest()->limit(5)->get()->toArray());"
```

Background remediation remains development/testing only.

### Remediation History dashboard (SA-29)

After running the package migration, open Security Auditor and select Remediation History, or visit the application's /security-auditor/history route. Both run-security-audit and run-security-remediation gates are required, including on Livewire requests. History remains readable when remediation is disabled. Authorized users can see all records in the host database; this is not tenant-scoped. Do not grant these gates to tenant-only administrators in a shared database.

The page shows global status totals, 15 records per page, exact job/user/backup ID search, status filtering, and a read-only detail panel with attempted locked package changes. Null counts are unknown. Refresh to see newly completed jobs. The history page provides no deletion, retry or restore action. Existing jobs from before the history migration are not imported.

Verify in a development host: route:list --name=security-auditor, empty history, authorized access, denial for guests and users lacking either gate, filters, pagination and record details. Run php tests/remediation-snapshot-smoke.php from the package checkout. Full Laravel authorization and database integration tests remain outstanding.

## Backup Management (SA-30)

Open Backup Management from Security Auditor or Remediation History, or visit /security-auditor/backups. Both audit and remediation gates are required. Run the SA-29 migration first. The page lists backup directories under storage/app/security-auditor/backups, with ID search, pagination, directory modification time, manifest sizes, SHA-256 digests and associated remediation status. Refresh to recompute checksums. New background Composer backups contain checksums.json, written before updates begin. Legacy backups without checksums are unverified, not verified retroactively. Verified means the two readable JSON manifests match their local recorded digests, not that they are authentic or restorable. Mismatch indicates a digest discrepancy; incomplete indicates missing, unreadable, oversized or structurally invalid manifests. No raw manifest contents, download, deletion or restore action is exposed.

Backup files remain private (0600, directory 0700). The web account must have authorized read access to inspect them; separate worker accounts may prevent inspection. Do not chmod 777 or expose the backup directory through the web server. Missing/unreadable roots may appear empty. Symlink backup directories and manifest files are rejected. Directory modification time is not a guaranteed creation timestamp. This is not a full application or database backup. Verification is not cryptographically authenticated and is not a substitute for recovery testing. Do not modify backups while inspecting or remediating. Run php tests/backup-inventory-smoke.php in the package checkout. Full host authorization and filesystem integration tests remain outstanding.

## Backup management and manual rollback

See [Backup and recovery guide](docs/backup-and-recovery.md) for SA-30 inventory, integrity checks, permissions, SA-31 opt-in rollback, migration, worker setup, recovery and testing limitations. The earlier read-only inventory description applies when rollback is disabled (the default). Rollback is experimental and development/testing only.

## Environment variables and application verification

See [complete environment reference](docs/environment.md) and [commented .env example](.env.example). Merge updated published configuration before using environment settings. SA-32 adds optional application verification, disabled by default. Run the new verification migration before restarting workers. Enable only on an isolated disposable host with no live credentials or service access; SQLite environment overrides alone do not guarantee isolation.

```dotenv
# Optional features; disabled by default.
SECURITY_AUDITOR_WEB_ENABLED=false
SECURITY_AUDITOR_REMEDIATION_ENABLED=false
SECURITY_AUDITOR_ROLLBACK_ENABLED=false
# Conditional: dedicated asynchronous queue connection (database or Redis).
SECURITY_AUDITOR_QUEUE_CONNECTION=database

# Optional absolute executable paths; omit to discover from PATH.
# SECURITY_AUDITOR_COMPOSER=/usr/local/bin/composer
# SECURITY_AUDITOR_NODE=/usr/bin/node
# SECURITY_AUDITOR_NPM=/usr/bin/npm

# Optional absolute writable audit cache directories; omit for storage defaults.
# SECURITY_AUDITOR_COMPOSER_HOME=/absolute/private/composer
# SECURITY_AUDITOR_COMPOSER_CACHE_DIR=/absolute/private/composer-cache
# SECURITY_AUDITOR_NPM_CACHE=/absolute/private/npm-cache

# Experimental application tests; isolated disposable host only.
SECURITY_AUDITOR_TEST_ENABLED=false
# Required true when tests enabled: operator confirms external isolation.
SECURITY_AUDITOR_TEST_ISOLATED_HOST=false
# Optional seconds, 1–120 inclusive.
SECURITY_AUDITOR_TEST_TIMEOUT=120

# Host Laravel settings (conditional, not package-specific).
# APP_ENV=local
# QUEUE_CONNECTION=database
# DB_QUEUE_CONNECTION=mysql
# DB_QUEUE_TABLE=jobs
# DB_QUEUE=default
# DB_QUEUE_RETRY_AFTER=2100
# QUEUE_FAILED_DRIVER=database-uuids
# CACHE_STORE=database
```

## Commented PHP configuration reference

The package's [config/security-auditor.php](config/security-auditor.php) documents every configuration key, environment mapping, default, prerequisite and relevant safety restriction inline. Publish it for a new installation using `php artisan vendor:publish --tag=security-auditor-config`. For existing installations, compare and merge the updated file rather than overwriting local customizations. Environment values are read through the config file; literal overrides in an older published file take precedence. Clear configuration cache and restart workers after changes.

## SA-32B verification policy

SA-32B: when verification is enabled, background remediation requires a passing baseline before updating, then tests again after update. Manual rollback deliberately does not require a passing baseline, because it may repair a broken application. Each test uses a separate temporary SQLite file. The child process disables auditor features through environment overrides; published literal config and application code can override them. No new environment variables. Isolation remains an operator responsibility. Run php tests/application-verification-smoke.php; this checks policy and environment construction, not actual Laravel execution. Full integration and failure recovery tests remain outstanding. Composer remediation subprocess timeout is now 240 seconds to reserve time for baseline verification; the overall 1800-second worker timeout remains and hard interruption is not guaranteed recoverable.

### SA-44.1B queue diagnostics

The development-branch doctor separately checks the named remediation queue, driver, retry timeout, default queue name, database connection name, table name, database connectivity and schema inspection. Database-backed failed-job storage is also checked. Known alternative drivers (file and dynamodb) produce a warning and are not verified. Empty, disabled or unrecognized drivers fail when remediation is enabled and warn otherwise. A null database connection uses the host default; an explicit empty string is invalid. Fix invalid names before checking migrations. Queue failures are warnings when remediation is disabled. Connectivity and table existence do not establish write access or worker readiness. No new package settings or migrations are required. The number of diagnostic rows varies by configuration.

### SA-44.1C: Failed jobs storage warning or failure

An existing failed_jobs table does not guarantee Laravel uses it. In an observed installation, QUEUE_FAILED_DRIVER= was explicitly empty, overriding the host default. Inspect effective configuration:

```bash
php artisan tinker --execute="dump(config('queue.failed'));"
grep -nE '^QUEUE_FAILED_DRIVER=' .env
```

For standard database-backed failed-job storage with a compatible failed_jobs schema, set QUEUE_FAILED_DRIVER=database-uuids once in .env, verify config/queue.php maps it, then run php artisan config:clear and php artisan security:doctor. Do not generate another migration if the correct table already exists. Restart idle workers after configuration changes. Empty, disabled (null driver), or unrecognized driver settings fail when remediation is enabled and warn otherwise. Known alternative file and dynamodb drivers warn because their persistence is not verified; custom drivers require separate review. A passing database check does not prove that failed jobs can actually be written. The observed corrected installation returned 26 passes, one worker readiness warning and exit code 0.

### SA-44.2: Production authorization foundation

SECURITY_AUDITOR_ALLOW_PRODUCTION_REMEDIATION=false is a reserved opt-in (default false). Keep it false. Even setting it true cannot enable production execution in this development milestone. Production remediation will require the existing run-security-audit and run-security-remediation gates plus an explicitly defined run-production-security-remediation gate. The host must define the latter using its own administrator authorization policy. Web submission and the queued Composer remediation worker independently use the centralized policy; the worker reloads the initiating user. Read-only audits and previews remain available under existing permissions. Production rollback remains prohibited by its existing checks. Review published configuration and merge the new remediation.allow_production key without overwriting local settings. No migration is needed. Production execution remains blocked pending implementation and testing of all critical safeguards.

### SA-44.3: Worker readiness probe

Start the dedicated worker in a separate terminal (replace database with the configured remediation connection):

```bash
php artisan queue:work database --queue=security-remediation --timeout=1800 --tries=1
```

In the application root, run:

```bash
php artisan security:worker-check
php artisan security:doctor
```

The probe dispatches a harmless job and waits up to 30 seconds for a nonce-matched cache acknowledgement. Use a shared persistent cache accessible to both accounts; file cache requires the same filesystem and permissions. A successful round trip is recorded for five minutes; after expiry the doctor warns again. This is on-demand evidence, not a continuous heartbeat or proof of exclusive worker ownership, permissions, web access or current availability. A busy worker may time out; a late probe expires after 120 seconds and never changes dependencies. Restart idle workers after package/configuration updates. No new environment settings or migrations. Production remediation remains blocked.

### SA-44.4: Worker filesystem permission evidence

Restart the idle worker after updating the package, then run security:worker-check and security:doctor. The probe checks the effective POSIX UID (non-root), resolved Composer executable, application directory, composer.json, composer.lock, vendor directory, and private backup/Composer home/cache directories. Private directories must exist, be owned by the worker, and have no group/other permission bits. For a disposable local installation, create missing directories as the worker account using install -d -m 0700 storage/app/security-auditor/backups (review existing permissions first). Do not run recursive chmod or chown on a production application. Symlinked application paths are conservatively rejected; the Composer executable target is resolved separately. The probe only inspects metadata and access checks; it does not write test files, inspect the entire vendor tree, prove ACL isolation, validate executable provenance, or verify web account denial. Existing shared web/worker directory settings may need redesign before production; these checks do not change the actual Composer subprocess environment. No new settings or migrations. Production remains blocked.

### SA-44.5: Shared deployment lock

Background Composer remediation and rollback now require an existing regular lock file at storage/app/security-auditor/deployment.lock. Provision once while all deployment and remediation processes are stopped. For local single-user development: `(umask 077; set -C; : > storage/app/security-auditor/deployment.lock)` (skip if already present). For production, provision a stable file and protected parent directory with access for both deployment and worker accounts, outside any replaced release tree; the current fixed storage path must resolve to that same inode without symlinks. Never delete, rename, replace or truncate the lock file during operations. Do not use a world-writable lock or directory.

Run `php artisan security:deployment-lock` (0 available, 1 busy, 2 unavailable). The doctor also reports lock status. The status check is not a reservation.

For external scripts, wrap the entire operation, including verification and recovery, using Linux util-linux flock, for example from the application root:

```bash
flock -n -E 75 storage/app/security-auditor/deployment.lock bash ./update.sh
```

Only use this example if update.sh exists and does not replace the lock inode or recursively acquire the same lock. Apply the same wrapper to deployment and restore scripts; never bypass it on contention. All processes must use the same local filesystem inode. Do not run deployment against a live remediation job. CLI security:fix --apply and manual Composer commands are not automatically coordinated; wrap them externally. Existing host scripts are not modified by this package. Kernel locks release on descriptor close, but interruption can leave partial changes or surviving subprocesses; inspect and recover before further operations. This is advisory single-host coordination, not distributed locking or crash recovery. Production remains blocked.

### SA-44.6: Verified dependency snapshots

Background remediation and rollback now require a verified copy of the default vendor directory in addition to Composer manifest backups. The worker holds the deployment lock during creation and verification. The snapshot records relative paths, file sizes, SHA-256 hashes and original permission bits; backup files are private. It requires estimated free space of 120% of logical vendor bytes plus 64 MiB. Symlinks and special files are rejected, including Composer path-repository symlinks. Use a disposable mirrored installation for testing rather than changing live package links. Custom vendor directories are not supported by this implementation. Partial backups may remain after failure; do not treat them as complete.

Run `php artisan security:backup-verify <backup-id>` as the authorized filesystem owner to verify both manifests and vendor contents under the deployment lock. Exit 0 means integrity checks passed, not that recovery has been tested. Legacy manifest-only backups cannot pass this command; the existing web inventory still reports manifest integrity only. Recovery still uses Composer install; offline restoration is not implemented. Checksums are not authenticated, and ownership, ACLs, extended attributes and special permission bits are not preserved. No new environment variables or migrations. Production remains restricted.


### SA-44.6A: Standalone dependency backups (development branch)

Run as the non-root owner of the private backup directory, with deployments and local package edits stopped:

```bash
php artisan security:backup-create
php artisan security:backup-verify <backup-id>
```

The existing deployment lock must be provisioned. No new environment settings or migrations are required. The command does not run Composer or modify dependencies. Failed attempts may leave private .partial-* directories; inspect them only after the lock is released. Successful backups use manual-* IDs. The web inventory still reports manifest verification only.

Version 2 snapshots support relative vendor package links to canonical directories under packages/ when the exact path is declared in composer.json with options.symlink=true, matches a locked path distribution and the target package name. This supersedes the blanket link rejection for those approved links only. Linked contents are stored separately under linked-packages using a hash of the target path, not as live links. Other links, nested links, wildcard declarations and external targets are unsupported. Linked directories may contain sensitive local files; restrict access and review contents before copying. Stop concurrent edits and use the same deployment lock for external updates. Checksums are not authenticated. Offline restoration is not implemented; do not overwrite local source from a backup. Production remediation remains blocked pending recovery and regression testing.


### Delete a dependency backup

```bash
php artisan security:backup-delete <backup-id>
```

Run as the non-root owner of private backup storage. Interactive confirmation is mandatory. The command deletes one entire backup set, not individual files, under the deployment lock. It refuses deletion when remediation history contains queued, running, interrupted or recovery_failed jobs, or when backup entries are unsafe. History records remain intact. Keep a verified recovery copy before deleting any backup; there is no automatic last-backup protection or retention policy. A filesystem failure can leave a partially deleted backup. Stop concurrent operations before deletion. Web deletion is not yet available. No new environment settings or migrations are required.


### Native application verification runners

When application verification is enabled, the auditor selects a readable, non-symlinked vendor/bin/pest or vendor/bin/phpunit runner (Pest first), executing it with PHP_BINARY and --stop-on-failure. Collision and the Artisan test command are not required. Rollback runs baseline tests before modifying manifests and post-rollback tests after installation. History records runner, status, duration and exit code when available; rollback failure messages identify the failed stage. Existing isolated-host, SQLite, uncached configuration and timeout requirements remain. These environment overrides are not a security sandbox: host test configuration can override them. No new environment settings are required. Development dependency preservation and recovery regression testing remain separate requirements.


### Guarded backup deletion (SA-44.6B.5–6)

The shared BackupDeletion service supersedes earlier deletion guidance. CLI security:backup-delete requires interactive confirmation. Web Delete is available for listed backups with audit, remediation and rollback gates, remediation enabled and non-production environment. Both require non-root ownership of private backup directories, deployment lock access, no queued/running/interrupted/recovery_failed remediation, and successful fresh verification of another full dependency backup before normal deletion. If no other verified full backup remains, an explicit second confirmation permits deletion, including the final backup. The web override requires the same audit, remediation and rollback gates and a locked pending backup ID; CLI requires a second interactive confirmation (default no). All other safety checks are repeated and cannot be overridden. The override is logged at warning level. No separate administrator role is assumed by this package; host applications must restrict these gates to trusted administrators. This also applies to legacy and failed backups. History is retained; start/completion events use the configured Laravel log. No new settings or migrations. Web deletion is synchronous and requires the web process to own the private backup directories; do not weaken permissions to enable it. Large snapshots may exceed request timeouts; partial deletion is possible. Queue submission is not serialized by the deletion lock, although mutation jobs acquire it and rollback rechecks source manifests. Offline restore is not yet implemented. Production web deletion remains disabled.

Background Composer mutation jobs preserve the current installed.json dev boolean using COMPOSER_NO_DEV and recheck it after installation. Unknown metadata stops mutation. This does not guarantee unchanged individual development packages or cover standalone CLI remediation.


### Backup deletion regression checks (SA-44.6B.7)

From the package root, run `php tests/backup-deletion-smoke.php` and `php tests/dependency-snapshot-smoke.php` as a non-root POSIX user. The deletion script runs standalone without Laravel bootstrap, uses a random private temporary storage root, real snapshots and filesystem locks, and substitutes remediation query and logging boundaries. It checks redundant deletion, corrupt/legacy alternatives, last-backup refusal and explicit override, active/recovery status blocking, lock contention, traversal, symlinks, audit event payloads and empty inventory. It does not exercise actual database persistence, Livewire authorization or confirmation, or CLI interaction; host integration tests remain necessary. Do not run destructive acceptance checks against real recovery backups.


### Retention policy foundation (SA-44.6B.8.1–2)

Run php artisan migrate after updating the package. The security_auditor_retention_settings table stores a singleton policy (ID 1); absent row defaults to disabled, 30 days, 10 backups, 2 GiB logical bytes and minimum 2 verified snapshots. No new environment variables. RetentionSettings::policy() reads the policy; store() is an internal persistence method, not an authorized web endpoint. RetentionPreview::run($policy) obtains the deployment lock, checks unresolved remediation statuses, verifies full snapshots and returns a read-only plan even when disabled. Age uses directory modification time, not immutable creation time. Unknown sizes or unsafe directory permissions abort preview. Hidden partial backups are excluded. The planner preserves the configured minimum and stops proposing deletions if fewer verified backups exist. Targets may remain unmet. No scheduler, deletion executor or web settings interface exists yet. Future execution must revalidate the policy and minimum under the deletion lock, never use manual override, and not trust a stale preview. Preview hashes snapshots synchronously; run from CLI for now. Production cleanup is not enabled.


### Retention CLI and scheduler (SA-44.6B.8.3)

Run php artisan security:backup-cleanup for a read-only preview; --apply executes only an enabled database policy, outside production. The package registers a daily 03:00 application-timezone task with withoutOverlapping(1440) and production skip. Host scheduler must already be running (schedule:run each minute or schedule:work locally); use the non-root backup owner account. No new environment variables or migrations beyond the retention settings migration. Every candidate is re-evaluated under the deployment lock against current settings and freshly verified recovery points; automatic cleanup never uses manual override. Stops on first refusal, earlier deletions are not undone. Disabled apply is a no-op. Frequency is fixed for now. Policy updates are not yet serialized with deletion; queue submission race and synchronous hashing remain limitations. Preview and apply can differ; storage targets are best effort. Earlier documentation stating no executor or scheduler exists is superseded by this section. Do not enable on real recovery inventory until isolated retention tests pass.


### Web retention settings (SA-44.6B.8.4)

Backup Management includes a retention form for authenticated users with all three gates (run-security-audit, run-security-remediation, run-security-rollback), web and remediation enabled, outside production. Run existing retention migration before opening the page. Save settings persists the policy under the deployment lock and logs actor and policy; preview uses unsaved form values and never deletes or saves. Storage input is whole MiB (1–1048576); age 1–36500 days; count 1–10000; minimum verified 1–count. Existing byte values not divisible by MiB are rounded down in the form. Schedule remains daily at 03:00. Web process needs existing private backup ownership and lock access for preview; do not relax permissions. No new environment variables or migrations. Keep automatic retention disabled until isolated execution tests pass. Web saves serialize with deletion; direct model writes do not. No immediate web bulk deletion. Preview may be stale and expensive; logging is not a transactional audit record.


### Retention regression checks (SA-44.6B.8.5)

From the package repository root run `php tests/retention-smoke.php` as a non-root POSIX user, followed by `php tests/backup-deletion-smoke.php` and `php tests/dependency-snapshot-smoke.php`. The new standalone script uses synthetic inventories and private temporary filesystem fixtures, actual snapshot verification and deletion locks, and substitutes settings, remediation query, application environment and logging boundaries. It covers age/count/size rules, minimum recovery protection, corrupted snapshots, disabled/changed policy, production refusal, override refusal, lock contention, unresolved recovery, actual eligible fixture deletion and logging. It does not bootstrap Laravel or execute the scheduler, command wrapper or Livewire interface. Keep retention disabled on real inventory until host acceptance and isolated tests pass.


### Persistent backup verification (SA-44.6B.10)

Run artisan migrate after updating. The security_auditor_backup_verifications table stores the latest recorded result, actor and checked_at per backup ID. Web and CLI explicit checks share the verification service; busy/missing attempts do not replace historical records. CLI full verification now requires persistence to return success. Historical records are informational, not recovery authorization; deleted backup records are retained.

### Offline staging (SA-44.6C.1–2)

Run `php artisan security:backup-restore BACKUP_ID --stage-only` as the non-root backup owner outside production. The command takes the existing deployment lock, verifies the full snapshot and manifests, reconstructs vendor and supported linked path packages in storage/app/security-auditor/restore-staging/restore-<random hex>, restores supported permission modes and verifies reconstructed contents. The staging root is created with mode 0700 and must remain private. No Composer execution, network downloads or live replacement. Missing stage-only flag and production are refused. Exit 0 means staging verified, exit 1 means refused or failed. Failed partial staging directories may remain; successful staging also consumes disk until manually removed. Do not execute staged code, expose it publicly or move it into live application paths. Ownership, ACLs and extended attributes are not restored. Artisan itself requires a bootable host application; this is not yet disaster recovery for a broken vendor tree. No new environment variables or migrations for staging.

### Experimental coordinated recovery

The fixture-only external recovery utility v4 supports inspection, explicit reversal and confirmed coordination of a single verified interrupted transaction, including matching linked Composer packages. See [external recovery procedures](docs/external-recovery.md). Existing transaction evidence blocks further fixture replacement. Production remediation remains disabled.

### Live recovery preparation (experimental)

Protected background dependency mutations require operator maintenance mode. The external v5 bundle can independently inspect and stage a verified pending backup without Laravel or Composer. Live replacement and marker clearance after interruption are not implemented. See [recovery procedures](docs/external-recovery.md). Direct CLI apply is disabled during integration.

Experimental v6 adds same-filesystem offline restoration for matching existing dependency topology and explicit verified finalization. Use only disposable non-production installations until end-to-end acceptance. See [external recovery procedures](docs/external-recovery.md).

## v0.3.0 development: worker execution prerequisites

Remediation and rollback now validate the actual worker account before dependency changes. Provision a private, worker-owned backup directory and private Composer home/cache directories before starting the dedicated worker. Use the same configured Composer environment for audit and mutation; the web account may use separate directories. Do not grant the web account write access to application dependencies merely to satisfy worker checks.

For a dedicated deployment account, override SECURITY_AUDITOR_COMPOSER_HOME and SECURITY_AUDITOR_COMPOSER_CACHE_DIR in the worker service environment to point to its own private directories. Clear cached configuration before starting a worker with account-specific environment overrides. Restart workers after configuration changes. Run security:worker-check and security:doctor as documented below; a readiness acknowledgement is not a substitute for the job's runtime checks.

These changes are under development and have not yet passed consolidated acceptance testing. Do not enable production remediation on the basis of this section.

### Production bootstrap verification (v0.3.0 development)

Production jobs use a fresh PHP subprocess running `php artisan list --raw --no-interaction` before and after dependency changes, with a 60-second timeout. Keep APP_DEBUG=false, SECURITY_AUDITOR_TEST_ENABLED=false and SECURITY_AUDITOR_TEST_ISOLATED_HOST=false. Production bootstrap verification does not require PHPUnit or SQLite and does not intentionally run migrations or tests. Host service providers and command registration must themselves be safe to bootstrap. This check is not an HTTP, database or business-function health test. Verify those separately before returning the application to service. Production execution remains restricted pending completion and acceptance testing.

### Automatic snapshot recovery (v0.3.0 development)

Failed dependency mutations now attempt restoration of the verified pre-operation filesystem snapshot under the deployment lock, rather than downloading dependencies again. Recovery validates the pending marker, restores the snapshot, checks installation mode and platform requirements, runs application verification and rechecks restored identities. The application must remain in file-based maintenance mode with competing processes quiesced. Recovery retains the marker for independent operator review and finalization; do not run artisan up until recovery has been reviewed and finalized. Missing components, changed link topology, unsafe ownership or ambiguous filesystem state can cause restoration to refuse execution. Preserve the backup and transaction evidence and use the external recovery utility or manual recovery procedure as appropriate. This integration is not yet acceptance-tested and does not lift the production restriction.

### Maintenance workflow (v0.3.0 development)

The mutation worker now requires file-based Laravel maintenance mode both before preparation and immediately before dependency mutation. Cache-based maintenance mode is not supported by this recovery workflow. Stop the dedicated worker before submitting a job through the dashboard, then block new traffic, drain in-flight requests and stop competing workers, schedulers and deployments. Run `php artisan down` and start the dedicated worker with `php artisan queue:work database --queue=security-remediation --timeout=1800 --tries=1 --once --force` (adjust connection to match configuration). Maintenance mode alone does not prove that other processes are quiescent. Review job history, recovery markers and independent application health before `php artisan up`. Never bring the application online with unresolved recovery evidence. These steps are for isolated acceptance testing until production authorization is implemented and validated.

### Interrupted operation review (v0.3.0 development)

A pending live-recovery marker takes precedence over a successful or stopped history entry. Completion recording or marker removal can fail after dependencies have changed. Keep the application offline, stop competing processes, preserve the backup and transaction evidence, and use the independently installed recovery utility to inspect the state before retrying or finalizing. A hard-killed worker cannot execute its exception handler; the durable marker is the independent recovery evidence. Database history may require reconciliation after external recovery. Do not delete the marker manually. This behavior requires isolated interruption testing before production use.

### v0.3 development: rollback authorization

Rollback preview, submission and worker execution require the shared rollback authorization service: audit, remediation and rollback gates, with remediation and rollback enabled. Production additionally requires explicit production opt-in and both `run-production-security-remediation` and `run-production-security-rollback` gates. These gates do not lift the current hard production restriction. Backup deletion and retention remain non-production only. Stop the dedicated worker before queue submission, quiesce all competing processes and enter file-based maintenance mode before executing the job. Do not reopen traffic while recovery evidence remains unresolved.

### Composer subprocess environment (v0.3 development)

Audit and mutation subprocesses remove inherited `COMPOSER` and `COMPOSER_*` behaviour overrides, except authentication and configured home/cache directories. Mutation explicitly preserves the installed dev mode. Use the normal application manifests and vendor directory. Authentication, network settings and trusted Composer configuration remain operator responsibilities; this is not a subprocess sandbox. Full recovery snapshots are reverified before mutation. Production execution remains locked pending integration acceptance.


### Verification while offline (v0.3.0)

On an explicitly isolated local/testing host, the PHPUnit/Pest subprocess uses `APP_MAINTENANCE_DRIVER=cache` and `APP_MAINTENANCE_STORE=array` to isolate its maintenance state. The live file-based maintenance marker is not removed. The host must support Laravel's standard maintenance configuration and array cache store; forced test configuration overrides or custom maintenance implementations may prevent isolation. A failed baseline stops remediation. Never run these application tests on production or bring the live application up to bypass verification. Production uses the separate bootstrap check.


### Non-interactive Composer authentication (v0.3.0)

Composer subprocesses using the shared environment policy disable Git terminal prompts and use OpenSSH BatchMode with askpass disabled. Configure credentials for the actual web or worker account before running a preview or remediation. An SSH agent must be accessible to that process; HTTPS credentials may be configured through Composer authentication. Custom GIT_SSH_COMMAND overrides are replaced by the package policy. Do not remove key passphrases or store them in Laravel environment files. Authentication failure must be resolved before retrying; the policy does not supply credentials or guarantee that external credential helpers cannot prompt.


### Interrupted worker recovery: integration evidence and current limitations

A disposable Laravel integration application was tested on 2026-12-04 by terminating an isolated rollback worker and its PHPUnit child after dependency mutation. The independent recovery bundle verified the safety backup, restored the dependency snapshot, and finalized recovery after exact manifest checksum checks, a clean Composer audit, platform checks and successful application verification. File maintenance mode remained enabled throughout recovery. This demonstrates process interruption recovery, not power-loss durability or production acceptance.

**Important:** Independent filesystem finalization does not currently reconcile the database operation history, reserved queue jobs or cache locks. Keep the application offline and dedicated workers stopped until these have been reviewed. Do not retry an abandoned job, flush the cache, delete the deployment lock file, or manually remove the recovery marker. Preserve the recovery transaction and safety backup. A reserved job may become eligible for retry after its configured retry interval. Production remediation remains disabled pending acceptance.

The `live_changed` result describes dependency moves performed by the current recovery invocation, not historical changes or marker removal. Older recovery bundles may report true during verification-only finalization.


### Recovery reconciliation inspection (v0.3 development)

After independent filesystem finalization, while the application remains in file maintenance mode and all competing processes are stopped, run:

```bash
php artisan security:recovery-reconcile <operation-uuid> --confirm-quiesced
```

Run as the non-root recovery workspace owner. The command takes the deployment lock and checks the retained transaction journal, application identity, safety backup, restored component identities and matching operation history. It refuses unresolved markers or changed evidence. This is inspection only: it does not change history, remove reserved jobs, release cache locks or authorize returning to service. Journal evidence is local and not cryptographically authenticated. Preserve it and do not restart the worker. Updating dependencies before inspection may invalidate restored component identities; do not update a recovered application merely to install this command without preserving its evidence first.


The development reconciliation command also accepts `--record-recovery` in local/testing environments. It requires fresh successful application verification, a complete Composer audit and repeated snapshot evidence validation before recording `recovered` history, recovery advisory count and verification results. It does not remove queue jobs or release cache locks. Keep the application offline. New remediation and rollback submissions are serialized using a shared lock-capable cache and refused while queued, running, interrupted, recovery_failed or recovered history exists. This conservative restriction remains until operational cleanup is implemented; do not edit history to bypass it. Inspection and recording have not yet passed integration acceptance. Do not update the recovered vendor tree to install the command before preserving its evidence.


### Development reconciliation workflow (not yet acceptance-tested)

After independent finalization, with all competing processes stopped and file maintenance mode enabled, inspect `security:recovery-reconcile <uuid> --confirm-quiesced`. In local/testing only, add `--record-recovery` to record fresh verification. Inspect again and use `--remove-job=<database-job-id>` only for the unique matching reserved job. Cleanup requires the same database connection for history and queue, and exactly one job on the dedicated queue. The job deletion and history update are transactional. Redis, encrypted or unfamiliar job payloads, and ambiguous queue states are refused. Finally use `--finish-review` after the original audit lock expires; the command acquires and releases its own lock, never force-releases another owner's lock. A reconciled status is not authorization to bring the application online. Preserve evidence and review security findings, platform requirements and application health first. These development commands remain untested against the live interrupted integration fixture; do not install them by changing the restored vendor tree before evidence-preserving testing is arranged.


### Development preview and package protection

Composer remediation previews are bound to the authenticated user, a five-minute submission window, unchanged manifest fingerprints and the audited package-name scope. Workers reject missing or changed scope. This does not yet bind exact resolved transitive versions. The worker resolves with `--no-install`, verifies the complete Auditor lock entry, then installs; rollback rejects a different Auditor lock entry. This is not a full installed-file integrity guarantee. Update the Auditor through a separate deployment. Run `php tests/reconciliation-guards-smoke.php` in the package source checkout (not the recovered application vendor tree). The synthetic payload checks do not replace database queue integration tests. Production execution remains disabled.


### Consolidated development acceptance checks

The history page displays recovered/reconciled states, recovery audit counts, verification and queue reconciliation evidence. Unresolved recovery evidence is highlighted. Composer previews additionally require a recognized complete lock-operation summary; the worker compares version transitions before installation. Source references and distribution checksums for other packages are not bound by this comparison. Rollback previews expire after five minutes and are user-bound.

Run the following from a separate package source checkout:

```bash
php tests/reconciliation-guards-smoke.php
php tests/resolution-plan-smoke.php
```

The experimental `bin/reconcile-external.php` launcher is intended to use a trusted separate source checkout with an existing recovered Laravel application. Do not update the recovered application's vendor directory or run the launcher against retained evidence until bootstrap compatibility is tested on a disposable fixture. Transactional queue cleanup and actual Laravel payload compatibility remain acceptance requirements. Production execution remains disabled.


### Recovery acceptance evidence — 2026-12-04

Local disposable Legal Desk Assistance application, PHP 8.4.28. INT-12 demonstrated abrupt rollback worker termination and independent restoration of Twig v3.31.1. INT-13A–D demonstrated external inspection, recovery history recording, exact abandoned database job removal and final reconciliation. The original manifest hashes remained unchanged; baseline and recovery PHPUnit verification passed (6924 and 6610 ms), Composer audit reported zero advisories, platform requirements passed, and the dedicated queue was empty. Incorrect job ID was refused. The application remained in maintenance mode. Host Composer validation retained its existing @dev warning.

These results apply to the tested revision, not subsequent changes. Production mutation remains disabled. Forced history persistence failure, occupied cache lock refusal and repeated requests still require isolated acceptance tests. Never recreate the abandoned job in the retained application to test these cases.

Use one mutation option per invocation. The report's temporary_audit_lock_acquired field distinguishes acquisition of the review lock from persistent cache data changes. Errors identify the failed stage and exception class without printing raw database bindings. A reconciled status is not authorization to bring the application online.


### Stage A isolated recovery regression acceptance

At revision 2258647, operator testing reported 91 PHP syntax checks, 22 smoke tests and both integration suites passing, with zero failures and valid Composer configuration. The transaction suite exercises the actual queue cleanup component with an injected SQLite update failure, Eloquent save refusal, competing job, successful cleanup and repeated cleanup refusal. The final review suite exercises the actual review component with an occupied array-cache lock, ownership preservation, verification callback failure, nonempty queue, successful review, repeated review and all mutation option combinations.

Run from the standalone Auditor checkout, supplying a trusted Laravel installation's vendor/autoload.php as the sole argument to each of tests/recovery-transaction-integration.php and tests/recovery-final-review-integration.php. Neither fixture boots the host application or uses its configured database. The final review fixture substitutes a verification callback for filesystem verification. These results do not establish MySQL transaction semantics, cross-process cache locking or end-to-end compatibility of the revised external launcher. Preserve the reconciled host and its evidence. Production mutation remains disabled.


### Stage B2 preview acceptance

Operator testing at a54703a reported 94 PHP syntax checks, 22 smoke tests and four integration suites passing with zero failures and valid Composer configuration. The preview approval fixture covers ten approval, binding, replay, expiry, lock and persistence scenarios. The offline Composer fixture covers actual dry-run parsing, changed solver plan detection without lock mutation and matching the resulting lock against the approved plan. Run each tests/*-integration.php with a trusted Laravel vendor/autoload.php argument from the standalone checkout.

These are isolated component and solver results, not full worker or Livewire acceptance. Shared-cache concurrency, full failed-remediation restoration, dashboard integration and production readiness remain outstanding. Preserve the reconciled application and use a separate disposable application for INT-14. Production mutation remains disabled.


### INT-14D/E — Failed remediation automatic restoration acceptance

Operator integration testing on 2026-12-04 used a separate disposable Laravel 13.45.0 application, PHP 8.4.28, SQLite database queue/cache and Auditor revision 69361b6. Operation 15d7d6a3-2d2d-48f5-a70f-433599a2dbd7 completed naturally in 27.886 seconds. Twig v3.31.0 was upgraded to v3.31.1; advisory counts were 7 before, 0 after and 7 after restoration. PHPUnit baseline passed (459 ms), post-update verification deliberately failed (215 ms, exit 1), and recovery passed (232 ms). Both original manifest checksums matched, all 18 platform requirements passed, independent application verification passed, queue and failed-job counts were zero, and history status was rolled_back. Maintenance mode and the pending recovery marker were retained.

INT-14D/E passed. Independent recovery finalization and clean-state follow-up remain pending. The restored vulnerable fixture must stay offline. This test used CLI submission, not the Livewire dashboard, and does not establish production or MySQL acceptance.


### INT-14G — Successful remediation after automatic restoration

Operator output on 2026-12-04 confirms operation 605cefed-4b75-4603-b6f5-f187c1179399 completed in 14.661 seconds (worker reported 60 MB). Twig v3.31.0 upgraded to v3.31.1, advisory count 7 to 0, baseline PHPUnit passed (227 ms), post-update PHPUnit passed (238 ms), and independent verification passed (525 ms). Composer validation and all 18 platform requirements passed. Both history records (rolled_back and completed) and both private backup directories remain present. Queue and failed-job counts are zero, pending recovery marker is absent, and maintenance mode remains active.

INT-14G passed. The second successful operation establishes that the earlier pending marker no longer blocks remediation; the independent INT-14F inspection/finalization JSON has not yet been supplied for direct review. Preserve that evidence before declaring all INT-14 stages fully documented. CLI submission on SQLite does not establish Livewire, MySQL or production acceptance.


### INT-14F — Independent finalization and full INT-14 acceptance

Operator-supplied saved evidence confirms operation 15d7d6a3-2d2d-48f5-a70f-433599a2dbd7: independent inspection returned verified_backup; finalization returned restored_marker_cleared with live_changed=false and preserved transaction/original evidence; subsequent external reconciliation inspection returned verified_restored_snapshot, no_unique_match with an empty matches array, history rolled_back, inspection_only, queue_changed=false, history_changed=false, cache_changed=false and temporary_audit_lock_acquired=false.

This closes the previously outstanding INT-14F evidence. INT-14A–G passed on the disposable SQLite application. The subsequent successful remediation is documented above. Preserve both operation histories, backups and saved evidence. This acceptance does not establish Livewire, MySQL or production readiness; production mutation remains disabled.


### INT15 — Dashboard security acceptance

Operator evidence dated 2026-12-04 records 15 tests and 291 assertions passing on the disposable SQLite integration host. Both Composer manifests remained unchanged, Twig v3.31.0 remained installed, maintenance mode remained active, and jobs, failed jobs and remediation records were empty. The isolated Composer dry-run succeeded after dedicated GitHub authentication was provisioned. These results predate INT16 changes; rerun the integration suite before release. Production mutation remains disabled.

### Dedicated Composer authentication (INT16 development)

The auditor removes inherited COMPOSER_AUTH from Composer subprocesses. Use a dedicated auth.json in the configured COMPOSER_HOME (default storage/app/security-auditor/composer), not a copy of a personal authentication file. Public repositories may work without credentials. If authentication is necessary, provision a dedicated minimally privileged token with repository read access only as needed. Use a private directory (0700) and a regular auth.json (0600), owned by the account executing Composer. Do not put credentials in the public directory, source control, Composer manifests, vendor or linked package trees. Configure web and worker identities deliberately; do not broaden file permissions to solve account access failures.

Enter credentials using a trusted local editor or secure provisioning mechanism, never as command-line arguments or in shared logs. The JSON structure for GitHub OAuth is:

```json
{"github-oauth":{"github.com":"REPLACE_WITH_DEDICATED_TOKEN"}}
```

The installation doctor checks file safety and JSON structure, not token validity. Run the existing read-only audit and an authorized dry-run under the actual execution account to verify repository access. Do not disable TLS, security blocking or process isolation to resolve authentication failures.

For rotation, stop competing audit and worker processes, provision the replacement token in a private temporary file in the same directory, validate JSON and permissions, atomically rename it to auth.json, and verify read-only repository access. Revoke the old token after successful verification; revoke immediately if compromise is suspected. Restart services if required by the deployment. Never archive or share the old credential.

Dependency snapshots reject recognized credential filenames (auth.json, .env, .npmrc, .netrc, .git-credentials). This is a conservative filename check, not a comprehensive secret scanner. Review linked packages and manifests for embedded secrets. Legitimate files with these names can block remediation; do not bypass the guard by deleting files required for recovery. The filename guard applies to new snapshot creation, not verification or restoration of existing backups. Review older backups privately for potential secrets.

Run from the standalone package checkout:

```bash
php tests/composer-failure-regression.php
php tests/composer-authentication-regression.php
```

These development checks are not yet acceptance-tested. System Composer executable security is a separate operator responsibility; use a trusted installation method and verify its own security diagnostics before deployment.


Run `php artisan security:composer-doctor` explicitly as the intended Composer account with private runtime directories provisioned. The command can access the network and update caches but does not request installation or self-update. A reported_clean result is limited to Composer's own diagnostic; an inconclusive result is not a pass. Run `php tests/composer-environment-regression.php` from the package checkout to check inherited credential overrides. Worker pre-mutation dry-run failures now use fixed diagnostic categories. The authorized package-specific dry-run remains the repository access check; a successful advisory audit alone does not establish private repository access.


### INT16-A standalone regression acceptance — 2026-12-05

Operator output confirms valid Composer configuration, seven failure classification checks, seven authentication file checks, environment sanitization, actual Symfony subprocess credential isolation, snapshot credential rejection and legacy verification, and five synthetic runtime diagnostic cases passed. Tests used the standalone INT16 source checkout's own Composer dependencies after the INT15 application was deleted. The supplied output does not include the exact tested Git revision or full syntax log. Actual Composer diagnostics, linked-package snapshot coverage, complete restoration, dashboard and worker integration remain outstanding. Production mutation remains disabled.


### INT16-B/C actual runtime detection acceptance — 2026-12-05

Operator testing with /usr/local/bin/composer 2.11.1 and PHP 8.4.28 reported a bundled symfony/filesystem advisory PKSA-455j-x2ky-s2n8 (CVE-2026-135803). Composer diagnose emitted WARNING for its own dependency vulnerability check but exited 0. ComposerRuntime::version returned 2.11.1 and ComposerRuntime::diagnose returned security_review_required, correctly distinguishing command success from security status. Composer reported 2.11.3 available; its security status has not yet been verified. This accepts the observed warning detection path, not the registered Artisan command, isolated authentication integration or production execution. Production mutation remains disabled.


### INT16-C clean runtime acceptance — 2026-12-05

Operator upgraded the standalone root-owned Composer executable from 2.11.1 to 2.11.3 using Composer self-update. The subsequent diagnose reported OK for Composer and its dependencies, and ComposerRuntime returned version 2.11.3 and reported_clean. Both real warning and clean diagnostic paths are now demonstrated. This does not establish dedicated service-account authentication or Artisan command acceptance. Production mutation remains disabled.


### Isolated Composer diagnostic readiness

Provision trusted `keys.tags.pub` and `keys.dev.pub` in the dedicated Composer home (copy only verified public keys from a trusted installation, not auth.json). The installation doctor checks file presence and readability, not cryptographic authenticity. `security:composer-doctor` distinguishes `reported_clean_with_warnings` (runtime check OK, overall diagnostic nonzero) from `reported_clean` (runtime check OK and overall exit zero). Mixed results still return exit 1 and do not establish remediation readiness. Review raw diagnose output privately. INT16 integration observed an unrelated unbound @dev dependency warning with runtime OK and exit 1. No host dependency constraint was changed.


### INT16 integration evidence — 2026-12-05

Operator-reported extended regression suite passed (seven runtime cases, seven authentication checks, seven failure classification checks, environment/subprocess isolation and snapshot credential regression). Composer 2.11.3 returned `reported_clean_with_warnings` with exit 1 due to an unrelated host @dev constraint. Public key files were present. Worker probe returned zero and all nine permission checks and deployment lock passed; jobs, failed jobs and remediation records were zero. External Auditor path symlink was rejected as unsafe while the declared internal law-resources link passed. After installing a mirrored clean package export, manual backup `manual-20261205-153637-e03e39d7e4105fb5` was created and verified, offline staging `restore-20965ff7c04c856b5ce9545c7569d359` verified, and live Composer manifest checksums remained unchanged. This is offline staging evidence, not live restoration acceptance. Dashboard authorization, repository-specific access, final credential inspection and full regression acceptance remain outstanding. Production remediation remains unsupported.


Final offline recovery evidence: backup and staging directories both mode 0700, owned by the local operator; no recognized credential filenames found in either tree; backup integrity re-verification passed; staged Composer manifests matched live manifests byte-for-byte. Reported sizes 103M backup and 100M staging. Filename inspection is not a comprehensive secret scan. Offline recovery checkpoint accepted; live restoration and remaining INT16 checks are not accepted by this evidence.


### Backup compatibility preflight (INT16-H)

Run `php artisan security:backup-check` as the non-root operator with private backup storage and the stable deployment lock provisioned. It checks manifests, inventories vendor and supported linked packages, rejects recognized credential filenames and checks free space without creating a snapshot. It temporarily acquires the deployment lock. A pass is point-in-time evidence, not authorization or a guarantee of later backup success. Backup creation repeats the inventory checks. External package symlinks are unsupported; use a clean committed source export and a Composer path repository with `"options": {"symlink": false}` (set the package version explicitly for an export without Git metadata), or an explicitly declared and locked internal packages/ link. Preview any manual Composer update before applying it in a disposable host. Refresh mirrored installations after source changes. Do not copy development vendor trees or personal credentials. Failed creation can retain a private .partial-* directory; it is not a verified backup. Diagnostics use fixed messages, not raw exception output. Run `php tests/backup-compatibility-regression.php` after installing package dependencies. Filename checks are not a comprehensive secret scan.


### INT16-H integration evidence — 2026-12-05

Operator-reported tests against source commit 70f2b5c passed all seven standalone regression scripts, including seven failure classification checks, seven authentication checks, seven runtime cases, environment and subprocess isolation, snapshot credential rejection and legacy verification, and external link rejection with safe diagnostics. Mirrored installation file comparisons and registration of all thirteen security commands passed. Backup preflight returned zero, created no backup directory entry and preserved Composer manifest hashes. New backup manual-20261205-164042-d9e9408db34d78eb and offline staging restore-86ad76d923da246e1be671d8aba00e3d verified successfully. Earlier backup manual-20261205-153637-e03e39d7e4105fb5 remained verifiable. Live manifest hashes were unchanged. Positive integration and standalone regression checkpoints passed; command-level negative paths and partial-backup reporting still require targeted verification. No live restoration or production remediation acceptance is implied.


### INT16-I synthetic host evidence — 2026-12-05

Operator reported all fourteen assertions in tests/int16-host-security.php passed: absent and private synthetic authentication, inherited credential removal in subprocess, scanner and worker environment rejection of insecure permissions, malformed JSON and symbolic authentication links, guest and unauthorized dashboard denial, sanitized simulated Composer failure without approval, disabled remediation and missing approval denial, and production prohibition with all opt-ins. Live Composer manifest hashes unchanged. Host remained local, in maintenance mode, remediation and production opt-in false, with zero jobs, failed jobs and remediation records. These are component-level synthetic integration results, not full Livewire HTTP, actual repository access or worker mutation acceptance. Repository-specific dry-run and remaining negative-path checks are outstanding.


### INT16-I.4 repository resolution evidence — 2026-12-05

Unauthenticated GitHub API allowance was nearly exhausted (4 of 60 remaining); four successful metadata requests were followed by HTTP 403 and Composer authentication failure (exit 100). Direct Git HTTPS access with credential helpers disabled succeeded. Operator initialized an isolated minimal composer.json and provisioned dedicated GitHub authentication with mode 0600. Installation doctor recognized the file. Actual package-specific Composer dry-run using ComposerInstallMode::environment completed in 6.39 seconds, exit 0, inherited COMPOSER_AUTH removed, live composer.json and composer.lock hashes unchanged. This establishes successful resolution in the configured environment, not independent proof of token use for every request or live remediation readiness. Production prohibition remains in force.


### INT16-K: Composer repository readiness

Run `php artisan security:composer-repository --initialize` as the intended non-root execution account after provisioning private Composer home/cache directories. It exclusively creates a missing minimal composer.json; existing configuration is preserved. It never creates credentials. Run `php artisan security:composer-repository vendor/package` with a locked package to explicitly test dependency resolution. This uses a 180-second outer timeout, 60-second Composer subprocess timeout and SSH connection/keepalive limits. These are distinct limits, not a guarantee of a 60-second total operation. The dry-run can access networks and populate caches but does not authorize or apply remediation. Cached metadata may be used. Audit success does not establish repository resolution readiness.

GitHub public Git access may succeed while Composer's API allowance is exhausted. Explicit rate-limit messages and HTTP 429 are classified separately; HTTP 403 alone is ambiguous. Use a dedicated least-privilege read-only token when required, stored only in private auth.json, never in command arguments, reports or source control. Revoke and rotate it independently. Do not copy personal credentials. Review verbose Composer diagnostics privately. No proactive API quota probe is performed; the command reports observed resolution failures, not a measured remaining quota. Production remediation remains prohibited.


### INT16-K positive integration checkpoint — 2026-12-05

Operator verified source, locked and installed references at 5a8be900be8e4a9274cf9c608c9c70d71c921619. Configuration-based path references previously retained stale installed metadata even after reinstall; a clean Git-backed mirror with reference auto and symlink false resolved the discrepancy. Four modified PHP files matched byte-for-byte and all 14 commands were registered. Use a clean local clone checked out at the exact source commit for subsequent disposable integration mirrors; verify locked and installed references and file contents before testing.

Existing isolated configuration hash preserved; actual locked-package repository dry-run passed in 6.727 seconds wall time; all 14 synthetic host security assertions passed; backup compatibility preflight passed without creating a backup; installation doctor reported no failures and two stale worker evidence warnings; live manifest hashes unchanged. All seven standalone regression suites passed (12 failure classification checks, 7 authentication checks, environment, subprocess isolation, snapshot credential protection, 7 runtime cases, backup compatibility). Composer validation passed. Positive checkpoint only: explicit quota diagnostics, repository command negative paths, fresh worker evidence and final consolidated acceptance remain outstanding. No live remediation or production authorization established.


### INT16-J consolidated regression checkpoint — 2026-12-05

Operator reported PHP and shell syntax validation and successful execution of tests/run-int16-final.sh (test runner introduced at 92483533e6a6d0cc7b70fad6dac4b65e7c12aa74). All seven standalone suites, 14 synthetic host assertions and 17 final negative/integrity assertions passed. Private configuration creation and preservation, symlink rejection, invalid/unlocked package rejection, sanitized network/timeout/rate-limit/access-denied classification, five approval binding tampering cases, sequential replay and expired approval rejection passed. Backup compatibility preflight passed; installation doctor had no failures and two stale worker evidence warnings. Live manifest hashes unchanged. These tests use synthetic failures and an isolated array cache; actual timeout termination, concurrent replay, HTTP-level authorization, command-level negative backup/partial reporting, explicit API quota diagnostics and fresh worker verification remain outstanding. This is not formal release acceptance; production remediation remains prohibited.


### INT16-J operational checkpoint — 2026-12-05

Operator tested eaaca445e3aa0ed99666d9c642d567af090ffd97 using a Git-backed mirrored installation. PHP syntax checks and modified file comparisons passed; all 15 commands registered. Seven standalone suites and 36 host/negative/integrity assertions passed, including actual synthetic subprocess termination, negative backup preflight without backup creation, safe partial backup reporting and incomplete backup retention in a separate fixture. Live manifest hashes unchanged. Installation doctor had zero failures and two stale worker warnings. Explicit security:github-quota returned exit 0, unauthenticated limit 60, remaining 60, reset 2026-12-05 23:14:45 UTC. This command does not measure dedicated token quota. HTTP-level authorization, concurrent replay testing, fresh worker evidence and formal acceptance remain outstanding. Production remediation remains prohibited.


### INT16-J HTTP and concurrency checkpoint — 2026-12-06

Operator reported consolidated runner revision bf86a1d completed with exit 0: seven standalone suites and 46 integration assertions passed. Guest HTTP requests to dashboard, history and backups returned 401; unauthorized authenticated requests returned 403; no job or remediation count changes. Three independent-process shared database cache approval races passed. Backup compatibility passed and manifest hashes remained unchanged. Doctor reported zero failures and two stale worker warnings. Earlier HTTP 500 was caused by the synthetic GenericUser missing demo_expires_at; unsaved host Eloquent fixture resolved it. Earlier runner recursion was caused by incorrect argv semantics; corrected wrapper and per-test timeout completed successfully. Full Livewire update-request testing, fresh worker evidence and formal acceptance remain outstanding. No production remediation authorization.


### INT16 final integration acceptance — 2026-12-06

Operator supplied successful evidence collector transcript (collector correction 8a256c1): exit 0, seven standalone regression suites, 60 integration assertions, runner self-test, verified existing backup, fresh worker acknowledgement and nine worker permission checks, final doctor without warnings or failures, unchanged Composer manifests, empty jobs/failed_jobs/remediation tables and 11 evidence checksums OK. Evidence directory: INT16-Evidence-20261206-091141 (operator-local; not committed). J-01 through J-14 integration checklist completed. Livewire tests exercise component update lifecycle, not external browser penetration testing. Evidence transcript reviewed; individual evidence files and installed reference not independently inspected in this review. Acceptance is limited to disposable local maintenance-mode SQLite integration host with remediation disabled. Production remediation remains unsupported; no merge or release authorization implied.

## Automated remediation (v0.4.0 candidate)

Opt-in dashboard-driven remediation is available for dedicated nonproduction Linux systemd hosts after administrator provisioning and host validation. Routine approved requests are processed by the dedicated service timer rather than a manually started queue worker. Production mutation remains unsupported.

- [Installation and activation](docs/automated-remediation-installation.md)
- [Release candidate notes and validation limitations](docs/RELEASE-v0.4.0.md)

Keep orchestration disabled until the host configuration has been validated. Selected component regression tests passed; actual deployed-host remediation has not yet been verified.
