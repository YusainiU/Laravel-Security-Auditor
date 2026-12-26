# Command-line-only installation and operation

Use this guide if you prefer a terminal and do not want the Livewire security dashboard. It covers Laravel Security Auditor v1.0.3 on an existing Laravel application, including production servers.

**Choose the CLI-only workflow if you want to audit dependencies, preview available fixes and deploy reviewed updates through your normal application release process.** You do not need a dashboard, dashboard administrator ID, dedicated remediation queue, dedicated worker or Auditor database migrations for basic CLI audits. The package's Artisan fix commands are previews, not a way to approve and apply live updates.

If you already use the dashboard or have queued, running or unresolved remediation or recovery operations, do not simply disable those features. Follow the [production remediation](production-remediation.md) and [backup and recovery](backup-and-recovery.md) procedures to settle existing work and preserve its evidence first.

## Step 1 — Prepare the application

Open Bash in your Laravel application directory, using a normal non-root development or deployment account. Install and upgrade dependencies in a backed-up development or release-build checkout, not on a live application serving traffic.

```bash
cd ~/Projects/my-laravel-app
ls artisan composer.json composer.lock
php -v
composer --version
php artisan --version
```

Replace the example directory with your real application path; on a server it might be `/var/www/my-laravel-app`.

You need Laravel 12 or 13, a compatible PHP 8.3 or later within PHP 8.x, a maintained Composer version supporting locked audits, and access to the configured advisory services. If using npm, also check:

```bash
ls package.json package-lock.json
node --version
npm --version
```

Node/npm is optional for Composer-only projects. Livewire 4 is not required. See [compatibility](compatibility.md) for tested combinations. Back up the application and database through your normal release process before changing dependencies.

## Step 2 — Install the Auditor

If the package is not already available through a trusted configured repository, add its public GitHub repository using HTTPS and the explicit Git driver:

```bash
composer config repositories.security-auditor git https://github.com/YusainiU/Laravel-Security-Auditor.git
```

Do not add a duplicate entry. For existing public `vcs` entries or repository access issues, follow the [installation guide](installation-and-upgrade.md#step-2--tell-composer-where-to-find-the-auditor).

Before installing into an application intended for a separate web identity, review the [deployment umask and permissions](installation-and-upgrade.md#prevent-http-500-after-composer-installation-or-upgrade). Preview the exact stable version:

```bash
composer require 'simplydigital/laravel-security-auditor:1.0.3' --dry-run
```

If the proposed changes are acceptable, install it:

```bash
composer require 'simplydigital/laravel-security-auditor:1.0.3'
composer show --locked simplydigital/laravel-security-auditor
composer check-platform-reqs
php artisan list security
```

If the Auditor is already in `require-dev`, keep `--dev` on both require commands. If the application intentionally excludes development dependencies, preserve that installation mode (see the main upgrade guide). Install the Auditor as a runtime dependency if it must be available on a deployment that uses `composer install --no-dev`.

Review the manifest and lockfile changes. Stop on conflicts, unexpected updates or failed platform checks. Laravel discovers the package automatically; if commands are missing, see [troubleshooting](troubleshooting.md).

## Step 3 — Keep the installation audit-only

The dashboard and live remediation are off by default. On a fresh CLI-only installation you can use the package defaults, or explicitly set the following in the application's existing `.env` (edit existing keys instead of adding duplicates):

```dotenv
SECURITY_AUDITOR_WEB_ENABLED=false
SECURITY_AUDITOR_REMEDIATION_ENABLED=false
SECURITY_AUDITOR_ALLOW_PRODUCTION_REMEDIATION=false
SECURITY_AUDITOR_ORCHESTRATION_ENABLED=false
SECURITY_AUDITOR_ROLLBACK_ENABLED=false
SECURITY_AUDITOR_PRODUCTION_SCHEDULED=false
SECURITY_AUDITOR_TEST_ENABLED=false
SECURITY_AUDITOR_TEST_ISOLATED_HOST=false
```

Keep your application's normal environment and production security settings. Do not change `APP_ENV` or enable debugging to bypass a check.

Publishing the configuration file is optional. If you need to customize it and it has not already been published:

```bash
php artisan vendor:publish --tag=security-auditor-config
```

Review existing published configuration and literal overrides if the effective settings differ from your environment. Do not overwrite a customized configuration file blindly. No dashboard routes, PHP-FPM environment overrides, remediation authorization IDs or queue configuration are needed for this workflow. Existing application features may still require their own database migrations, cache or scheduler.

## Step 4 — Provide private runtime directories

Composer and npm may write local cache data even when only auditing or previewing. Each account that runs the Auditor needs its own private directories. Do not give a web identity access to the maintenance account's caches, authentication files or configuration.

### Local development

The default locations are under `storage/app/security-auditor`. For a fresh development installation with a trusted, private parent directory, create missing directories as your own account:

```bash
(
    set -e
    umask 077
    mkdir -p storage/app/security-auditor/composer
    mkdir -p storage/app/security-auditor/composer-cache
    mkdir -p storage/app/security-auditor/npm-cache
)
```

Omit the npm directory if npm is not used. Existing directories are not made private by this command; inspect their ownership, modes and parent directories before using them. The subshell keeps the private provisioning umask from affecting later Composer installs or Laravel package discovery.

### Production server

Use a dedicated non-root deployment/maintenance account and a private runtime location outside the public document root. The following is an example for a **new** state directory; replace the application name with yours and run from the intended maintenance account. If the directory already exists (including a symlink), stop and inspect it instead of changing its ownership or modes.

```bash
(
    set -eu
    state=/var/lib/my-laravel-app-auditor
    maint_user=$(id -un)
    maint_group=$(id -gn)
    test "$(id -u)" -ne 0
    test ! -e "$state"
    test ! -L "$state"
    sudo install -d -o root -g root -m 0755 "$state"
    sudo install -d -o "$maint_user" -g "$maint_group" -m 0700 \
        "$state/maintenance" \
        "$state/maintenance/composer" \
        "$state/maintenance/composer-cache" \
        "$state/maintenance/npm-cache"
)
```

The administrator must first verify that the parent is trusted and not replaceable by an untrusted user. Only directory provisioning uses sudo; do not run Composer, npm or Artisan as root. Use the same maintenance identity for any scheduled Auditor commands. The unused npm-cache directory is harmless in a Composer-only installation.

In your application's `.env`, enter the actual absolute paths, for example:

```dotenv
SECURITY_AUDITOR_COMPOSER_HOME=/var/lib/my-laravel-app-auditor/maintenance/composer
SECURITY_AUDITOR_COMPOSER_CACHE_DIR=/var/lib/my-laravel-app-auditor/maintenance/composer-cache
SECURITY_AUDITOR_NPM_CACHE=/var/lib/my-laravel-app-auditor/maintenance/npm-cache
```

Omit the npm override if unnecessary. For a different path, change every corresponding value. Verify the configured locations, for example:

```bash
state=/var/lib/my-laravel-app-auditor
namei -l "$state/maintenance/composer" "$state/maintenance/composer-cache"
stat -c '%U:%G %a %n' "$state/maintenance" "$state/maintenance/composer" "$state/maintenance/composer-cache"
```

Check that the maintenance account owns and can read, write and traverse its directories, that no symlink or untrusted writable ancestor can redirect them, and that the web account cannot enter the private maintenance directory. Check npm similarly if applicable. Do not use recursive permissions changes, `chmod 777`, or share personal Git/Composer credentials. If private repositories require credentials, provision dedicated least-privilege access in the appropriate private home and keep diagnostic logs private.

The [environment guide](environment.md) describes executable paths, authentication and runtime configuration. The [production installation guide](installation-and-upgrade.md#production-deployment-apache2-and-php-fpm) covers separate identities if you later add the dashboard.

## Step 5 — Refresh and verify configuration

After changing environment or Auditor configuration, rebuild the maintenance configuration cache if your application uses cached configuration. Run from the correct application and account with the intended `APP_CONFIG_CACHE` setting:

```bash
php artisan config:cache
php artisan security:doctor
php artisan security:composer-doctor
```

For installations intentionally using uncached configuration, follow your normal deployment procedure instead of introducing a cache unnecessarily. Do not clear another application's caches. If an existing web installation has separate caches, follow the main guide before modifying them.

The doctor can report warnings or failures for features outside an audit-only setup. Review their applicability; do not enable remediation merely to remove a warning. A Composer runtime security review warning requires investigation rather than assuming the runtime is safe. Use `composer diagnose` privately to distinguish vulnerabilities of Composer itself and its bundled dependencies from application advisories or manifest recommendations. If the executable is vulnerable, use the [trusted runtime upgrade procedure](installation-and-upgrade.md#troubleshoot-github-repository-access-or-authentication-failures) through the infrastructure administrator, then repeat the diagnostics and a fresh preview. `reported_clean_with_warnings` means the vulnerability check passed but other warnings remain. If the audit or preview fails, resolve that issue first.

## Step 6 — Run security audits

Choose the command that matches your application:

```bash
php artisan security:audit --composer
```

For JavaScript dependencies:

```bash
php artisan security:audit --npm
```

For both:

```bash
php artisan security:audit --composer --npm
```

In Bash, immediately after the audit run:

```bash
echo $?
```

| Exit code | Meaning | Next action |
| --- | --- | --- |
| 0 | No reported findings, or not applicable | Continue regular audits |
| 1 | Findings reported | Review affected packages and available fixes |
| 2 | Audit incomplete | Investigate and repeat; do not treat this as clean |

An incomplete check takes precedence in combined audits. Always pass dependency flags explicitly: an unqualified audit also inspects PHP, which cannot establish PHP CVE status. A clean result is not a complete application security assessment. npm sends dependency metadata to its registry; review disclosure policy before scanning private dependencies. Missing or invalid lockfiles can make the audit incomplete.

## Step 7 — Preview available security fixes

When an audit reports findings, preview for one package manager at a time:

```bash
php artisan security:fix --composer
```

Or:

```bash
php artisan security:fix --npm
```

These commands do **not** apply updates. They may contact repositories and write caches. The Composer command checks whether a supported plan can be resolved; it does not display the complete reviewable dashboard plan. The npm preview can exit nonzero for remaining findings or a resolution failure; review `fixAvailable` in its audit findings. Review abandoned Composer dependencies manually as well.

An unavailable or unsupported plan, authentication failure or incomplete audit is a stop condition, not permission to force an update. If a later preview succeeds, the original cause is still unknown unless captured evidence explains it; obtain a fresh complete plan and review it. Do not bypass the parser or change Git trust based on speculation. Do not use `security:fix --apply`.

## Step 8 — Remediate without a dashboard

There is no CLI-only approval command in v1.0.3 that queues production Composer remediation. `security:remediation-work --confirm-quiesced` consumes previously approved production work; it cannot create or approve a new operation. Do not dispatch jobs directly or enable a generic queue worker to bypass approval.

Instead, have your application maintainer prepare a reviewed update using the application's normal release workflow:

1. Work in a backed-up, trusted development or release-build checkout matching the deployed application. Review the advisory and the proposed fixed version. Preserve the intended development-dependency installation mode.
2. Preview a targeted update. For example, if the audit identifies `league/commonmark`, run the following in that checkout (replace the package with the actual affected package):

   ```bash
   composer --no-plugins --no-scripts update league/commonmark \
       --with-all-dependencies --minimal-changes --no-interaction --dry-run
   ```

3. Review every proposed change, including indirect dependencies. If acceptable, prepare the lockfile without installing dependencies:

   ```bash
   composer --no-plugins --no-scripts update league/commonmark \
       --with-all-dependencies --minimal-changes --no-interaction --no-install
   git diff -- composer.json composer.lock
   ```

   The actual lockfile can differ from the preview. Review the complete resulting manifest, package versions and source references before approving the release. Stop if changes are unexpected or a fix is unavailable. If the project requires trusted Composer plugins to resolve dependencies, use the application's separately reviewed build procedure. Do not disable security blocking or ignore platform requirements to force a fix.

4. For npm, use an equivalent lockfile-only workflow in the isolated release-build checkout:

   ```bash
   npm audit fix --ignore-scripts --package-lock-only --dry-run
   ```

   Only if the proposal is acceptable:

   ```bash
   npm audit fix --ignore-scripts --package-lock-only
   git diff -- package.json package-lock.json
   ```

   Review the actual dependency changes and remaining advisory findings even if npm returns a nonzero exit. Do not apply unreviewed changes or use `npm audit fix --force`. For a package-supported isolated CI alternative, see [update proposals](advanced/update-proposals.md).

5. Build the approved candidate using the application's reviewed install procedure. Verify its build umask first; in a deployment with the appropriate trusted group and directory inheritance, a scoped `umask 0027` is an example, not a universal setting. Keep the private Auditor provisioning umask separate. See [prevent HTTP 500 after Composer installation or upgrade](installation-and-upgrade.md#prevent-http-500-after-composer-installation-or-upgrade). For example, install from the approved lockfiles with `composer install` (add `--no-dev` when that is the intended deployment mode), and for npm projects use `npm ci` and the application's normal asset-build command. Review the project's plugins and lifecycle scripts under its build policy. Run platform checks, application tests using an isolated test database (never production data), and fresh applicable dependency audits on the candidate before deployment:

   ```bash
   composer check-platform-reqs
   php artisan security:audit --composer
   ```

   Run the npm audit too if applicable. Confirm the original findings are addressed, review any residual findings, and stop if checks are incomplete or tests fail. A successful dependency audit alone does not prove application compatibility.

6. Deploy only the reviewed release using your application's approved deployment procedure. Retain independent application, database, dependencies and frontend backups. Hold traffic and competing writers as required by that procedure; after Composer package discovery and cache generation, verify that the actual serving account can read and traverse required package code, generated autoload files and bootstrap/cache manifests without write or replacement access. A passing CLI test and zero advisories do not rule out an HTTP 500 from unreadable files. Follow the [permission and HTTP 500 checklist](installation-and-upgrade.md#prevent-http-500-after-composer-installation-or-upgrade) and perform independent served-application health/smoke checks before normal service resumes. If deployment fails, use the application's recovery procedure.

7. Run fresh applicable audits on the deployed release as the configured maintenance account. Record the result and retain the reviewed changes and release evidence.

External updates are not recorded as Auditor-approved remediation jobs and do not automatically receive its production snapshot or rollback guarantees. Do not expect entries in remediation history for this workflow.

## Step 9 — Optional: schedule daily audits

To run a Composer audit automatically, add this to the application's existing `routes/console.php` (inside PHP, not a separate PHP opening tag):

```php
\Illuminate\Support\Facades\Schedule::command('security:audit --composer')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/dependency-audit.log'));
```

If also using npm, change the command string to `security:audit --composer --npm`. Make sure the application scheduler's timezone, cache and log directory are configured and accessible to its intended account. This schedules audits, not updates.

Verify:

```bash
php artisan schedule:list
```

Use the existing Laravel scheduler if present. If there is no scheduler yet, an administrator can arrange for the non-root maintenance account to run it once per minute. Example crontab entry (replace the path and PHP executable with the real ones):

```cron
* * * * * cd /var/www/my-laravel-app && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Ensure the scheduler uses the correct maintenance configuration/cache and executable environment, and that scheduler failures are monitored (including failures before the audit log can be written). Protect and rotate the private dependency-audit log. Monitor findings as well as incomplete or missed checks; do not start a duplicate scheduler. See [Artisan reference](cli-reference.md#scheduled-audits).

## Step 10 — Upgrade or uninstall

Use the [upgrade guide](installation-and-upgrade.md#upgrade-an-existing-installation) before changing versions. Back up the application, preview the exact version change, review any pending migrations and install in a release-build checkout. Follow the approved deployment procedure for applicable migrations, and rebuild the maintenance cache after environment/configuration changes. Check build umask and repeat the [serving-account permission checks and smoke tests](installation-and-upgrade.md#prevent-http-500-after-composer-installation-or-upgrade) after installation and cache generation, even for CLI-only Auditor installations. Basic CLI auditing itself does not require Auditor history tables, but existing installations that use database-backed Auditor features must not skip their required migrations.

To remove the package, follow [uninstall safely](installation-and-upgrade.md#uninstall-safely). Remove Auditor schedule entries before removing its package, preserve any previous history and backup evidence, and resolve unfinished operations before uninstalling. Preview `composer remove simplydigital/laravel-security-auditor --dry-run` in a backed-up release-build checkout before the actual removal. Review and remove only Auditor-specific configuration you no longer use, then rebuild the applicable caches.

## Troubleshooting checklist

| Symptom | What to check |
| --- | --- |
| Artisan security commands are missing | Correct application directory, package version, Composer discovery and configuration cache |
| Audit incomplete or empty JSON | Trusted executable, locked dependency files, registry connectivity and the actual execution account's file access |
| COMPOSER_HOME or cache is not writable | Effective configured path, ownership, modes and traversal; use a private directory for the account running the command |
| Repository access/authentication failed | All relevant Composer repositories, explicit Git/HTTPS for verified public repositories, private dedicated credentials when needed, Git ownership and path-repository differences |
| Composer plan cannot be reviewed | Inspect the real solver output privately as the same account; stop on unsupported operations or references rather than bypass the parser |
| npm preview returns nonzero | Review remaining advisories and `fixAvailable`; determine whether dependency resolution failed |
| HTTP 500 after installation or remediation | Check the actual PHP-FPM identity's access to new vendor files, generated autoload files, bootstrap manifests and applicable web cache; inspect Apache/FPM logs. See the [permission checklist](installation-and-upgrade.md#prevent-http-500-after-composer-installation-or-upgrade) |
| Composer runtime review required | Run private Composer runtime diagnostics; update the trusted executable through its installation channel if vulnerable, not the application lockfile |
| Doctor warns about production worker or history | Basic CLI auditing needs no dedicated worker; investigate applicable checks and resolve any previous held operation |
| No remediation button or history entry | Expected in CLI-only mode; manual release updates are outside Auditor job history |

For safe diagnostic commands, see the [troubleshooting guide](troubleshooting.md), [installation guide](installation-and-upgrade.md) and [Artisan command reference](cli-reference.md). Never broaden Git trust globally with a wildcard, make application source web-writable, or post raw credential-bearing output.

### Daily use at a glance

- Audit locked dependencies with explicit package-manager flags.
- Review findings and preview when needed; no update is applied by the preview.
- Prepare a reviewed release outside the live application, test it and deploy via your normal process.
- Audit again after deployment and retain the results.
