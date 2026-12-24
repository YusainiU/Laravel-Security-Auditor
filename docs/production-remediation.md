# Production dependency remediation — step-by-step guide

This guide explains how to review, approve and safely install Composer security updates on a live Laravel application using Laravel Security Auditor v1.0.3.

A security audit identifies known vulnerabilities. A remediation preview shows proposed dependency changes without applying them. **Approving a preview queues the work; it does not install the updates.** An infrastructure administrator must execute the queued operation during an approved maintenance window.

Production auditing can be used without enabling remediation. npm updates follow a different process: see [Deploy a reviewed npm fix](#deploy-a-reviewed-npm-fix).

## Choose the right instructions

| What you want to do | Where to start |
| --- | --- |
| Check vulnerabilities without changing anything | [Audit and preview](#step-2--run-the-audit-and-review-the-preview) |
| Enable production remediation for the first time | [One-time configuration](#configure-and-activate-composer-remediation) |
| Approve and install a security fix | [Run an approved Composer update](#run-an-approved-composer-update) |
| Understand dashboard warnings | [Troubleshooting](#troubleshooting) |
| Recover from a failed update | [Failed updates and recovery](#failed-updates-and-recovery) |

### Who does what?

- **Application administrator:** signs in to the web dashboard, reviews vulnerabilities and the exact proposed updates, approves one intended operation and checks its history.
- **Infrastructure administrator (maintenance operator):** prepares the server, holds traffic and stops competing processes, runs the approved operation using the dedicated non-root maintenance account, verifies the live application and manages recovery.

One person may hold both roles if properly authorized. A Laravel administrator's user ID is not the same as a Linux maintenance account's UID. The browser must never have permission to modify the application code or installed dependencies.

### Quick start for an already configured installation

If your infrastructure administrator has completed the one-time setup and approved production activation:

1. **Administrator (browser):** [audit and preview](#step-2--run-the-audit-and-review-the-preview), review every proposed change, then [queue one approved operation](#step-3--approve-and-queue-one-change).
2. **Maintenance operator (server):** [prepare the maintenance window](#step-4--prepare-the-maintenance-window), including independent traffic and writer holds. Run only the [production execution command](#step-5--execute-the-approved-remediation) as the configured non-root account.
3. **Maintenance operator:** [check the result](#step-6--check-the-outcome-while-traffic-is-still-held), [verify and safely reopen](#step-7--verify-and-return-the-application-to-service), or [follow recovery](#failed-updates-and-recovery) if anything fails.

No routine maintenance worker needs to run for an audit or preview.

> **Testing on a new local Laravel installation?** A fresh development checkout may use `APP_ENV=local` and `APP_DEBUG=true`. The production remediation command will refuse a local environment. To rehearse the production workflow, first configure an isolated test instance with `APP_ENV=production`, `APP_DEBUG=false` and file-based maintenance, following [Step 6](#step-6--configure-and-approve-activation). Complete the approval and readiness checks before queueing work. Do not change the environment merely to bypass a refusal.

If any step fails or the outcome is uncertain, stop and keep the appropriate protective hold. Do not force an update, remove a lock, or repeat a failed operation blindly.

## Configure and activate Composer remediation

### Step 1 — Confirm that the installation is suitable

This is a one-time task for the application maintainer and infrastructure administrator.

- Install or upgrade to the approved Auditor release in a backed-up development checkout first, following the [installation and upgrade guide](installation-and-upgrade.md). Review the lockfile and pending migrations and deploy through the normal approved release process. The v1.0.0 to v1.0.1 upgrade adds no Auditor migration and does not require republishing configuration. New installations still need the applicable reviewed migrations.
- Use a physical checkout with canonical local storage, the supported default vendor layout and recovery storage suitable for atomic renames. Immutable releases, symlinked current releases or shared symlinked storage should use the application's ordinary reviewed release workflow instead. See [production application integration](production-applications.md).
- Have a tested application, database, configuration, frontend asset and recovery backup procedure. The Auditor's dependency snapshot is NOT a full application or database backup.
- Rehearse the workflow on an isolated equivalent using synthetic data and no live credentials or access to production services.

Keep production mutation disabled until the owner has approved activation and [installation acceptance](#installation-acceptance) is satisfied. Preserve existing settings, database records, backups and operation history.

### Step 2 — Authorize the application administrator

Enable the web dashboard as described in the [installation guide](installation-and-upgrade.md#optional-enable-the-web-dashboard). If configuration has not already been published, publish it once in the development checkout:

```bash
php artisan vendor:publish --tag=security-auditor-config
```

Do not overwrite an existing customized configuration; merge required keys instead.

For an application using Laravel's default session-based web guard, open the existing `config/security-auditor.php` and update its authorization section. Example for a trusted administrator with Laravel user ID 42:

```php
'authorization' => [
    'run-security-audit' => ['42'],
    'run-security-remediation' => ['42'],
    'run-production-security-remediation' => ['42'],
    'run-security-rollback' => [],
    'run-production-security-rollback' => [],
],
```

Replace `42` with the actual administrator ID; keep the quotes. The Auditor compares IDs as strings, so `[42]` is not equivalent to `['42']`.

Do not grant these permissions to every logged-in user. Use the application's own Laravel gates when role, disabled-account, tenant, guard or other authorization policies are required. Existing gates take precedence over these example ID lists. The worker reloads and reauthorizes the approving identity before changing dependencies; use current authoritative permission data, not stale role caches or replicas. Remove IDs before disabling or reassigning accounts.

Keep manual rollback disabled and both rollback abilities empty unless a separately approved production rollback workflow provides secure preview access to private backups and both rollback permissions. See [dashboard authorization](web-dashboard.md#configure-administrator-access).

### Step 3 — Identify the maintenance account

The infrastructure administrator must select a dedicated non-root maintenance account that owns and can manage the application checkout, Composer manifests and installed dependencies. The web account must not be able to write or replace source, vendor, trusted executables, deployment lock or recovery evidence, including through writable parent directories or shared groups. Do not use root, broad ownership changes or world-writable permissions to solve a configuration error.

Log in as the intended maintenance account, then navigate to the actual Laravel application root (the directory containing `artisan` and `composer.json`). The commands below are run from that directory unless otherwise stated.

```bash
pwd
whoami
id -u
php -v
php -m
composer --version
```

Record the numeric UID returned by `id -u`. It is used in Step 6. CLI PHP must have POSIX and PCNTL, and Composer must be a maintained version with current security fixes. Confirm executable paths and directory permissions for the intended web and maintenance identities. Do not assume the administrator's login ID or another server's UID is correct.

### Step 4 — Set up a dedicated queue and shared cache

The remediation queue must use a Laravel database or Redis connection. The queue name is `security-remediation`, the worker timeout is 1800 seconds, and the connection's `retry_after` must be greater than 1900 seconds. The production command runs at most one job with one attempt.

If the application already uses a normal database queue, preserve its existing settings. For example, add this separate entry inside the existing `'connections'` array in `config/queue.php`:

```php
'security-remediation' => [
    'driver' => 'database',
    'connection' => env('DB_QUEUE_CONNECTION'),
    'table' => env('DB_QUEUE_TABLE', 'jobs'),
    'queue' => 'security-remediation',
    'retry_after' => 2100,
    'after_commit' => false,
],
```

This example reuses the configured queue database/table but isolates the queue name and retry interval. Use the actual database connection and jobs table; confirm that no other worker listens to this queue. A Redis installation should use its own approved equivalent named connection. You do not need a new database simply to add a named connection.

Configure `SECURITY_AUDITOR_QUEUE_CONNECTION=security-remediation` to match the example entry (or use your actual dedicated connection name). Provide persistent failed-job storage, for example `QUEUE_FAILED_DRIVER=database-uuids` with the compatible failed-jobs table. Review, back up and apply any required queue, cache and Auditor migrations through the normal release process.

The dashboard and maintenance account must share the same persistent atomic-lock cache, cache namespace and queue. Database, Redis, file or Memcached cache can satisfy the configuration check; it must actually be shared, accessible and persistent for both identities. A file cache is suitable only if both identities can safely access the same local cache/locks. Never use the array cache or separate unrelated lock namespaces for production remediation.

### Step 5 — Prepare storage, the deployment lock and health checks

Ask the infrastructure administrator to provision the worker's private directories (mode 0700) and a stable deployment lock. The parent directories must be protected from replacement by the web identity. Keep the recovery workspace and dependency tree on a compatible local filesystem so supported recovery can rename components atomically. Keep the existing lock if present; all cooperating deployment tools must use the same lock inode during mutation, verification and recovery.

For a new installation only, after confirming that the parent is safe and all writers are stopped, run as the intended maintenance account:

```bash
root=storage/app/security-auditor
install -d -m 0700 "$root"/composer "$root"/composer-cache "$root"/backups "$root"/live-recovery
(umask 077; set -C; : > "$root/deployment.lock")
```

These are example default worker paths; do not rerun against an existing lock, replace or truncate it. The web identity must have its own owner-only Composer home and cache, not access to the worker's private credentials, backups or recovery journal. Provide separate private npm caches where needed too.

Configure the actual absolute paths using `SECURITY_AUDITOR_COMPOSER_HOME`, `SECURITY_AUDITOR_COMPOSER_CACHE_DIR` and, if applicable, `SECURITY_AUDITOR_NPM_CACHE`. Set a trusted absolute Composer executable path when automatic discovery differs between accounts. Cached Laravel configuration must use separate protected cache files or identity-specific defaults where needed, while both identities retain the same queue and cache namespace. Supply dedicated least-privilege repository credentials only if required, and provision independently verified Composer public verification keys. Never share personal tokens, make auth.json public or copy credentials into the project.

Select a trusted read-only application health command. The built-in `security-health:database` verifies application boot and a query on the default write-side database connection. Use an existing or custom `security-health:<name>` command that returns nonzero on failure if the application has additional critical requirements. It must work during file maintenance. The worker runs the health check before installation, after installation and after an automatic restore; it also checks platform requirements, installed Composer identities and advisory data. The operator must separately check the served runtime and frontend assets.

See [environment configuration](environment.md) and [backup and recovery](backup-and-recovery.md) for storage and lock details.

### Step 6 — Configure and approve activation

Only after reviewing the setup and receiving separate owner approval for production mutation, merge the following into the existing environment configuration. Do not replace the whole .env file or duplicate settings. Replace the example UID, queue and health command with values verified in Steps 3–5.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_MAINTENANCE_DRIVER=file
SECURITY_AUDITOR_WEB_ENABLED=true
SECURITY_AUDITOR_REMEDIATION_ENABLED=true
SECURITY_AUDITOR_ALLOW_PRODUCTION_REMEDIATION=true
SECURITY_AUDITOR_PRODUCTION_WORKER_UID=1001
SECURITY_AUDITOR_PRODUCTION_HEALTH_COMMAND=security-health:database
SECURITY_AUDITOR_PRODUCTION_SCHEDULED=false
SECURITY_AUDITOR_QUEUE_CONNECTION=security-remediation
SECURITY_AUDITOR_ORCHESTRATION_ENABLED=false
SECURITY_AUDITOR_ROLLBACK_ENABLED=false
SECURITY_AUDITOR_TEST_ENABLED=false
SECURITY_AUDITOR_TEST_ISOLATED_HOST=false
```

The number 1001 is an example, NOT a universal setting. Keep `APP_ENV=production`; never change the environment to bypass a restriction. Leave experimental orchestration, isolated tests and automatic scheduling disabled for the ordinary manual workflow. Literal PHP configuration values in the published configuration override environment defaults.

Refresh affected configuration, routes and package discovery through the normal protected deployment procedure before verifying the dashboard. If the dashboard returns HTTP 404 and `php artisan route:list --name=security-auditor` returns no routes, first confirm the package and Livewire 4 are installed, `SECURITY_AUDITOR_WEB_ENABLED=true` is present once in `.env`, and the published configuration does not override `web_enabled` to false. The routes are conditional on the effective dashboard setting and Livewire availability. A stale configuration or route cache can keep them unregistered even after the `.env` setting changes.

**Dashboard route refresh (production):** From the application root, run as the configured non-root maintenance account during the approved release window, with cache parents protected and the required traffic and writer holds in place. Do not perform this refresh during active remediation or unresolved recovery. For the usual config-cached installation, run:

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

The route list should contain `security-auditor`, `security-auditor/history` and `security-auditor/backups`. If it does not, stop and investigate package discovery, Livewire and the effective dashboard setting. Do not manually register routes or weaken authorization. This sequence does not clear shared Laravel application cache/locks.

For Apache2/PHP-FPM installations with separate maintenance and web configuration caches, also [rebuild and verify the web cache](installation-and-upgrade.md#step-5--build-separate-laravel-configuration-caches) and refresh the affected PHP runtime. Use the actual configured `APP_CONFIG_CACHE` path for each identity. If the deployment uses route caching, rebuild it through the normal release procedure after verifying both configurations. Refresh idle long-lived processes, verify the actual browser URL and administrator access, and confirm effective settings under both identities. Do not start a production remediation worker at this point.

As the intended maintenance account, run these commands one at a time:

```bash
php artisan env
php artisan security:doctor
php artisan security-health:database
php artisan security:deployment-lock --check-admission
php artisan security:audit --composer
```

If your application uses a custom health command, run that instead. For npm applications, also run:

```bash
php artisan security:audit --npm
```

Before approving remediation, confirm that `php artisan env` reports `production` and that the doctor's **Production debug disabled** check passes. Check the effective configuration under both identities as described above; stale configuration caches can otherwise hide `.env` changes.

Doctor exit code 0 means no failed checks, not necessarily that every prerequisite is satisfied. Resolve failures and relevant warnings, establish safe worker permissions independently, and verify the application login, served release and access restrictions. An audit exits 0 for clean/not applicable, 1 for findings and 2 for incomplete. Findings are a reason to review a proposed fix; an incomplete audit is not a clean result.

The deployment-admission check is for the normal state **before** submitting work or entering maintenance. It is a point-in-time check, not a retained lock; a pending operation or maintenance can properly block it. Do not use it as a requirement to be clear after queueing an approved operation.

Complete [installation acceptance](#installation-acceptance) before the first real operation.

As part of that review, check [dependency snapshot compatibility](#check-dependency-snapshot-compatibility) and [runtime dependency permissions](#check-runtime-dependency-permissions) as the maintenance account.

## Check dependency snapshot compatibility

Run `php artisan security:doctor` as the configured maintenance account before approving remediation. The **Dependency snapshot preflight** reads installed dependencies and local package metadata and checks free space on the private backup filesystem. It creates no backup or recovery records. For a dedicated check under the shared deployment lock, run `php artisan security:backup-check`. Run these checks while dependency files are stable, and review the reported failure category before proceeding.

Composer can symlink local path packages even when the repository omits `options.symlink`. A supported link points to a declared package beneath the application's `packages/` directory and matches a concrete relative path entry in `composer.lock`. Repository entries can use literal paths or `*` and `?` within path segments. A leading `./` and redundant separators are supported. Keep package targets and their ancestors free of other links. Links to external directories, mirrored packages installed as links, traversal in repository or lock paths, and symlinks inside package contents are unsupported. Other glob forms and environment-variable expansion are outside the snapshot format.

## Check runtime dependency permissions

On a production-configured installation, run `php artisan security:doctor` as the configured non-root maintenance account. **Runtime dependency permissions and ownership** uses the production worker's checks for `composer.json`, `composer.lock`, `vendor/`, and the source trees of verified Composer path packages. These entries must belong to the maintenance account, share a filesystem with the recovery workspace, and permit neither group nor other writes. Regular dependency files must have one hard link. The check creates no backup and changes no permissions.

Inspect the affected paths privately. Replace the example linked source below with each package source identified in the app's Composer path repositories. Omit it for an installation without linked packages.

```sh
id -u
stat -c 'mode=%a uid=%u device=%d links=%h %n' -- \
    composer.json composer.lock vendor packages/YourLinkedPackage \
    storage/app/security-auditor/live-recovery
find -P composer.json composer.lock vendor packages/YourLinkedPackage -xdev \
    \( -type d -o -type f \) -perm /022 -print
find -P composer.json composer.lock vendor packages/YourLinkedPackage -xdev \
    \( -type d -o -type f \) ! -uid "$(id -u)" -print
find -P composer.json composer.lock vendor packages/YourLinkedPackage -xdev \
    -type f -links +1 -print
```

If the mode is the only problem, have the maintenance account or deployment owner remove the write bits on each reviewed file or directory while competing writers are held. For example, run `chmod go-w -- path/to/reviewed-entry` after replacing the example path. Keep the web account's intended read and directory traverse access. For ownership, mount, or hard link problems, correct the deployment layout or reinstall the affected dependency files through the approved deployment process. Keep the shared deployment lock and recovery evidence intact. Re-run `security:doctor` after correction.

## Run an approved Composer update

Follow this section each time an administrator wants to apply Composer security fixes. Agree the maintenance and recovery plan first; approve while the dashboard is accessible, then execute offline under an independent traffic and writer hold.

### Step 1 — Agree on the maintenance window and recovery plan

**Application and infrastructure administrators:**

- Agree on the operation, downtime, maintenance owner, independent traffic hold, health checks and recovery plan. Confirm the approved deployment revision, backups and sufficient free space.
- Ensure the dedicated remediation consumer and scheduled execution are stopped, no other worker consumes `security-remediation`, and there are no outstanding queued, reserved, running or unresolved recovery operations. Do not bypass a legacy orchestration hold.
- Freeze other releases and competing dependency changes. Run the doctor and deployment admission check above as the maintenance account before queue submission. Review the snapshot and runtime permission results and investigate any refusal or failed check.
- Confirm the protected application/database backup and matching assets. In an agreed backup window, with competing writers stopped, the maintenance account can inspect and create a separate dependency recovery point:

```bash
php artisan security:backup-check
php artisan security:backup-create
php artisan security:backup-verify BACKUP_ID
```

Replace `BACKUP_ID` with the ID printed by the create command. A failed or partial snapshot cannot be used as a verified backup. Resume authorized dashboard access under the agreed procedure for approval if the backup window interrupted it. The execution worker will also create and verify its own pre-update snapshot. Preserve both the recovery evidence and independent backups.

### Step 2 — Run the audit and review the preview

**Application administrator (in the browser):**

1. Log in to your Laravel application as an authorized administrator.
2. Open its Security Auditor dashboard by appending `/security-auditor` to its normal base URL (keep any existing application subpath).
3. Run the **Composer security audit**.
4. Read the vulnerability findings and affected package versions. If the audit reports incomplete results, stop and investigate rather than treating the application as clean.
5. Click **Remediate Composer vulnerabilities — preview** in the Remediation section.
6. Wait for **Dry-run completed.** Review every displayed package operation, including dependent packages, version changes, new installs, downgrades and removals. Consult the application maintainer if any changes are unexpected. If no complete plan is shown, do not approve anything.
7. Confirm the proposed plan with the infrastructure administrator. Preview is bound to the approving user, Composer inputs, audited scope and exact resolution plan; it expires after five minutes. Run a fresh preview if required.

A dry run does not install updates. For terminal-only diagnostics use `php artisan security:fix --composer`, not an apply option. See [troubleshooting](#troubleshooting) if the web preview fails.

### Step 3 — Approve and queue one change

**Application administrator (in the browser):**

1. Confirm that the infrastructure administrator has verified the effective production environment (`APP_ENV=production`), disabled debug (`APP_DEBUG=false`) and completed the readiness checks. When the plan and maintenance window are agreed, click **Queue approved Composer remediation**.
2. Read the confirmation and approve only that reviewed operation.
3. Record the operation ID or find the new entry in Remediation History (`/security-auditor/history` relative to the application's base URL).
4. Confirm the operation is queued and tell the maintenance operator which operation was approved.

The queue is a waiting list. No update has been installed yet. The production worker processes at most one approved operation. If the button is missing or the queue submission fails, review permissions, readiness/configuration and history; never repeatedly submit or manually dispatch jobs. If a preview expired or the inputs changed, audit and preview again.

Submit while authorized dashboard access is available, before normal Laravel maintenance blocks browser requests. Do not grant a maintenance bypass or weaken access controls to queue a job. No dedicated worker or scheduled remediation should be running during this step.

### Step 4 — Prepare the maintenance window

**Infrastructure administrator (on the host):**

1. Hold incoming traffic using the host's independently controlled maintenance mechanism (for example the existing load balancer or reverse-proxy maintenance procedure). Drain active requests and pause all competing writers, including web processes, ordinary queue jobs, scheduler tasks, release deployments and other hosts sharing the workload. Keep the hold throughout verification or recovery. The exact service commands depend on the host; use the application's established maintenance runbook.

   **Local rehearsal using `composer run dev`:** In the terminal for this application, press Ctrl+C to stop the development session before running `php artisan down`. Confirm that its child processes (including the HTTP server, ordinary queue listener or worker, and Vite dev server, if present) have stopped. Stop any other competing writers too. Do not start a separate Auditor worker; Step 5 starts the dedicated consumer itself. Restart the development session only after the checks and safe reopening in Step 7.

2. Confirm the selected operation is the only queued remediation and there is no unresolved history or recovery evidence. If the queue does not match approved history, stop for review. No other worker may consume this queue.
3. Log in as the configured non-root maintenance account and confirm `pwd`, `whoami` and `id -u`. Do not run Composer or the worker as root.
4. Ensure the application is not already in another operator's maintenance session. Create your own file-based maintenance state once (do not replace it during execution):

```bash
php artisan down
```

Laravel maintenance mode alone does not terminate existing requests, queues, scheduled tasks or other processes. Confirm the independent hold and stopped writers before continuing. If you cannot confirm this, do not run the execution command.

### Step 5 — Execute the approved remediation

**Infrastructure administrator (same account and application directory):**

Now run the supported production execution command:

```bash
php artisan security:remediation-work --confirm-quiesced
```

Wait for the command to finish. If using Bash, immediately record its exit code:

```bash
echo $?
```

`--confirm-quiesced` is an explicit confirmation of the conditions in Step 4, not a command that automatically stops traffic or writers. The production command checks the account, opt-in, unchanged file maintenance identity, permissions, queue/history and recovery state. It processes at most one job under the package's shared locking and recovery safeguards. Let it acquire the deployment lock itself; keep the external writer hold in place and do not start another worker or hold a conflicting copy of the lock.

**Do not use `queue:work` directly, an ordinary permanent queue worker, `security:fix --apply` or unconditional cron for production remediation.** Do not change the application environment or remove locks to overcome a refusal.

The worker rechecks authorization and the approved plan, creates and verifies a dependency snapshot, installs the reviewed updates, then checks package identities, platform requirements, fresh Composer audit and application health. A failed mutation triggers the verified recovery workflow when safe.

Record the operation ID, backup ID (if created), terminal result and history. An exit code of 0 alone is not proof that a security fix was installed.

### Step 6 — Check the outcome while traffic is still held

| Result | What to do |
| --- | --- |
| `completed` | Confirm the expected package changes and all verification checks in Step 7. |
| `no_action` or no approved operation queued | Nothing was installed; establish why and independently verify the current state before deciding whether to reopen. |
| `refused`, `busy`, `stopped` or `dispatch_failed` | Do not blindly retry. Inspect history, queue, locks, backup and application state. Establish whether any changes or recovery obligations remain. |
| `running` after an interruption, `interrupted`, `recovery_failed`, `recovered` or uncertain/missing result | Keep traffic held and follow [Failed updates and recovery](#failed-updates-and-recovery). |

A dashboard message, cached worker response or a free deployment lock is not proof that the application is safe.

### Step 7 — Verify and return the application to service

**Infrastructure administrator:**

For a successful update, keep public traffic and competing writers held. Review the recorded operation and backup; check the actual Composer lockfile and installed versions against the approved plan. Run:

```bash
php artisan security-health:database
composer check-platform-reqs
php artisan security:audit --composer
```

Use the configured custom health command if applicable. Use the appropriate trusted Composer executable; for a no-dev installation add `--no-dev` to `composer check-platform-reqs`. Confirm successful health/platform checks and a fresh clean Composer audit for a completed update. An incomplete audit or remaining findings need investigation. Verify any relevant npm lockfile and assets separately.

Rebuild affected Laravel caches and restart/reload PHP and application runtime processes using the host's normal release procedure, without allowing competing writes or public traffic prematurely. Verify the expected running revision, HTTPS health/login and application functionality, and served frontend assets using a restricted route while traffic remains held. If verification requires lifting Laravel maintenance mode, retain the independent traffic hold while doing so.

Only the maintenance owner may remove the maintenance state it created, and only after successful verification and confirmed ownership:

```bash
php artisan up
```

Complete restricted checks if needed, confirm there is no unresolved remediation or recovery hold, then restore normal traffic, queues, schedulers and the usual deployment workflow in the approved order. Do not reopen on a failed or uncertain check. Record the outcome, retain verified backups and preserve history. Send the administrator the result and integrate successful reviewed lockfile changes into source control through the normal release process so subsequent deployments retain the fix.

**Application administrator:** review Remediation History, confirm the final audit and record completion. A successful audit is not a guarantee that the entire application is secure.

### Scheduled execution

Manual execution is the recommended starting point. If the host already has an independently approved maintenance routine that can keep traffic and writers stopped through verification and recovery, enable `SECURITY_AUDITOR_PRODUCTION_SCHEDULED=true`. In that routine, as the same maintenance account after the independent hold and file maintenance are established, run:

```bash
php artisan security:remediation-work --scheduled --confirm-quiesced
```

This consumes previously approved work only. The Auditor does not generate approvals, establish downtime or reopen traffic on a schedule. Follow the same verification and recovery procedure. Do not put this command on an unconditional cron job or an ordinary web queue worker.

## Troubleshooting

| Message or check | What it means and what to do |
| --- | --- |
| Dashboard HTTP 404 / no Auditor routes in `route:list` | Verify Livewire, the effective web-enabled setting and cached routes. Follow the [configuration, route and package discovery refresh](#step-6--configure-and-approve-activation), including any separate PHP-FPM web configuration cache. If CLI routes exist but the browser still returns 404, check the actual application base URL/subpath and web cache selection. |
| Queue or shared cache configuration requires administrator attention | Check the actual named connection, database/Redis driver, `retry_after` above 1900, and shared persistent cache. Run `php artisan security:doctor`. |
| Production worker identity FAIL | Run `id -u` as the intended non-root maintenance account and compare with the configured UID. Correct only the verified account; do not bypass permissions. |
| No recent worker verification is available | Historical worker evidence is absent, not necessarily a preview failure. It is normal when the production consumer is intentionally stopped. A worker readiness result expires after five minutes and does not establish safe maintenance. Do not start an ordinary worker or submit diagnostic queue jobs simply to clear this warning in production. |
| File maintenance mode WARNING | Expected before execution when the dashboard is accessible; create operator-owned file maintenance as part of Step 4, not to run previews. |
| Composer dry-run failed / repository access or authentication failed | Compare the web and terminal executable, UID and private Composer home/cache. Run `php artisan security:composer-doctor` or `php artisan security:composer-repository laravel/framework` (replace with an actually locked package). These diagnostics do not install dependencies; a cache hit does not prove fresh authentication. Review private logs, not public credentials. |
| No Composer lockfile changes proposed / plan unavailable | Review advisories and the reason. Do not approve an empty or unreviewable plan; do not disable platform or advisory checks. |
| Cannot approve / 403 / expired preview | Check restrictive Laravel gates or quoted administrator IDs, config cache, production opt-in and current preview. Run a fresh preview; do not weaken authorization. |
| Production execution unavailable | Keep the hold. Check `php artisan env` (must report `production`) and `php artisan security:doctor` (including disabled debug). Verify the intended UID, maintenance ownership, shared cache, queue/history, health command, permissions and recovery state. A local environment is refused even if a preview or queue submission worked. Inspect any existing queued approval before further action; do not change the environment to bypass a refusal or force a retry. |

See [troubleshooting](troubleshooting.md) and the [CLI reference](cli-reference.md). Do not publish raw solver output, authentication file contents or private paths unnecessarily.

## Failed updates and recovery

A remediation that stops before mutation is terminal. Read the failure category in operation history, retain any verified backup, correct the reported issue, and submit a fresh dashboard preview and approval before starting another operation.

A failed install, platform check, fresh audit or application check triggers verified snapshot restoration when the maintenance state and lock remain valid. The operator remains responsible for traffic and recovery. Keep the original maintenance state, independent traffic hold, deployment coordination and stopped writers. Preserve logs, history, original files, backup ID, pending marker and recovery journal.

### If automatic recovery reports a verified restored baseline

Under the intended maintenance account, review the operation history and matching evidence:

```bash
php artisan security:backup-verify BACKUP_ID
php artisan security-health:database
php artisan security:audit --composer
```

Replace the backup ID with the actual recorded ID and use your configured health command if different. A restored baseline can still contain the original advisory findings. Record them; never report the unsuccessful remediation as fixed.

When history reports `recovered`, the automatic restoration has passed the application verification and still holds admission. With the original maintenance state and writers paused, acknowledge the verified automatic production restore using the actual operation ID:

```bash
php artisan security:recovery-reconcile OPERATION_ID --acknowledge-restored --confirm-quiesced
```

This requires matching verified restore evidence, an empty remediation queue and a fresh application health pass. It records the reviewing UID and result, retains the backup and transaction plan, and changes history to `reconciled`. Acknowledgement alone is not proof that the served site is healthy.

Recheck the served HTTPS application, runtime and matching assets while the independent traffic hold remains active. Only the maintenance owner may reopen after all recovery checks pass and the remaining advisory risk is appropriately reviewed.

### If recovery is interrupted, fails or is uncertain

Do not run more remediation jobs, remove pending markers, forcibly release locks, delete backups, retry failed jobs blindly, switch workflow modes or reopen traffic. Keep all evidence and contact the infrastructure administrator.

If Artisan cannot boot or in-place recovery is uncertain, use the application's independently protected last known-good complete release and its matching built assets. Restore the exact approved baseline through the normal deployment mechanism under the shared deployment lock. Preserve the interrupted release, private snapshot and pending recovery evidence. Verify restored runtime, HTTPS, assets and database compatibility before reopening. Interrupted in-place operations require operator reconciliation before further in-place updates. See [backup and recovery](backup-and-recovery.md).

## Deploy a reviewed npm fix

The web dashboard and Composer worker do not install npm fixes. Use the [CI proposal workflow](advanced/update-proposals.md) to prepare an exact lockfile-only candidate from the deployed revision, review its changes and approve that exact revision through the application's protected deployment workflow. In a protected build job, use the committed lockfiles and run isolated tests and the trusted build. For an npm application with a build script, the steps can include:

```bash
npm ci --ignore-scripts
npm audit --package-lock-only --ignore-scripts
npm run build
```

Review remaining findings and build output. Use the established release process under the protected deployment lock. Retain the previous complete release including matching frontend assets and npm lockfile; verify health, exact served revision and assets before opening traffic. On failure restore the previous complete release. npm resolution is preview-only in the dashboard; reviewed lockfile changes and actual asset installation/build/deployment belong to the protected CI/release workflow. There is no live npm mutation through the dashboard or Composer worker.

## Installation acceptance

Before separately authorizing production mutation, record this checklist for the intended installation:

- [ ] Approved version and deployed application revision recorded; isolated rehearsal completed with synthetic data and no live credentials/services.
- [ ] Authorized administrator access and guest/ordinary-user denial tested; current authoritative gates and separate production opt-in reviewed.
- [ ] Dedicated non-root maintenance identity and trusted executable paths verified; effective write/replacement permissions tested for both web and maintenance identities (including parent directories).
- [ ] Private Composer/cache directories, backup/recovery storage and stable shared deployment lock verified; cooperating deployment tools use the same lock. Multi-host installations have independent coordination.
- [ ] Dedicated named database/Redis queue, timeout, retry interval, persistent failed jobs, shared persistent atomic cache and scheduler/worker isolation verified.
- [ ] Doctor and suitable health command checked under the intended identities; baseline dependency inventory and backup compatibility verified.
- [ ] Verified dependency recovery point and separate protected application/database/configuration/asset backups retained; restoration and interrupted recovery rehearsed.
- [ ] Maintenance ownership, independent traffic/writer hold, execution procedure and restricted runtime/HTTPS/asset checks agreed.
- [ ] Safe service reopening, history, evidence retention and owner approval recorded; previous recovery evidence preserved.

If any requirement cannot be met, keep production mutation disabled and use reviewed dependency changes through the application's ordinary deployment process instead. See [production application integration](production-applications.md) for rollout and verification examples.

## v1.0.3 history and permission checks

Before enabling the worker, apply the reviewed history migration and run `security:doctor` as the maintenance identity. Review both **Remediation history schema** and **Unresolved remediation history**. The worker confirms a terminal row on the writer database. Treat a nonzero worker-command exit or unverified terminal result as requiring investigation.

Use the [inventory-based permission inspection and correction procedure](installation-and-upgrade.md#script--inspect-and-correct-runtime-dependency-permissions) to review unsafe runtime modes, such as directory mode `2775`, executable mode `775` and regular-file mode `664`. Confirm the exact affected paths and intended owners first. Removing group and other write bits from those reviewed examples leaves `2755`, `755` and `644` respectively. Keep intentional read/traverse or more restrictive modes and diagnose owner, cross-device and hard-link failures separately. When an operation is still marked `running`, [verify and acknowledge the original pre-mutation stop](backup-and-recovery.md#review-a-verified-pre-mutation-permission-stop) before changing the inventoried modes.

The installation owner should verify these items before reopening traffic:

- [ ] The backed-up migration is recorded as applied and the doctor accepts the history schema.
- [ ] The dedicated queue, cache and deployment lock agree across the intended accounts. The worker uses the configured non-root UID and the application owner has approved activation.
- [ ] The web account can read the Composer inputs and traverse required directories. It cannot write application source or dependencies.
- [ ] There is no unresolved operation, pending marker, failed-job replay or conflicting writer. Any historical permission stop is recorded as `stopped` with its original backup and review entry.
- [ ] Both account-specific configuration caches and affected routes are refreshed. Audit, remediation and rollback access are verified separately.
- [ ] The maintenance health command and independent served-application checks pass. Maintenance is released by the owner under the existing ownership procedure.
