# Installation, upgrade, and uninstall

This guide takes you through installing Laravel Security Auditor v1.0.3, running your first security check, and optionally enabling the dashboard and scheduled audits.

You install the Auditor **inside an existing Laravel application**. It is not a separate website or server application.

## Choose what you need

| I want to… | Where to start |
| --- | --- |
| Check my application for vulnerable dependencies | [Install v1.0.3](#install-v103) |
| Use only the terminal, without a dashboard | [Step-by-step CLI-only guide](cli-only-installation.md) |
| See the results in my web browser | [Optional: enable the web dashboard](#optional-enable-the-web-dashboard) |
| Deploy the dashboard on an Apache2/PHP-FPM production server | [Production deployment](#production-deployment-apache2-and-php-fpm) |
| Run security checks every day | [Optional: schedule daily audits](#optional-schedule-daily-audits) |
| Review or install security fixes | [Understand and remediate findings](#understand-and-remediate-findings) |
| Update or remove the Auditor | [Upgrade](#upgrade-an-existing-installation) or [Uninstall](#uninstall-safely) |

Start with auditing only. You do not need a dedicated queue worker, systemd service, database migration or web dashboard to run basic command-line audits.

## Install v1.0.3

### Step 1 — Prepare your application

Work in a backed-up development copy of your Laravel application, not directly on your live website. Make sure you can restore the application files and database if necessary. Use your normal non-root development account, not `sudo`.

Open a terminal (for example, the integrated terminal in VS Code). Change to your application folder:

```bash
cd ~/Projects/my-laravel-app
ls
```

Replace `~/Projects/my-laravel-app` with your actual application folder. You should see a file named `artisan` and a file named `composer.json`. If you do not, stop and find your Laravel application directory before continuing.

Run these commands one at a time:

```bash
php -v
composer --version
php artisan --version
```

Check these requirements:

| Requirement | What you need |
| --- | --- |
| Laravel | Version 12 or 13 |
| PHP | Compatible PHP 8.3 or later within PHP 8.x, subject to your Laravel version and dependencies |
| Composer | A maintained version with support for `composer audit --locked` |
| Node.js and npm | Only needed if your application uses npm dependencies |
| Livewire 4 | Only needed for the optional web dashboard |

For an npm project, check that `package.json` and `package-lock.json` exist in the application directory and run:

```bash
node --version
npm --version
```

If a required command is missing or a version is incompatible, ask your application maintainer to resolve it before installing. See the [compatibility guide](compatibility.md) for tested combinations.

Use trusted executables and keep audit home and cache directories private for each account that runs the Auditor. The defaults are under `storage/app/security-auditor`; see [environment configuration](environment.md) if the directories or executable paths need setting up.

### Step 2 — Tell Composer where to find the Auditor

Composer is the tool Laravel uses to install PHP packages.

If your application does not already resolve the Auditor through a trusted Composer repository, run:

```bash
composer config repositories.security-auditor git https://github.com/YusainiU/Laravel-Security-Auditor.git
```

This adds the public GitHub repository to your application's Composer configuration. You do not need to clone the Auditor separately.

Prefer the explicit `git` type for this public GitHub repository. If the Auditor is already listed in your application's root `composer.json` with type `vcs`, review and correct the existing entry rather than adding a duplicate.

#### Troubleshoot GitHub repository access or authentication failures

A successful audit does not prove Composer can resolve an update. If a preview reports `Repository access or authentication failed`, or a private diagnostic shows `git@github.com: Permission denied (publickey)`, inspect **all** relevant repositories in the application's root `composer.json`. Composer may query repositories for packages other than those being updated.

The automatic `vcs` driver can use the GitHub API even when the URL is HTTPS. Some Composer versions fall back to SSH if API discovery fails, including when rate limited. Test the known public repository as the affected maintenance account:

```bash
GIT_TERMINAL_PROMPT=0 git ls-remote \
    https://github.com/YusainiU/Laravel-Security-Auditor.git \
    refs/tags/v1.0.3
git ls-remote --get-url https://github.com/YusainiU/Laravel-Security-Auditor.git
```

A successful lookup and unchanged HTTPS URL establish basic Git access from that account, not from PHP-FPM. If the URL is rewritten to SSH, inspect `git config --show-origin --get-regexp '^url\..*\.insteadof$'` privately and review the specific rule. Do not remove unrelated rules. If HTTPS works but Composer attempts SSH, check the unauthenticated API response:

```bash
curl -sS -D - -o /dev/null \
    'https://api.github.com/repos/YusainiU/Laravel-Security-Auditor/contents/composer.json?ref=main' |
    grep -Ei '^(HTTP/|x-ratelimit-limit:|x-ratelimit-remaining:|x-ratelimit-reset:|retry-after:)'
```

HTTP 403 or 429 with zero remaining requests supports a rate-limit diagnosis; HTTP 403 alone does not prove the cause. See [Composer's repository driver documentation](https://getcomposer.org/doc/05-repositories.md#git-alternatives) and [the upstream GitHub fallback issue](https://github.com/composer/composer/issues/11215).

For **verified public** GitHub repositories with working HTTPS access, prefer the explicit Git driver. In a backed-up release-build checkout, change the affected entry's type from `vcs` to `git`, preserving ordering, options and other entries:

```json
{
    "type": "git",
    "url": "https://github.com/YusainiU/Laravel-Security-Auditor.git"
}
```

If another public repository fails after this correction, diagnose it separately. Do not indiscriminately convert private or path repositories. Review the manifest diff; if a lockfile refresh is necessary, preview it with `composer update --lock --no-install --no-plugins --no-scripts --no-interaction --dry-run`. Repeat without `--dry-run` only in the reviewed release-build checkout if acceptable. Validate and compare all lock entries, source references and metadata; do not deploy unintended changes. Do not run unrestricted Composer updates on a live application to fix access.

After deploying the reviewed release, use `php artisan security:composer-doctor`, `php artisan security:composer-repository laravel/framework` (or another actually locked package), and `php artisan security:fix --composer` when findings exist. Compare the executable, account and private Composer home/cache for maintenance and PHP-FPM; a cache hit does not prove fresh authentication. Keep raw solver logs and credentials private. Provision dedicated least-privilege read credentials for private repositories only if required; do not share personal tokens or SSH keys with the web account. Investigate a Composer runtime `security_review_required` result separately before executing production remediation. Run `composer diagnose` privately under the intended account: findings about the Composer executable and its bundled dependencies differ from application advisories and version-constraint recommendations. The infrastructure administrator should update a vulnerable Composer executable through its trusted installation channel (OS package manager for OS-managed installs, verified [Composer self-update](https://getcomposer.org/doc/03-cli.md#self-update-selfupdate) for a trusted standalone PHAR), with competing deployments held. Recheck the version, runtime vulnerability diagnostics and a fresh application audit and preview under each relevant identity. Do not use an application dependency update to repair the shared executable. A `reported_clean_with_warnings` result means the runtime vulnerability check passed but other diagnostic warnings remain; review them separately.

### Step 3 — Preview the installation

First ask Composer to show what it would install or change without applying the installation:

```bash
composer require 'simplydigital/laravel-security-auditor:1.0.3' --dry-run
```

Review the proposed packages and versions. If Composer reports a conflict, proposes unexpected changes or the preview fails, stop and seek help. Do not bypass platform checks or force unrelated dependency upgrades.

### Step 4 — Install the stable release

If the preview is acceptable, run:

```bash
composer require 'simplydigital/laravel-security-auditor:1.0.3'
```

Wait for Composer to finish. For an application served by a different account, use the [reviewed build umask and post-install permission checks](#prevent-http-500-after-composer-installation-or-upgrade) before accepting the release. Review the changes to your application's `composer.json` and `composer.lock` before accepting them. Laravel discovers the package automatically through Composer.

### Step 5 — Check that the installation works

```bash
composer show --locked simplydigital/laravel-security-auditor
php artisan list security
composer check-platform-reqs
php artisan security:doctor
```

Look for version `1.0.3` (or `v1.0.3`), registered `security:` commands and passing platform requirements.

The doctor checks the installation from the account that runs it. It can report warnings for optional features you have not set up. Exit code 0 means no failed checks, not necessarily that every feature is ready. Investigate failed checks and warnings relevant to the features you intend to use.

If the commands are missing or you cannot audit, see [troubleshooting](troubleshooting.md) before continuing.

### Step 6 — Run your first security audit

Check your application's locked PHP dependencies:

```bash
php artisan security:audit --composer
```

If your application uses npm, check its JavaScript dependencies too:

```bash
php artisan security:audit --npm
```

Or check both together:

```bash
php artisan security:audit --composer --npm
```

The audit checks dependency lockfiles against advisory data. It does not install fixes. It can contact advisory services and write local caches. npm sends dependency metadata to the configured registry; check your organization's disclosure policy before scanning private dependencies.

Immediately after an audit, you can see its exit code in a Bash terminal:

```bash
echo $?
```

| Exit code | Meaning | What to do |
| --- | --- | --- |
| 0 | No reported findings, or the check does not apply | Continue regular audits |
| 1 | Findings were reported | Review them with your application maintainer |
| 2 | A check was incomplete | Investigate and repeat the audit; do not treat it as clean |

For combined audits an incomplete check takes precedence. An npm check is not applicable without `package.json`. A missing or invalid npm lockfile can prevent a complete result.

Running `php artisan security:audit` without flags also reports the PHP runtime version. It cannot confirm PHP vulnerability status, so that result is incomplete. Use the explicit dependency flags above for routine checks. A clean audit is not proof that the whole application is secure.

**Basic setup ends here.** When your installation checks and applicable audits run successfully, you can stop if you only need command-line auditing. If you prefer the terminal, follow the [CLI-only guide](cli-only-installation.md) for private caches, previews, manual release deployment and scheduling. If findings remain, see [Understand and remediate findings](#understand-and-remediate-findings).

## Optional: enable the web dashboard

The dashboard lets authorized users run dependency audits in a browser. The following setup grants audit access only; it does not enable dependency changes or rollback.

### Step 1 — Check Livewire and authentication

Your application needs compatible Livewire 4 and working Laravel authentication (a login system). If Livewire is absent or incompatible, ask your application maintainer to install a compatible version following the application's normal dependency review. Do not upgrade an existing Livewire major version blindly.

You also need an existing trusted administrator account. The package does not create a user or an administrator role.

<a name="publish-configuration-and-migrate"></a>

### Step 2 — Publish configuration and review database setup

Publish the default configuration once:

```bash
php artisan vendor:publish --tag=security-auditor-config
```

This makes `config/security-auditor.php` available in your application. If it is already published, merge new settings manually: do not overwrite it using `--force`. If you specifically need a fresh copy during an upgrade, follow the [safe configuration replacement procedure](#optional--replace-a-previously-published-configuration). Literal PHP configuration values take precedence over environment-variable defaults.

Basic auditing does not need package database tables. The audit-only dashboard still uses your application's existing login and runtime services (such as its cache). Before enabling database-backed Auditor features, ask your maintainer to back up the database, inspect pending package and application migrations and review:

```bash
php artisan migrate:status
```

When the migrations are approved, apply them through the application's normal release procedure (in your development copy first):

```bash
php artisan migrate
```

This can apply other pending application migrations too. The optional legacy retirement ledger is outside ordinary migrations; it is not required for a normal installation.

### Step 3 — Enable audit-only dashboard settings

Open the existing `.env` file in the application root using your editor. Update the following entries, adding them only where missing:

```dotenv
SECURITY_AUDITOR_WEB_ENABLED=true
SECURITY_AUDITOR_REMEDIATION_ENABLED=false
SECURITY_AUDITOR_ALLOW_PRODUCTION_REMEDIATION=false
SECURITY_AUDITOR_PRODUCTION_SCHEDULED=false
SECURITY_AUDITOR_ROLLBACK_ENABLED=false
SECURITY_AUDITOR_ORCHESTRATION_ENABLED=false
SECURITY_AUDITOR_TEST_ENABLED=false
SECURITY_AUDITOR_TEST_ISOLATED_HOST=false
```

Do not replace the rest of your `.env` file or share it publicly. Check existing published configuration for literal values that could override these settings.

### Step 4 — Give an administrator permission

For applications using Laravel's default `web` session guard, open `config/security-auditor.php` and find its existing `authorization` section. For example:

```php
'authorization' => [
    'run-security-audit' => ['42'],
    'run-security-remediation' => [],
    'run-production-security-remediation' => [],
    'run-security-rollback' => [],
    'run-production-security-rollback' => [],
],
```

Replace `42` with the actual ID of your trusted administrator, keeping the quotes. Ask your maintainer to confirm the ID if you do not know it. Never assume this example is your administrator's ID.

Never authorize all logged-in users. Applications using roles, disabled accounts, tenants, different guards or other access policies should instead use their own Laravel gates. Existing application gates take precedence over the example configuration. Remove configured IDs before disabling or reassigning accounts and refresh configuration caches and idle workers.

Audit-only access does not grant the separate permissions required for remediation history, backup management or rollback. See [administrator access](web-dashboard.md#configure-administrator-access).

### Step 5 — Prepare the audit environment

The account running your browser requests may be different from the account in your terminal. Ask your maintainer to provide separate owner-only Composer home, Composer cache and npm cache directories with trusted executable paths for each account as applicable. Use private absolute paths outside public web roots. Keep least-privilege repository credentials private and do not give the web server permission to write application source or `vendor`.

See [environment configuration](environment.md). Never solve permissions problems by running the Auditor as root or making files writable by everyone. For Apache2/PHP-FPM production deployments, follow the [production deployment steps](#production-deployment-apache2-and-php-fpm) instead of applying the local development cache and server commands below to the live host.

### Step 6 — Refresh settings and open the dashboard

In your development copy:

```bash
php artisan config:clear
php artisan route:clear
php artisan package:discover --ansi
php artisan route:list --name=security-auditor
```

Start the application using its normal development procedure. For a standard local Laravel installation, you can use:

```bash
php artisan serve
```

Open your application URL in your browser and log in as the authorized administrator. Append `/security-auditor` to the application's base URL, keeping any existing application subpath.

For example, if the local development server is at `http://127.0.0.1:8000`, open:

```text
http://127.0.0.1:8000/security-auditor
```

Check all three cases before making the dashboard available:

- A logged-out visitor cannot access the dashboard.
- An ordinary logged-in user without permission is denied access.
- An authorized administrator can open the dashboard and run the applicable audit.

A 403 response usually means access is denied. A 404 may indicate the dashboard is disabled, Livewire is unavailable, routes are cached, or the URL is incorrect. If routes are missing on production, follow [the cache and route refresh procedure](#step-5--build-separate-laravel-configuration-caches) below. Use the [dashboard guide](web-dashboard.md) and [troubleshooting](troubleshooting.md) to investigate rather than weakening authorization.

## Production deployment: Apache2 and PHP-FPM

Use this section when deploying the **web dashboard** on a Linux server with Apache2 and PHP-FPM (including Ubuntu/Debian). Command-line-only installations need the maintenance account's private directories but do not need a separate web configuration cache or an Apache change.

This example uses an already working Laravel site. Adapt the names and absolute paths before running any commands. Keep production remediation, rollback and experimental features disabled during installation. Follow the [production application prerequisites](production-applications.md) and obtain separate approval under the [production remediation runbook](production-remediation.md) before enabling live dependency changes.

### Step 1 — Prepare and deploy the reviewed release

1. Complete installation or upgrade in a backed-up development checkout, review the Composer lockfile, publish or merge configuration and set the restrictive administrator permissions from the dashboard steps above.
2. Deploy the reviewed application release through the normal production procedure, with traffic and competing writers held as required. Apply reviewed pending migrations only after a database backup; see [upgrade Step 3](#step-3--check-and-apply-database-migrations).
3. Confirm the production configuration has `APP_ENV=production` and `APP_DEBUG=false` and the audit-only settings above. Never switch to a local environment to get around a refusal.
4. Preserve existing snapshots, deployment locks, history and recovery evidence. Do not proceed if protected work or an unresolved recovery hold remains.

Do not install packages, run Artisan or start remediation as root. The infrastructure administrator may use `sudo` for narrowly scoped OS provisioning or service configuration.

### Step 2 — Identify the actual accounts and filesystem layout

From the server's Laravel application root, inspect:

```bash
pwd
id
ps -eo user,pid,args | grep '[p]hp-fpm'
sudo apache2ctl -S
sudo apache2ctl -M | grep proxy_fcgi
```

Identify the FPM **pool serving this application**, not the root master process. A shared pool often runs as `www-data`; a dedicated application pool may use a different account. The maintenance identity is the non-root account that owns and manages the reviewed release. A Laravel user ID is not a Linux UID.

For the examples below, log in as the maintenance account and set these variables in one Bash shell. Substitute the actual values, including a web-readable group containing the web identity, and use a **different state directory for each application**:

```bash
app=/var/www/my-laravel-app
state=/var/lib/my-laravel-app-auditor
maint_user="$(id -un)"
maint_group="$(id -gn)"
web_user=www-data
web_group=www-data

cd "$app"
test -f artisan && test -f composer.json
id "$web_user"
id -u
```

Stop if the application path or either account is wrong. The accounts must be different for this production example. Prefer a dedicated FPM pool and Unix identity per application; separate directories do not isolate different sites that share the same Unix UID. Verify trusted absolute Composer, Node and npm executable paths for each identity (see [environment configuration](environment.md)); a CLI user's shell PATH or NVM installation may not be available to FPM.

### Step 3 — Provision separate private audit directories

Do not make an existing worker's Composer home readable or writable by the web user. A directory with mode `0700` belongs to just one executing identity; group membership alone does not give the web account access.

The following provisions **new** directories under a root-owned parent outside the document root. Run it only after checking that the chosen path is unused, or have the administrator inspect any existing paths and provision only missing directories. Do not run ownership-changing commands against existing recovery or credential directories.

```bash
sudo install -d -o root -g root -m 0755 "$state"
sudo install -d -o "$maint_user" -g "$maint_group" -m 0700 \
    "$state/maintenance" \
    "$state/maintenance/composer" \
    "$state/maintenance/composer-cache" \
    "$state/maintenance/npm-cache"
sudo install -d -o "$web_user" -g "$web_group" -m 0700 \
    "$state/web" \
    "$state/web/composer" \
    "$state/web/composer-cache" \
    "$state/web/npm-cache"
sudo install -d -o "$maint_user" -g "$web_group" -m 2750 \
    "$state/config"
```

If npm is not applicable, omit its cache configuration and directories as desired. Existing maintenance homes may instead be retained if their ownership, mode and parent protection are correct. The location above is for audit homes and caches only; it does not change the worker's backup, deployment lock or recovery workspace layout.

Update the existing application's `.env` entries once for the **maintenance account**. The example paths below correspond to the variables above; use literal absolute paths, not shell variables:

```dotenv
SECURITY_AUDITOR_COMPOSER_HOME=/var/lib/my-laravel-app-auditor/maintenance/composer
SECURITY_AUDITOR_COMPOSER_CACHE_DIR=/var/lib/my-laravel-app-auditor/maintenance/composer-cache
SECURITY_AUDITOR_NPM_CACHE=/var/lib/my-laravel-app-auditor/maintenance/npm-cache
```

Keep existing safe maintenance paths if appropriate. Do not replace the whole `.env` file. Confirm that the published `config/security-auditor.php` environment entries use the corresponding environment variables; literal overrides must be reviewed and merged rather than silently ignored. Provision least-privilege repository credentials separately for each account only if required. Never copy personal tokens or worker authentication into the web home. Follow the Composer verification key guidance in [environment configuration](environment.md) and the production runbook.

**Use the paths that actually exist on the server.** If retaining original maintenance directories under the application root, use their actual absolute paths in `.env` (for example `/var/www/my-laravel-app/storage/app/security-auditor/composer`), not a mixture of the application storage path and the separate state directory. Check all configured Composer and npm paths independently. A successful configuration cache rebuild cannot correct an incorrect `.env` value.

If `security:composer-doctor` reports diagnostics unavailable, check effective paths in the intended cache, ownership, private permissions and parent traversal before assuming GitHub authentication failed. The Composer home and cache must exist, belong to the executing account, be writable and traversable, have no group or other permission bits, and have no symlinked path components. Any isolated `auth.json` must be safe and private; absence is acceptable for public access. Do not create arbitrary replacement directories or relax permissions to make the diagnostic pass.

### Step 4 — Check production permissions before building caches

The web account must not be able to modify or replace the application source, `composer.json`, `composer.lock`, `vendor/`, local package source, trusted executables, config caches, deployment lock or private recovery evidence. Check effective access, including ancestors, shared groups, ACLs and symlinks. Writable Laravel runtime areas (for example logs, sessions and compiled views) need their own narrowly scoped access.

```bash
stat -c '%a %U:%G %n' . bootstrap bootstrap/cache \
    composer.json composer.lock vendor
namei -l "$app/bootstrap/cache"
namei -l "$state/config"
find composer.json composer.lock vendor -xdev \
    ! -type l -perm /022 -printf '%m %u:%g %p\n' | head -n 50
```

If present, inspect `bootstrap/cache/config.php` separately with `stat`. Extend inspection to every local Composer path package target and all relevant parent directories. The sample listing is not a complete permission acceptance check.

If a reviewed file or directory grants group or other write access, arrange correction through the deployment procedure while competing writers are held; for a mode-only problem use `chmod go-w -- path/to/reviewed-entry` on the reviewed entry. Preserve necessary read and traverse access. Protect config caches (they contain application secrets); a group-writable cache or a web-writable parent that allows replacement is unsafe. Do not use `chmod 777`, blanket recursive chmod/chown or make the worker's private directories shared. For ownership, filesystem or hard-link problems, see [runtime dependency permission checks](production-remediation.md#check-runtime-dependency-permissions).

#### Script — Inspect and correct runtime dependency permissions

Run this check after installing or upgrading dependencies and **before enabling or approving production remediation**. It uses the same Composer snapshot inventory as the doctor, including supported linked path packages, rather than assuming package names or recursively changing the application. A previous production installation had 511 unsafe entries in linked local packages even after its vendor tree had been corrected.

This is for an established physical Linux production checkout with the intended maintenance account, package migrations, private backup/recovery directories and deployment lock already prepared. If those prerequisites are not ready, complete the [production remediation setup](production-remediation.md#configure-and-activate-composer-remediation) first. Run from the application root as the configured non-root maintenance account, never as root or the web account.

For an unresolved historical operation, **do not change dependency modes or install a new package before evidence review**. Follow [the staged recovery procedure](backup-and-recovery.md#review-from-a-staged-candidate) first.

Paste this function into Bash. It is temporary for the current terminal session and does not create a web-accessible script. Its default mode is inspection only.

```bash
auditor_permissions() {
    php /dev/stdin "$@" <<'PHP'
<?php
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Support\Facades\Queue;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\{
    DependencySnapshot, DeploymentLock, LiveRecoveryState, MaintenanceIdentity,
    OrchestrationRepository, ProductionRemediation, WorkerPermissions, WorkerReadiness
};

function runPermissionCheck(array $args): int
{
    $apply = $args === ['--apply', '--confirm-quiesced'];
    if ($args !== [] && !$apply) {
        throw new DomainException('Use no arguments for inspection, or --apply --confirm-quiesced.');
    }
    $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
    if (!$uid || !is_file('artisan') || !is_file('vendor/autoload.php')) {
        throw new DomainException('Run from the application root as the non-root maintenance account.');
    }
    require getcwd().'/vendor/autoload.php';
    $app = require getcwd().'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    $root = base_path();
    $backup = storage_path('app/security-auditor/backups');
    $workspace = storage_path('app/security-auditor/live-recovery');
    if (!app()->environment('production')
        || !ProductionRemediation::workerIdentityMatches()
        || !WorkerPermissions::privateDirectory($backup, $uid)
        || !WorkerPermissions::privateDirectory($workspace, $uid)) {
        throw new DomainException('Verify the production environment, configured worker UID and private recovery directories.');
    }

    $lock = new DeploymentLock();
    $holds = [];
    $assertNoWork = static function (): void {
        $connection = ProductionRemediation::queueConnection();
        $queue = config('queue.connections.'.$connection);
        $queued = $queue['driver'] === 'database'
            ? DB::connection($queue['connection'] ?? null)->table($queue['table'])->useWritePdo()
                ->where('queue', WorkerReadiness::QUEUE)->exists()
            : Queue::connection($connection)->size(WorkerReadiness::QUEUE) !== 0;
        if ($queued || Remediation::hasBlockingHistory()
            || (new OrchestrationRepository())->hasUnresolvedOperation()
            || DB::table('security_auditor_orchestrations')->useWritePdo()->where('state', 'requested')->exists()) {
            throw new DomainException('Outstanding remediation work exists. Preserve the evidence and review history first.');
        }
    };
    try {
        if ($apply) {
            if (config('app.maintenance.driver', 'file') !== 'file'
                || !app()->isDownForMaintenance()) {
                throw new DomainException('Correction requires an approved file-maintenance window.');
            }
            $maintenance = MaintenanceIdentity::capture(storage_path('framework/down'), $uid);
            foreach (['production-worker', 'web-audit', 'submission'] as $key) {
                $hold = Cache::lock('security-auditor:'.$key, 1900);
                if (!$hold->get()) {
                    throw new DomainException('Auditor work is active. Wait for it to settle.');
                }
                $holds[] = $hold;
            }
            if (!$lock->acquire(DeploymentLock::path())) {
                throw new DomainException('The deployment lock is occupied. Do not force it.');
            }
            (new LiveRecoveryState($workspace, $root))->assertClear();
            $assertNoWork();
        }

        $snapshot = new DependencySnapshot();
        [$entries, $linked] = $snapshot->preflight($root.'/vendor', $backup);
        $paths = ['composer.json', 'composer.lock', 'vendor', ...array_keys($linked)];
        foreach (['vendor' => $entries, ...$linked] as $treeRoot => $tree) {
            foreach ($tree as $name => $entry) {
                if ($entry['type'] !== 'link') {
                    $paths[] = $treeRoot.'/'.$name;
                }
            }
        }

        $paths = array_unique($paths);
        $device = stat($workspace)['dev'];
        $unsafe = [];
        $inspect = static function (string $path) use ($uid, $device): array {
            clearstatcache(true, $path);
            $meta = WorkerPermissions::safePath($path) ? @stat($path) : false;
            if (!$meta || (!is_file($path) && !is_dir($path))
                || $meta['uid'] !== $uid || $meta['dev'] !== $device
                || (is_file($path) && $meta['nlink'] !== 1)) {
                throw new DomainException('Unsafe path, owner, filesystem or hard-link metadata; stop and review the deployment.');
            }
            return $meta;
        };
        foreach ($paths as $relative) {
            $path = $root.'/'.$relative;
            $meta = $inspect($path);
            if (($meta['mode'] & 0022) !== 0) {
                $unsafe[$path] = $meta;
                printf("%04o %s\n", $meta['mode'] & 07777, json_encode($relative, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            }
        }
        printf("Checked %d paths; %d grant group/other write access.\n",
            count($paths), count($unsafe));
        if (!$unsafe) {
            $snapshot->runtimePermissions($root, $entries, $linked, $workspace);
            echo "PASS: Runtime dependency permissions and ownership.\n";
            return 0;
        }
        if (!$apply) {
            echo "Inspection only. No permissions changed.\n";
            return 1;
        }

        // Review the complete printed list before authorizing any changes.
        $tty = @fopen('/dev/tty', 'r');
        if (!$tty) {
            throw new DomainException('An interactive operator is required.');
        }
        echo "Type REMOVE-WRITE to correct only the listed paths: ";
        $approved = trim((string) fgets($tty)) === 'REMOVE-WRITE';
        fclose($tty);
        if (!$approved) {
            echo "Cancelled; no permissions changed.\n";
            return 1;
        }
        foreach ($unsafe as $path => $meta) {
            $current = $inspect($path);
            foreach (['dev', 'ino', 'uid', 'gid', 'mode', 'nlink'] as $key) {
                if ($meta[$key] !== $current[$key]) {
                    throw new DomainException('An inspected entry changed; stop and review.');
                }
            }
        }
        $assertHeld = static function () use ($lock, $holds, $maintenance): void {
            foreach ($holds as $hold) {
                if (!$hold->isOwnedByCurrentProcess()) {
                    throw new DomainException('An Auditor lock expired. Review the remaining entries before continuing.');
                }
            }
            if (!$lock->held(DeploymentLock::path())
                || !MaintenanceIdentity::matches(storage_path('framework/down'), $maintenance)) {
                throw new DomainException('The maintenance or deployment hold was lost.');
            }
        };
        $assertHeld();
        (new LiveRecoveryState($workspace, $root))->assertClear();
        $assertNoWork();
        foreach ($unsafe as $path => $meta) {
            $current = $inspect($path);
            foreach (['dev', 'ino', 'uid', 'gid', 'mode', 'nlink'] as $key) {
                if ($meta[$key] !== $current[$key]) {
                    throw new DomainException('An inspected entry changed; stop and review.');
                }
            }
            $mode = ($meta['mode'] & 07777) & ~0022;
            if (!@chmod($path, $mode) || ($inspect($path)['mode'] & 07777) !== $mode) {
                throw new DomainException('Permission correction stopped; review all entries before continuing.');
            }
        }
        $assertHeld();
        [$entries, $linked] = $snapshot->preflight($root.'/vendor', $backup);
        $snapshot->runtimePermissions($root, $entries, $linked, $workspace);
        echo "PASS: Runtime dependency permissions and ownership.\n";
        return 0;
    } finally {
        $lock->release();
        foreach (array_reverse($holds) as $hold) {
            $hold->release();
        }
    }
}

try {
    exit(runPermissionCheck(array_slice($argv, 1)));
} catch (DomainException $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
} catch (Throwable) {
    fwrite(STDERR, "Permission check refused or failed; inspect the doctor and deployment evidence privately.\n");
}
exit(1);
PHP
}
```

**1. Inspect first.** Run:

```bash
auditor_permissions
```

An exit code of 1 indicates unsafe modes or an inspection refusal. Review all listed paths. The function does not change ownership, follow symlinks, grant new read permissions or make application storage writable. Owner, device, hard-link and unsupported path problems require a separate reviewed deployment correction.

**2. Correct only after review.** The infrastructure administrator must establish the independent traffic and writer holds, stop remediation consumers and failed-job replay, preserve the maintenance identity and verify the original evidence is settled. Use the existing approved deployment procedure. Make sure file maintenance is active and the doctor has no unresolved recovery obligation. Then run:

```bash
auditor_permissions --apply --confirm-quiesced
```

Review the complete list printed again under the deployment lock. Type `REMOVE-WRITE` only if every listed file and directory is approved for correction. This removes only group and other write bits; for example, `2775` becomes `2755`, `0775` becomes `0755` and `0664` becomes `0644`. If correction fails partway through, keep traffic held, inspect the remaining paths, and do not assume a successful result or restore unsafe modes.

**3. Verify independently.** Run the function again without arguments, then run `php artisan security:doctor`. The **Runtime dependency permissions and ownership** row should be **PASS**. Other failures still require review. The runtime check alone does not prove that the web identity cannot replace files through writable parent directories or ACLs; check the ancestry and effective permissions described above.

Verify the web identity can read both manifests but cannot write them:

```bash
(
    set -e
    for file in composer.json composer.lock; do
        sudo -u "$web_user" test -r "$app/$file"
        sudo -u "$web_user" test ! -w "$app/$file"
        echo "PASS: $file is readable but not writable by the web account"
    done
)
```

If these checks fail, review ownership, group membership and parent traversal. For example, a reviewed regular manifest owned by the maintenance account and assigned to the verified web-readable group can use mode `0640`. Do not grant PHP-FPM write access to the checkout.

Repeat the inspection after every Composer installation or update and before every approved remediation. Use a restrictive deployment umask (for example `0027`) where appropriate; it does not override every explicit mode set by deployment tools. This script is a reviewed deployment aid, not a substitute for the production worker's fail-closed checks, authorization, recovery or health verification. Do not place the correction in an unattended cron task or allow the web account to invoke it.

#### Prevent HTTP 500 after Composer installation or upgrade

**A successful CLI audit, platform check and application test suite do not prove the website can boot.** In one v1.0.3 CLI-only deployment, all four dependency updates and 67 tests passed, but PHP-FPM returned HTTP 500. The new package directories had mode 2700, PHP files had mode 0600 and generated Laravel package/service manifests had mode 0700. The deployment shell used umask 0077. PHP-FPM could not read required code or manifests. The same issue can occur when installing or upgrading the Auditor itself.

**1. Check the build umask before installing packages or rebuilding caches.**

```bash
umask
umask -S
```

For a reviewed deployment with a trusted, read-only-to-the-web group, suitable group inheritance and no writable source ancestors, an example build umask is 0027 (commonly files 0640 and directories 0750, subject to tool behavior and ACLs). Keep it scoped to the approved release build, not a live dependency update.

```bash
(
    set -e
    umask 0027
    composer install
)
```

Use the application's intended install mode, e.g. `--no-dev` if appropriate, and its reviewed plugin/script policy. For a package install or upgrade, apply the same reviewed umask to the approved Composer command and subsequent deployment-time Artisan cache generation. An install may preserve or explicitly change modes, so the umask is not proof of effective permissions. Preserve stricter modes for credential files, separate private Auditor home/cache directories, backups and recovery evidence. When using `umask 077` for private provisioning, use a subshell so it does not affect later build commands. Never relax private runtime paths just to make package code readable.

**2. Inspect the actual serving account and generated files.** Run from the application root as the maintenance account. Replace `www-data` with the actual PHP-FPM identity (see Step 2); do not assume the CLI account is the web identity. Inspect expected runtime files and ancestors, not secret contents:

```bash
web_user=www-data
id "$web_user"
stat -c '%U:%G %a %n' . vendor vendor/composer bootstrap bootstrap/cache
namei -l vendor/composer/autoload_real.php
for file in bootstrap/cache/packages.php bootstrap/cache/services.php; do
    if [ -e "$file" ] || [ -L "$file" ]; then
        namei -l "$file"
        stat -c '%U:%G %a %n' "$file"
    fi
done
```

Check all affected package trees and autoload files, actual configured web cache paths (including a separate web cache if used), generated route/event caches if present, required source code and reviewed local path-package targets. Verify that required source and generated files are readable and all relevant directories traversable by the serving identity; verify also that this identity cannot modify or replace them through any writable ancestor or ACL. Do not grant it access to private maintenance configuration, caches or repository credentials. An absent optional cache is not itself a fault, but missing required generated artifacts need review.

For example, check a reviewed distribution package and its generated autoload tree. Replace the example package with the actual affected package(s). Inspect ownership, links, private metadata and mount boundaries before running this check; do not assume every file in an arbitrary package tree should be readable by the web account. Omit the example package if not installed or replace it with a reviewed runtime-only directory.

```bash
(
    set -eu
    web_user=www-data
    for dir in vendor/nesbot/carbon vendor/composer; do
        test -d "$dir" && test ! -L "$dir" || exit 1
        if ! problems=$(sudo -u "$web_user" find -P "$dir" -xdev \
            \( -type f \( ! -readable -o -writable \) -o \
               -type d \( ! -readable -o ! -executable -o -writable \) \) -print); then
            echo "FAIL: could not inspect $dir" >&2
            exit 1
        fi
        if [ -n "$problems" ]; then
            printf 'FAIL: inspect access in %s:\n%s\n' "$dir" "$problems" >&2
            exit 1
        fi
        printf 'PASS: inspected files and directories in %s\n' "$dir"
    done
    for file in bootstrap/cache/packages.php bootstrap/cache/services.php; do
        if [ -e "$file" ] || [ -L "$file" ]; then
            test -f "$file" && test ! -L "$file" || exit 1
            sudo -u "$web_user" test -r "$file"
            if sudo -u "$web_user" test -w "$file"; then
                echo "FAIL: writable manifest $file" >&2
                exit 1
            fi
        fi
    done
)
```

This example checks only the listed regular files/directories on the same filesystem; it does not validate symlink targets, other mounts, ancestor replacement rights, the actual FPM environment or other required deployment files. Review those separately. Check that `vendor`, its parents and `bootstrap/cache` cannot be replaced or written by the web identity; if the host requires writable runtime caches, separate them from protected generated manifests and use the approved host layout. A setgid directory with mode 2775 and group `www-data` is still group-writable. Protect Laravel's necessary writable runtime storage separately.

**3. If the site returns HTTP 500, inspect before changing anything.**

Check the application's actual log and the relevant Apache vhost and PHP-FPM logs, correlated with a fresh failed request:

```bash
ls -lht storage/logs
sudo tail -n 40 /var/log/apache2/error.log
sudo journalctl -u apache2 -u php8.5-fpm --since "15 minutes ago" --no-pager
```

Replace the log path and FPM unit with the host's real values. An Apache log may show a denied PHP include or class-not-found even when Laravel cannot boot far enough to log its exception. `Class "view" does not exist` can be secondary to bootstrap failure; check the actual underlying error and generated files rather than assuming a dependency bug. Keep logs private, redact secrets and leave public debugging off.

When a reviewed, ordinary file is owned by the maintenance account and its group is the intended serving group, a mode-only correction can be as narrow as:

```bash
chmod 640 -- bootstrap/cache/packages.php bootstrap/cache/services.php
```

Only run this example if **both** files exist, are regular non-link files, their owners/groups and contents are trusted, and the group is allowed to read them. For another affected regular package file use a reviewed `chmod g+r,go-w -- path/to/file`; for a reviewed directory requiring traversal use `chmod g+rx,go-w -- path/to/directory`. These commands do not fix wrong ownership, ACLs or writable ancestors. Preserve executables' intended modes and correct all relevant files through the approved build/deployment permission procedure. Avoid blanket chmod/chown, traversing symlinks, changing permissions during unresolved recovery or enabling web writes; if ownership or required access is uncertain, stop and ask the administrator. Rebuild affected cache files as the non-root deployment identity with the reviewed umask only when appropriate to the release, retaining separate web/maintenance configuration. Recheck the files after discovery/cache generation.

**4. Require served-release acceptance.** Test only against isolated test databases; do not run database-changing test suites against production. Verify applicable platform checks, fresh audits, effective file permissions, and the real application URL through the actual web server, before restoring normal traffic. For example, from an approved verification session (replace the URL; expect the application's intended status/redirect rather than assuming every route returns 200):

```bash
curl -sS -o /dev/null -w 'HTTP status: %{http_code}\n' \
    https://example.com/my-app/
```

A status code alone is insufficient: verify actual served release, expected page, authorization, representative application features and required assets, and inspect new error logs. Hold traffic and competing writers while verification is incomplete. Restore a reviewed previous release via the host's recovery procedure if needed; retain the evidence. No new package or migration should be installed merely to fix a mode problem. CLI-only installations also need these deployment checks even when the Auditor dashboard is disabled.

### Step 5 — Build separate Laravel configuration caches

Laravel loads cached configuration instead of re-reading `.env` on each request. Merely changing an FPM environment variable while sharing the worker's existing config cache will not select new Auditor paths.

Build the normal maintenance cache with the approved maintenance `.env` and the usual protected release procedure. If the dashboard returns HTTP 404 and `php artisan route:list --name=security-auditor` returns no routes, first confirm the package and Livewire 4 are installed, `SECURITY_AUDITOR_WEB_ENABLED=true` is present once in `.env`, and the published configuration does not override `web_enabled` to false. The routes are conditional on the effective dashboard setting and Livewire availability. A stale configuration or route cache can keep them unregistered even after the `.env` setting changes.

**Refresh configuration, routes and package discovery before checking the dashboard.** From the Laravel application root, as the non-root maintenance account, with traffic and competing writers held as required and cache parents protected, run this sequence for the default maintenance cache location. Stop if any command fails:

```bash
(
    set -e
    umask 0027
    php artisan config:clear
    php artisan route:clear
    php artisan package:discover --ansi
    php artisan config:cache
    php artisan route:list --name=security-auditor
)
```

When the dashboard is enabled, the route list should include `security-auditor` (dashboard), `security-auditor/history` and `security-auditor/backups`. Route registration is not authorization; test access separately. If routes remain missing, review the effective `security-auditor.web_enabled` value, package discovery and Livewire rather than adding manual routes or weakening permissions. The command does not clear the shared application cache or change dependencies.

Keep the existing cache path used by CLI/worker invocations; if the host uses a customized `APP_CONFIG_CACHE`, retain that established path. Verify the resulting cache permissions and do not clear both caches blindly or make `bootstrap/cache` web-writable to permit cache generation.

Generate the web cache as the maintenance account with the three web-specific environment overrides. Use a temporary file in a private staging directory, verify it and publish it atomically in the protected config directory. The maintenance account must be able to assign the chosen web-readable group; ask the administrator to arrange that limited access if needed. The web user must only be able to read the final configuration file, not write or replace it.

```bash
(
    set -euo pipefail
    umask 0027
    build_dir=$(mktemp -d "$state/config/.build.XXXXXXXX")
    APP_CONFIG_CACHE="$build_dir/web.php" \
    SECURITY_AUDITOR_COMPOSER_HOME="$state/web/composer" \
    SECURITY_AUDITOR_COMPOSER_CACHE_DIR="$state/web/composer-cache" \
    SECURITY_AUDITOR_NPM_CACHE="$state/web/npm-cache" \
        php artisan config:cache

    php -r '
        $config = require $argv[1];
        $env = $config["security-auditor"]["environment"];
        foreach (["COMPOSER_HOME" => "composer",
                  "COMPOSER_CACHE_DIR" => "composer-cache",
                  "npm_config_cache" => "npm-cache"] as $key => $dir) {
            if (($env[$key] ?? null) !== $argv[2]."/web/".$dir) {
                fwrite(STDERR, "Unexpected web directory for ".$key.PHP_EOL);
                exit(1);
            }
        }
        echo "PASS: web audit directory settings".PHP_EOL;
    ' "$build_dir/web.php" "$state"

    chgrp "$web_group" "$build_dir/web.php"
    chmod 0640 "$build_dir/web.php"
    mv -T -- "$build_dir/web.php" "$state/config/web.php"
    rmdir -- "$build_dir"
)
```

Stop on failure; do not switch Apache to an unverified cache. A failed build may leave a private staging directory containing sensitive configuration; handle it privately through the deployment procedure. If npm settings were omitted, adjust the build and verification consistently. For hosts using a separate web cache, the preceding maintenance refresh alone is not sufficient: complete the web cache build above even if the CLI route list now passes. With the new web cache installed, verify the route list for that configuration as the maintenance account:

```bash
APP_CONFIG_CACHE="$state/config/web.php" php artisan route:list --name=security-auditor
```

If the deployment uses route caching, rebuild it only after verifying both configurations register the same intended routes, using the host's reviewed release procedure. Verify the maintenance cache uses the maintenance paths and both caches refer to the same approved database, queue, persistent application cache/lock namespace, app key and authorization settings. Never print or share either complete cache file. The audit homes are separate from Laravel's **shared** application cache.

The Laravel framework's [configuration caching documentation](https://laravel.com/docs/13.x/configuration#configuration-caching) describes cached configuration; `APP_CONFIG_CACHE` selects the cache file before application bootstrap.

### Step 6 — Configure Apache2 for this application's web cache

Locate the existing Apache site or Alias configuration for the actual application, for example:

```bash
sudo grep -RnF "$app" /etc/apache2/sites-enabled/ /etc/apache2/conf-enabled/
```

Back up the reviewed Apache configuration privately. Inside the existing `<Directory "/var/www/my-laravel-app/public">` block for this application, add the following directive (adapt the literal path). If there is no such block, have the administrator add an appropriately scoped one without replacing existing access controls, Alias or FPM handler settings.

```apache
ProxyFCGISetEnvIf "true" APP_CONFIG_CACHE "/var/lib/my-laravel-app-auditor/config/web.php"
```

This [Apache mod_proxy_fcgi directive](https://httpd.apache.org/docs/2.4/mod/mod_proxy_fcgi.html#proxyfcgisetenvif) passes the selected cache path to the PHP-FPM request. It needs Apache 2.4.26 or newer and the proxy_fcgi module. Do not set it globally or in a shared FPM pool for multiple applications. A dedicated pool may instead provide its own equivalent environment setting; choose one consistent mechanism. Do not change the handler, public URL or existing application subpath.

Test first, then reload Apache only if the configuration test succeeds:

```bash
sudo apache2ctl configtest && sudo systemctl reload apache2
```

Use the approved host procedure to reload the affected PHP-FPM runtime if required (for example, to refresh OPcache), and refresh affected idle workers. Do not reopen traffic until the deployment is verified. If the site fails, restore the reviewed previous Apache configuration and its matching cache/release; keep independent traffic and writer holds until verification succeeds.

#### Troubleshoot Git ownership and inconsistent Composer path-repository previews

If the maintenance account's Composer preview succeeds but PHP-FPM reports `Composer proposed an unsupported lock operation or version format`, inspect the actual difference before changing permissions or package versions. In particular, Composer may report `fatal: detected dubious ownership` for the application checkout or a nested Git repository used as a local Composer `path` package.

The web account intentionally does not own the deployed source. Git refuses to trust repositories owned by another user unless a protected configuration explicitly permits them. Composer's default path-repository reference mode (`auto`) can use a Git HEAD commit when available or a configuration-based hash otherwise. If Git inspection fails for PHP-FPM, the same local package can appear to have a different reference during the web dry run. For example, an unexpected `dev-main fcc2289 => dev-main 6d485ff` transition can be a reference inconsistency rather than an intended update. The Auditor v1.0.3 refuses to approve an unsupported version/commit-reference format. Do not bypass that refusal or assume that every development-reference change is harmless. If a later preview succeeds, this alone does not identify the original unsupported operation. Capture the targeted dry-run output privately under the same account/configuration, compare lock operation summaries and references, and require a fresh complete plan. Do not weaken validation or assume Git ownership is the cause without matching evidence.

See [Git's safe.directory documentation](https://git-scm.com/docs/git-config#Documentation/git-config.txt-safedirectory) and [Composer path repositories](https://getcomposer.org/doc/05-repositories.md#path).

**1. Inspect the intended repositories.** Reuse the `app`, `state` and `web_user` variables from Step 2. The following example uses a local package under `packages/Simplydigital/ExamplePackage`; replace it with the actual verified package root. Only include repositories that produce the ownership diagnostic. Run as the non-root maintenance account, from the actual application root:

```bash
cd "$app"
package="$app/packages/Simplydigital/ExamplePackage"

stat -c '%U:%G %a %n' "$app" "$app/.git" "$package" "$package/.git"
namei -l "$app" "$app/.git" "$package" "$package/.git"
git -C "$package" rev-parse HEAD
```

Privately review the corresponding package entry in `composer.lock` (version and source/dist reference), the path repository declaration, the actual checkout and current HEAD. A worktree or submodule may have a `.git` file rather than a directory: inspect the resolved Git metadata location too. Confirm that the maintenance and web contexts use the same approved release. Only trust known deployment-owned checkouts whose source, Git configuration, hooks, metadata, parent directories and link targets cannot be modified or replaced by the web identity or other untrusted users. Check effective permissions, including ACLs where relevant. Do not proceed if ownership, integrity or trust is uncertain.

**2. Test the narrow exception for one CLI preview.** After reviewing the existing Git protected configuration, use only the exact trusted paths. If command-scope Git settings already exist, have the administrator preserve and reconcile them rather than overwriting them. For an approved manual remediation installation, the example below selects the correct web cache and existing web identity. It does not change Git configuration files or apply dependency updates:

```bash
sudo -u "$web_user" env \
    GIT_CONFIG_COUNT=2 \
    GIT_CONFIG_KEY_0=safe.directory \
    GIT_CONFIG_VALUE_0="$app" \
    GIT_CONFIG_KEY_1=safe.directory \
    GIT_CONFIG_VALUE_1="$package" \
    APP_CONFIG_CACHE="$state/config/web.php" \
    php artisan security:fix --composer
```

Run `php artisan security:fix --composer` separately as the maintenance account using its own cache. A matching successful status is only a first check, not proof that the plans match. Compare the proposed packages, actions and before/after versions from the actual browser preview against the privately reviewed maintenance solver plan for the same locked inputs, advisory scope and installed development dependency mode. Use the same Composer executable and sanitized isolated maintenance environment (see the terminal diagnostics in Step 2 of installation). Keep raw solver output private. An unexpected local package reference change must be explained; if either preview remains incomplete or differs, stop and resolve the discrepancy before submitting any job. This CLI simulation does not establish the actual PHP-FPM request environment.

If you need the actual maintenance plan for comparison (the Artisan preview reports status only), this optional read-only diagnostic uses the same scanner, install mode, sanitized Composer environment and resolution-plan parser as the package. Run in the intended maintenance context with no competing dependency changes. It displays only a validated plan, not raw Composer logs:

```bash
php <<'PHP'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Simplydigital\SecurityAuditor\Reporting\ComposerInstallMode;
use Simplydigital\SecurityAuditor\Reporting\ResolutionPlan;

try {
    $result = app(\Simplydigital\SecurityAuditor\Scanners\DependencyScanner::class)
        ->scan('composer', base_path());
    if ($result['code'] === 2) {
        throw new \RuntimeException('Audit incomplete.');
    }
    $packages = array_values(array_filter(
        array_keys($result['findings']),
        fn ($name) => is_string($name) && preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $name)
    ));
    if (!$packages) {
        echo "No actionable packages.\n";
        exit(0);
    }
    $environment = ComposerInstallMode::environment(ComposerInstallMode::detect(base_path()));
    $environment['SHELL_VERBOSITY'] = '0';
    $binary = config('security-auditor.executables.composer')
        ?: (new \Symfony\Component\Process\ExecutableFinder())->find('composer');
    if (!is_string($binary) || !is_executable($binary)) {
        throw new \RuntimeException('Composer unavailable.');
    }
    $process = new \Symfony\Component\Process\Process(
        [$binary, '--no-plugins', '--no-scripts', '--no-ansi', 'update', ...$packages,
         '--with-all-dependencies', '--minimal-changes', '--no-interaction', '--dry-run'],
        base_path(), $environment, null, 600
    );
    $process->run();
    if (!$process->isSuccessful()) {
        throw new \RuntimeException('Composer dry run failed.');
    }
    $operations = ResolutionPlan::operationsFromDryRun(
        $process->getErrorOutput()."\n".$process->getOutput()
    );
    echo "Validated operations: ".count($operations)."\n";
    echo ResolutionPlan::display($operations)."\n";
} catch (\Throwable $e) {
    fwrite(STDERR, "Plan unavailable. Review private diagnostics; do not approve.\n");
    exit(1);
}
PHP
```

Compare the complete list with the fresh dashboard preview, not just the number of rows. The diagnostic does not issue an approval fingerprint or queue a job. A match is not authorization or proof that future repository results will be unchanged; the worker must still perform its normal revalidation.

**3. Make the exception specific to the application, only if the test succeeds.** For Apache2 with PHP-FPM, back up the existing site configuration privately. Add the following directives to the existing application-specific `<Directory "/var/www/my-laravel-app/public">` block described above, adapting the literal paths to your verified repositories. Keep the existing `APP_CONFIG_CACHE`, handler, access controls and other settings. Do not install these settings globally or in a shared PHP-FPM pool; if other command-scope Git settings already exist, reconcile them first. Each additional repository requires its own numbered key/value pair and the correct count.

```apache
ProxyFCGISetEnvIf "true" GIT_CONFIG_COUNT "2"
ProxyFCGISetEnvIf "true" GIT_CONFIG_KEY_0 "safe.directory"
ProxyFCGISetEnvIf "true" GIT_CONFIG_VALUE_0 "/var/www/my-laravel-app"
ProxyFCGISetEnvIf "true" GIT_CONFIG_KEY_1 "safe.directory"
ProxyFCGISetEnvIf "true" GIT_CONFIG_VALUE_1 "/var/www/my-laravel-app/packages/Simplydigital/ExamplePackage"
```

Test and reload Apache using the approved deployment procedure:

```bash
sudo apache2ctl configtest && sudo systemctl reload apache2
```

Complete the account and browser verification in Step 7. Run a fresh audit and preview when remediation is separately authorized, and verify that the unexpected reference transition is absent and the web and maintenance plans agree. Do not queue a test job merely to verify installation. Include the scoped settings in the application's release and recovery procedures and re-review trust whenever the checkout layout changes.

Never use `safe.directory=*`, a broad directory wildcard, blanket ownership changes, group/world-writable code, web-writable Git metadata or shared SSH credentials to solve this issue. Git trust is not write access; the web account must remain unable to mutate source or dependencies. If the repository is not trusted and protected, correct the deployment structure instead. If a legitimate development-reference transition remains unsupported, use the application's reviewed external dependency deployment workflow; do not relax the Auditor's approval parser or lockfile verification.

### Step 7 — Verify from both accounts and the browser

Check each directory with its actual executing identity. For the example layout:

```bash
(
    set -e
    for dir in composer composer-cache npm-cache; do
        test -w "$state/maintenance/$dir"
        sudo -u "$web_user" test -w "$state/web/$dir"
        if sudo -u "$web_user" test -r "$state/maintenance/$dir" ||
           sudo -u "$web_user" test -w "$state/maintenance/$dir" ||
           sudo -u "$web_user" test -x "$state/maintenance/$dir"; then
            echo "FAIL: maintenance directory accessible to web identity" >&2
            exit 1
        fi
        echo "PASS: separated $dir"
    done
    sudo -u "$web_user" test -r "$state/config/web.php"
    if sudo -u "$web_user" test -w "$state/config/web.php" ||
       sudo -u "$web_user" test -w "$state/config"; then
        echo "FAIL: web configuration is writable" >&2
        exit 1
    fi
    echo "PASS: web configuration read-only"
)
```

Adjust checks if existing protected maintenance paths were retained. Stop if any check fails. Also verify the web identity cannot replace the caches through parent directories or modify dependencies or recovery evidence. A directory check alone cannot establish application authorization.

From the maintenance account:

```bash
php artisan env
php artisan security:doctor
php artisan security:audit --composer
```

For npm projects also run `php artisan security:audit --npm`. The doctor reports checks for the account running it; a CLI pass does not establish FPM access. A findings exit code of 1 is different from an incomplete audit (exit 2). See the exit-code table above.

Use a restricted verification session on the actual HTTPS application URL, keeping the existing subpath (for example `/my-app/security-auditor`):

- Verify that the expected application release is serving, guests and unauthorized accounts are denied, and an authorized administrator can open the Auditor.
- Run the Composer audit and applicable npm audit in the dashboard. An incomplete audit is not a clean result.
- Verify the read-only preview only when the separate permissions and remediation prerequisites permit it. Do not submit a production remediation job merely to test this installation.
- Confirm the rest of the application works normally, with expected runtime and assets, before reopening traffic under the normal release procedure.

If the dashboard reports `Audit directory is not writable for COMPOSER_HOME` (or another audit directory), compare the actual FPM identity, private paths, cache selection and effective permissions. Check that Apache has selected this application's web cache, not the maintenance cache; use private server diagnostics and never publish a phpinfo page or configuration dump. If `Runtime dependency permissions and ownership` fails, inspect the dependency modes, ownership and recovery filesystem using the production runbook. Do not start a remediation worker to fix either problem. A worker readiness warning can be normal for an audit-only installation or deliberately stopped production consumer.

### Step 8 — Maintain the two caches when upgrading

**Whenever you modify `.env`, `config/security-auditor.php`, authorization or upgrade the Auditor on a production installation with separate Apache/PHP-FPM and maintenance caches:**

1. Rebuild the maintenance configuration cache using the approved maintenance settings.
2. Rebuild the separate web configuration cache using [Step 5](#step-5--build-separate-laravel-configuration-caches), preserving its private runtime paths. Verify the replacement before publishing it.
3. Verify both configuration contexts, including application identity, shared queue/cache namespace, authorization and account-specific paths. Refresh affected idle workers and PHP-FPM through the approved deployment procedure.
4. Run `php artisan security:doctor` as the intended maintenance account and resolve relevant failed checks and warnings.
5. Refresh the dashboard and run a fresh read-only Composer preview if remediation has been separately authorized and activated. Verify the intended administrator can review the plan and unauthorized users cannot submit it. Do not queue a test job merely to verify installation.

Repeat the checklist after approved dependency changes and other deployments. Follow the protected release procedure, settle unresolved operations first, and hold traffic and competing writers as required. Keep the Apache cache path consistent with the active release and recovery instructions. A generic `php artisan config:cache` run in the maintenance context does not refresh the separate web cache. Do not enable production remediation just to make installation checks pass.

#### Diagnose a successful dry run with no remediation button

For ordinary manual production remediation, the button requires a valid nonempty plan, remediation enabled, production opt-in, experimental orchestration disabled and the signed-in user's audit, remediation and production-remediation gates. A stale web cache can retain `orchestration.enabled=true` even though the maintenance cache and `.env` have been corrected.

From the actual remote application root, as the non-root maintenance account, compare the effective caches. Reuse the `app` and `state` variables from Step 2, adapting any custom cache paths to the actual maintenance and Apache-selected paths. These examples assume Artisan Tinker is already installed; do not install it on production merely to diagnose configuration.

```bash
(
    set -euo pipefail
    cd "$app"
    test -f artisan
    for cache in "$app/bootstrap/cache/config.php" "$state/config/web.php"; do
        test -f "$cache"
        echo "=== $cache ==="
        APP_CONFIG_CACHE="$cache" php artisan tinker --execute='
            dump([
                "environment" => app()->environment(),
                "config_cache" => app()->getCachedConfigPath(),
                "web_enabled" => config("security-auditor.web_enabled"),
                "remediation_enabled" => config("security-auditor.remediation.enabled"),
                "production_allowed" => config("security-auditor.remediation.allow_production"),
                "orchestration_enabled" => config("security-auditor.orchestration.enabled"),
                "production_remediation_available" =>
                    \Simplydigital\SecurityAuditor\Reporting\ProductionRemediation::enabled(),
                "composer_home" => config("security-auditor.environment.COMPOSER_HOME")
                    ?: storage_path("app/security-auditor/composer"),
                "composer_cache" => config("security-auditor.environment.COMPOSER_CACHE_DIR")
                    ?: storage_path("app/security-auditor/composer-cache"),
            ]);
        '
    done
)
```

For approved manual production remediation, both contexts should report production, web and remediation enabled, production allowed, orchestration disabled, and production remediation available. Private directory paths should differ and exist for the correct identities. For audit-only use, remediation being unavailable is expected.

Verify the actual signed-in administrator's authorization using the web cache. Replace the example ID with the trusted user's ID from this application, not a Linux UID. The default session guard is assumed; custom guards, roles and tenant-aware policies must also be verified in the authenticated session.

```bash
AUDITOR_ADMIN_ID=2 APP_CONFIG_CACHE="$state/config/web.php" \
php artisan tinker --execute='
    $user = auth()->guard()->getProvider()->retrieveById(
        getenv("AUDITOR_ADMIN_ID")
    );

    $gate = $user ? \Illuminate\Support\Facades\Gate::forUser($user) : null;

    dump([
        "user_found" => $user !== null,
        "audit_allowed" => $gate?->allows("run-security-audit") ?? false,
        "remediation_allowed" => $gate?->allows("run-security-remediation") ?? false,
        "production_gate_defined" =>
            \Illuminate\Support\Facades\Gate::has("run-production-security-remediation"),
        "production_remediation_allowed" =>
            $gate?->allows("run-production-security-remediation") ?? false,
        "overall_authorization" =>
            app(\Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization::class)
                ->allows($user),
    ]);
'
```

If individual gates pass but overall authorization fails, inspect the effective flags (especially orchestration) before changing authorization. Rebuild both caches using the checklist above and run a fresh preview. Never print the full cached configuration or credentials. A CLI simulation with the web cache does not establish actual PHP-FPM identity, runtime or authenticated-session authorization; confirm in the browser. A deliberately stopped dedicated worker or absent recent readiness acknowledgement is not itself a reason to enable automated execution or start a worker. See the [production remediation guide](production-remediation.md) for safe submission and execution.

To uninstall, first follow [Uninstall safely](#uninstall-safely). During the reviewed release, remove the application-specific Apache cache override or intentionally retain it as part of the host's normal configuration management, regenerate the matching caches without Auditor settings and verify the site before retiring obsolete cache files. Retain required private audit records and recovery evidence, and never remove shared host paths or another application's caches.

For production Composer remediation, continue to the [separate production activation and execution guide](production-remediation.md). This Apache/FPM setup does not authorize or execute remediation.

## Optional: schedule daily audits

A scheduled audit checks for findings regularly; it does not approve or install updates.

Ask your maintainer to add the following example to your application's `routes/console.php` (inside the existing PHP file):

```php
\Illuminate\Support\Facades\Schedule::command('security:audit --composer --npm')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/dependency-audit.log'));
```

This schedules a daily audit at 2:00 a.m. in the application's scheduler timezone. For a Composer-only application, use `security:audit --composer` instead.

Check the schedule:

```bash
php artisan schedule:list
```

Your application's normal Laravel scheduler must already be running for this to execute automatically. Configure it under an appropriate non-root account with private audit caches. Keep the log private, rotate it and monitor both reported findings and incomplete audits. A scheduled audit does not itself send an alert to you.

See [scheduled audits](cli-reference.md#scheduled-audits) for more information.

## Understand and remediate findings

### Preview a potential fix

If an audit reports vulnerabilities, ask your maintainer to review the affected packages and potential updates. You can preview Composer changes:

```bash
php artisan security:fix --composer
```

For npm findings, use:

```bash
php artisan security:fix --npm
```

Run these separately. The commands are dry runs, not automatic fixes, and can contact external services and write caches. Do not add `--apply`; it is not supported. An npm preview may report remaining advisories even if resolution is possible. Review abandoned Composer packages manually.

### Applying fixes to a live application

**Do not enable production remediation simply by changing the audit-only settings above.** Production requires an independently approved installation setup and acceptance.

For Composer, the [production remediation runbook](production-remediation.md) is mandatory reading before activation. Your maintainer must provide:

- Separate production opt-in and explicit audit, remediation and production remediation authorization; the worker rechecks authorization before changing dependencies.
- A dedicated non-root maintenance account with the actual configured UID, appropriate CLI PHP (POSIX and PCNTL) and trusted Composer. Application source and dependencies must remain unwritable by the web account, including through writable parent directories.
- A dedicated database or Redis remediation queue (`security-remediation`), persistent failed-job storage, a single attempt, a timeout of 1800 seconds and `retry_after` greater than 1900 seconds, plus shared persistent atomic cache and a protected deployment lock used by every cooperating writer.
- Private recovery directories, verified dependency backups, separate application/database/asset backups and a tested recovery procedure.
- An approved exact Composer plan, file-based Laravel maintenance mode, and an independent hold on traffic and competing writers, including queues, schedulers and deployments. Keep `APP_ENV=production` and `APP_DEBUG=false`; never change the application environment to bypass a restriction.
- An appropriate read-only health command, fresh advisory and platform checks, and verification of the served application and assets before reopening traffic. Keep holds and recovery evidence intact if the outcome is uncertain.

Run `php artisan security:doctor` under the configured maintenance account before approving production remediation. Review **Runtime dependency permissions and ownership** and correct any failure through the deployment process before submitting a fresh preview. See [permission inspection and correction](production-remediation.md#check-runtime-dependency-permissions) for the exact files and rules.

Only after these requirements and [installation acceptance](production-remediation.md#installation-acceptance) are satisfied may the application's approved maintenance procedure execute Composer remediation. Scheduled production execution consumes **previously approved** work in that maintenance window; it does not approve updates, manage downtime or reopen traffic automatically. Never configure an unconditional remediation cron job or ordinary web worker to perform these changes.

For npm, use the [reviewed lockfile proposal workflow](advanced/update-proposals.md). Your application builds and deploys the exact approved revision through its own normal protected release process, verifies the served assets, and retains the preceding complete release for recovery. There is no live npm mutation through the dashboard or Composer worker.

Keep experimental orchestration, isolated application test runner and manual rollback disabled for ordinary audit-only installations and follow the production runbook's separate restrictions for any approved mutation. For approved non-production Composer remediation, consult the [dedicated worker guide](web-dashboard.md#non-production-background-workflow). See [backup and recovery](backup-and-recovery.md) before enabling any mutation. A dependency snapshot is not a full application or database backup.

## Upgrade an existing installation

Follow these steps to upgrade an existing installation, including v1.0.0, v1.0.1, v1.0.2 or a pinned development candidate, to v1.0.3. Perform the upgrade in a backed-up development checkout, not directly on the live website.

### Step 1 — Check the installed version and prepare

```bash
composer show --locked simplydigital/laravel-security-auditor
```

Read the [changelog](../CHANGELOG.md) and [v1.0.3 release notes](RELEASE-v1.0.3.md). Freeze new approvals, pause relevant scheduled execution and settle active and outstanding work and recovery holds before upgrading. Preserve configuration, snapshots, queue state, verification and remediation history. If an operation is unresolved, keep its protective state and follow [backup and recovery](backup-and-recovery.md) before proceeding. For a verified pre-mutation permission stop recorded as running, use the [staged review](backup-and-recovery.md#review-from-a-staged-candidate) before installing the package or correcting the original dependency modes.

### Step 2 — Preview and install the approved version

If necessary, configure the trusted Composer repository as shown in installation Step 2. If repository access fails, follow [the public GitHub HTTPS troubleshooting procedure](#troubleshoot-github-repository-access-or-authentication-failures) before retrying.

For a pinned development candidate, keep the standard `security-auditor` repository entry. If you added a separate Composer repository solely for the candidate, remove that entry before previewing the stable upgrade. For example, if the temporary entry is named `auditor-preview`:

```bash
composer config --unset repositories.auditor-preview
```

If you used a different name for a temporary GitHub or local path repository, remove that entry instead. The following command replaces the temporary branch and commit constraint with the stable version. Preserve `--dev` in both commands if the package was listed under `require-dev`, or add `--update-no-dev` for an existing installation that excludes development dependencies. Preview the upgrade:

```bash
composer require 'simplydigital/laravel-security-auditor:1.0.3' --dry-run
```

Only when the proposed changes are accepted, install. First check the release-build umask and serving-account access model (see [prevent HTTP 500 after Composer installation or upgrade](#prevent-http-500-after-composer-installation-or-upgrade)); do not carry a private provisioning umask into package installation:

```bash
composer require 'simplydigital/laravel-security-auditor:1.0.3'
```

Review the lockfile diff before accepting the upgrade. The v1.0.3 migration widens remediation history diagnostics to nullable text. Apply it before enabling production remediation. Follow the [mandatory database migration checks in Step 3](#step-3--check-and-apply-database-migrations), even if audits and dry-run previews already work. Existing published configuration can be retained, with local settings preserved.

### Optional — Replace a previously published configuration

The Composer upgrade updates the package's bundled configuration but does not overwrite your application's existing `config/security-auditor.php`. Upgrading from v1.0.0 through v1.0.2 or a v1.0.3 candidate does not require replacing this file. Normally, keep your customized configuration and merge any new settings from the installed package manually.

If your configuration is outdated or you specifically want a fresh copy, follow these steps **after installing the new package and before Step 3**. This is a configuration replacement, not an uninstall. Work in your backed-up development checkout as a non-root account. Settle any outstanding operations first, keep mutation disabled and approvals paused, and stop application processes (including `composer run dev` and any workers or schedulers for this checkout) while you replace and review the configuration. Never delete recovery evidence or replace configuration during an active or unresolved operation.

**1. Move the old configuration to a private backup.**

From the application root, if an existing regular file is present, run the following commands in Bash:

```bash
(
    set -e
    [[ -f config/security-auditor.php && ! -L config/security-auditor.php ]]
    backup_dir=$(mktemp -d "$HOME/security-auditor-config.XXXXXXXX")
    mv -- config/security-auditor.php "$backup_dir/security-auditor.php"
    printf 'Old configuration saved in: %s\n' "$backup_dir"
)
```

If the old file does not exist, skip the move and proceed to publishing. If it is a symbolic link or the move fails, stop and ask your maintainer to review the layout. Keep the printed backup path. Do not store the old file in Laravel's `config/` directory or a public web directory, and do not share its contents.

**2. Publish the new configuration.**

```bash
php artisan vendor:publish --tag=security-auditor-config
ls -l config/security-auditor.php
```

This publishes the configuration from the newly installed package. There is no need to use `--force` because the old file has been moved. If publishing fails, stop and restore the previous file from the private backup before investigating.

**3. Compare the two files and restore your approved custom settings.**

Open the backed-up file and the new `config/security-auditor.php` in your editor side by side. Alternatively, replace `/path/to/printed-backup-directory` with the directory printed in Step 1 and compare privately:

```bash
diff -u /path/to/printed-backup-directory/security-auditor.php config/security-auditor.php
```

Differences are expected. Retain new keys and defaults while merging the settings appropriate to your installation. In particular, review:

- The `authorization` section: administrator IDs, kept as strings, and any existing application gates. The new file has empty ID lists by default.
- Web access, the dedicated maintenance UID, health command, queue connection and explicitly approved remediation settings.
- Trusted executables, account-specific cache paths and any other local overrides.

Keep your existing `.env` file and review the effective settings: values in it can enable features through the new defaults, and literal PHP values can override environment defaults. Keep mutation disabled until the normal separate activation review is complete. Never copy obsolete settings blindly or grant broader permissions to restore access.

**4. Refresh and verify.**

In the development checkout, run:

```bash
php -l config/security-auditor.php
php artisan config:clear
php artisan route:clear
php artisan security:doctor
```

Run each command only if the previous one succeeded. If the doctor reports missing database tables, check for pending migrations in Step 3 before activating any affected feature. Review the effective authorization and configuration before restarting processes. Verify dashboard access for the intended administrator and denial for guests and unauthorized users. For production, rebuild affected caches and restart idle processes according to the approved deployment procedure; keep mutation disabled until acceptance and separate approval are complete.

If the replacement is unsuccessful, keep application processes stopped. Restore the previous file using the actual path printed in Step 1, then refresh the caches again:

```bash
cp -p /path/to/printed-backup-directory/security-auditor.php config/security-auditor.php
php artisan config:clear
php artisan route:clear
```

Run the cache commands only if the copy succeeds. If the previous file is incompatible with the new package, use your backed-up application to roll back the upgrade. Keep the backup for future reference. Do not delete `.env`, database records, snapshots or recovery evidence to refresh configuration.

### Step 3 — Check and apply database migrations

> **Do not skip database migrations after upgrading.** A successful Composer installation, audit and dry-run preview does not establish that the remediation database schema is compatible. Run `php artisan migrate:status`, back up the intended database and apply reviewed pending migrations through the approved deployment procedure. Confirm that `Remediation history schema` reports `PASS` in `php artisan security:doctor` before activating production remediation. In v1.0.3, an incompatible history schema prevents production queue submission even if the approval button is visible: no new remediation record or queued job may appear. Do not start the worker, repeatedly submit the preview or restore an old operation to bypass this safeguard.

Composer installs the new package files, but it does not automatically apply the package's pending Laravel database migrations. The Auditor registers its bundled migrations with Laravel; there is no separate migration publishing step.

After the package upgrade (and any optional configuration replacement), check the database before enabling database-backed features or resuming remediation.

**1. Back up the database.** Keep a verified backup of the intended application database and preserve existing remediation history, queue records and recovery evidence. Confirm that the application connects to the intended development or test database. Keep approvals paused, mutation disabled and competing processes stopped.

**2. Check which migrations are pending.**

```bash
php artisan migrate:status
```

Review the entries marked `Pending`. For v1.0.3, look for `2026_12_24_000001_widen_security_auditor_remediation_message`. If an approved staged review already applied it, verify the migration is marked `Ran` and the doctor reports a compatible history schema. Older Auditor versions can lack tables for retention settings, backup verification and other operation records, or changes to existing tables. Even if your previous version was v1.0.0 or v1.0.1, migrations that were never applied may still be pending. If no migrations are pending, no database change is necessary: continue to Step 4.

**3. Apply the reviewed pending migrations.**

Once you have a database backup and have reviewed and approved all pending migrations, run in your development checkout:

```bash
php artisan migrate
```

This creates missing tables and applies schema changes defined by the pending migrations. It can also apply pending migrations from the host application and other packages, not just the Auditor. Do not proceed with unexpected or destructive migrations. Never use `migrate:fresh`, `migrate:refresh` or a database reset as an upgrade step; these can destroy existing records. The optional legacy orchestration retirement migration is outside the ordinary migration path and is not required for a normal upgrade.

**4. Verify the result.**

```bash
php artisan migrate:status
php artisan security:doctor
```

Confirm that the approved migrations are marked `Ran` and the database-backed checks for the features you use pass. For v1.0.3 production remediation, explicitly verify `Remediation history schema | PASS`; a recorded migration alone is not proof of a compatible schema. The `message` column of `security_auditor_remediations` must be nullable text. If it fails, verify the intended database and migration status instead of manually editing history or changing the schema outside the approved migration procedure. If a migration fails or the database state is uncertain, stop, keep remediation disabled and ask your maintainer to inspect the error and backup. Do not rerun blindly or reopen an application with unresolved migration failures.

For a production deployment, apply the approved schema changes through the application's normal backed-up migration and release procedure, with the appropriate maintenance and writer holds, before enabling the upgraded application or reactivating remediation.

### Step 4 — Verify and deploy normally

Run the application's own tests in isolation (verify the test database cannot be the production database) and check:

```bash
composer show --locked simplydigital/laravel-security-auditor
composer check-platform-reqs
php artisan security:doctor
php artisan security:audit --composer
```

For npm projects, also run `php artisan security:audit --npm`. If you use the web dashboard, reload it and run a fresh Composer preview before approving any dependency changes.

Do not deploy with unresolved failures. Review any advisory findings rather than treating them as successful remediation. Deploy through the application's usual release process with mutation activation disabled; refresh affected caches and restart idle workers with the updated dependencies. After package discovery and cache generation, repeat the [serving-account dependency and cache permission checks](#prevent-http-500-after-composer-installation-or-upgrade) and independent served-application smoke tests, even if the Auditor is CLI-only. Run the doctor under the intended audit identity and verify the deployed application before separately approving reactivation. On Apache2/PHP-FPM installations using separate web and maintenance caches, [rebuild and verify both caches](#step-8--maintain-the-two-caches-when-upgrading) as part of every release.

Keep this Auditor upgrade separate from dependency proposals prepared by the Auditor itself. For additional guidance, see [compatibility](compatibility.md) and [troubleshooting](troubleshooting.md).

## Uninstall safely

If you only used audit commands, removal is normally straightforward. If you enabled the dashboard, remediation, backup management or any automated workflow, your application maintainer should first confirm no protected operation or recovery obligation is outstanding.

### Step 1 — Stop new work and settle the queue

Freeze approvals and pause or remove Auditor-specific scheduled audits, remediation and retention tasks (including external timers). Keep the package, authorized review access and recovery configuration available while checking history and the dedicated queue.

Finish active protected operations or use the supported refusal and recovery procedure. Review queued, reserved and failed Auditor jobs, preserve their disposition records and ensure old jobs cannot be retried after removal. Stop the dedicated worker only once work has settled. Do not stop unrelated shared application workers or schedulers indiscriminately.

### Step 2 — Resolve recovery holds

Preserve locks, journals, pending markers and maintenance ownership, following [backup and recovery](backup-and-recovery.md). For a verified automatic production restore, use the [restore review procedure](production-remediation.md#failed-updates-and-recovery). If restoration is uncertain, retain the protective hold and postpone removal. An acknowledgement alone is not proof of recovery.

### Step 3 — Retain records and backups

Preserve audit output, remediation history, verification and approval records, operation evidence and dependency snapshots. Protect credentials and private paths. Confirm that authorized operators can access the retained records and that required backups verify. Also keep any separate application and database backups required by your retention policy.

### Step 4 — Remove the application integration and package

In a development checkout, after settling work and recovery:

1. Review and remove Auditor-specific schedule declarations, dedicated worker definitions, dashboard links and views, explicit service-provider references and package-specific authorization gates.
2. Remove the published `config/security-auditor.php` if present and unused package-specific `SECURITY_AUDITOR_*` entries from the existing environment configuration. Preserve shared application settings.
3. Clear or rebuild the affected configuration, route and view caches according to the normal application release procedure.
4. Remove the package using Composer:

   ```bash
   composer remove simplydigital/laravel-security-auditor
   ```

5. If the Composer repository entry added during installation served this package alone, you may remove it as well (only if that entry exists):

   ```bash
   composer config --unset repositories.security-auditor
   ```

Keep Livewire and all other dependencies still used by the host application. Review the Composer lockfile diff, check platform requirements, confirm the application boots and verify remaining schedules before deploying normally.

### Step 5 — Decide separately whether to remove stored data

Removing the Composer package does not delete the Auditor's database tables, migration records or filesystem backups. Retaining them preserves history and simplifies later review.

If your retention and reinstatement requirements allow permanent deletion, first export and verify the records. Have your maintainer explicitly review a separate database cleanup limited to the Auditor-owned tables and their corresponding migration records. Deleting those tables permanently removes stored remediation history, verification records, settings and any legacy orchestration state. Keep the table and migration history consistent for a possible reinstallation.

Never use broad migration rollback or database reset commands for uninstall, and never delete shared queue, cache or application tables. Review artifact retention separately and preserve all required recovery evidence.

## Need more help?

- [Troubleshooting](troubleshooting.md) — installation and audit problems
- [Artisan command reference](cli-reference.md) — commands and what they do
- [Environment configuration](environment.md) — executable paths, cache permissions and advanced settings
- [Web dashboard and dedicated worker](web-dashboard.md) — permissions and optional workers
- [Production application integration](production-applications.md) — production prerequisites and acceptance
- [Backup and recovery](backup-and-recovery.md) — protecting dependencies and recovery evidence
