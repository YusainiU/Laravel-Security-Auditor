# Production dependency remediation

Production auditing works with the default CLI configuration. Composer remediation requires a separate opt-in, explicit administrator authorization, and a dedicated execution account in an operator-controlled maintenance window. npm remediation uses a reviewed lockfile and the application's normal build and deployment workflow.

## Configure and activate Composer remediation

1. Update the Auditor in a development checkout of the application. Select the approved Auditor version, review the Composer lock diff and any pending package migrations, and deploy through the application's normal release process. Preserve configuration, database data, dependency backups and operation history. This feature adds no package migration.
2. Authorize `run-security-audit`, `run-security-remediation`, and `run-production-security-remediation` using the [configured IDs or existing Laravel gates](web-dashboard.md). The jobs reload the approving identity and check its current permissions before changing files. For hosts with replicas or cached roles, make those authorization checks consult current authoritative state. Leave manual rollback disabled unless the installation has a secure path to preview a private backup and explicitly grants both rollback abilities.
3. Use CLI PHP with POSIX and PCNTL and a maintained Composer release with current security fixes. Select a non-root maintenance account that owns the deployment, Composer manifests, and dependency tree. Keep those files unwritable by the web account, including replacement through writable parents. Use a dedicated Laravel database or Redis queue on `security-remediation`, with `retry_after` greater than 1900 seconds. For a dedicated connection, add a named entry to the host's `config/queue.php`, set its retry interval and use that name in `SECURITY_AUDITOR_QUEUE_CONNECTION`. Configure a shared persistent cache for the preview, submission and execution locks. Protect and share the same deployment lock with every deployment tool touching the installation.
4. Select the read-only Artisan check `security-health:database` to verify application boot and a query on Laravel's default write-side database connection. For installations with additional critical prerequisites, select an existing or custom `security-health:<name>` command that checks them and returns a nonzero exit on failure. The worker runs the selected check in a fresh PHP process before install, after install and after automatic restore while file maintenance stays active. It also checks platform requirements, installed Composer identities and a fresh advisory audit. Verify the served runtime and any frontend assets during installation acceptance.
5. Provision the private worker directories with mode 0700 under `storage/app/security-auditor`. Use the existing shared parent and existing lock when available. On a new installation only, create the lock while all writers are stopped. Use a local filesystem shared with the dependency tree so backup recovery can rename components atomically.

   ```sh
   root=storage/app/security-auditor
   install -d -m 0700 "$root"/composer "$root"/composer-cache "$root"/backups "$root"/live-recovery
   (umask 077; set -C; : > "$root/deployment.lock")
   ```

   Configure a private Composer home and cache for each identity. When using Laravel's cached configuration, give PHP-FPM and the maintenance service separate protected configuration cache files or use identity-specific defaults in the host configuration. Both identities must use the same queue and cache namespace. Keep the deployment lock and recovery workspace under deployment-owned parent directories. Give the web process write access only to the runtime directories it needs. Use `id -u` under the maintenance account to obtain the UID.

6. After the release and activation are approved, merge these settings into the production configuration. Keep `APP_ENV=production`. The UID, queue and health command below are examples. Set their actual values.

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
   SECURITY_AUDITOR_QUEUE_CONNECTION=database
   SECURITY_AUDITOR_ORCHESTRATION_ENABLED=false
   SECURITY_AUDITOR_ROLLBACK_ENABLED=false
   SECURITY_AUDITOR_TEST_ENABLED=false
   SECURITY_AUDITOR_TEST_ISOLATED_HOST=false
   ```

   Merge new keys into any published `config/security-auditor.php`. Rebuild cached configuration through the regular deployment procedure and verify the effective settings as the maintenance account.

   ```sh
   php artisan config:cache
   php artisan security:doctor
   php artisan security-health:database
   php artisan security:audit --composer
   php artisan security:audit --npm
   ```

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

1. In the dashboard, run a fresh Composer preview, review the exact package changes and choose **Queue approved Composer remediation**. The preview is bound to the approving user, manifest fingerprint, audited package scope, and resolver plan.
2. Use the application's maintenance procedure to hold traffic and stop competing requests, queues, schedulers and deployments. As the maintenance account, create your own file maintenance state and execute the approved operation.

   ```sh
   php artisan down
   php artisan security:remediation-work --confirm-quiesced
   ```

   The command processes at most one approved operation. It refuses an unsettled job, an unavailable shared queue, a missing or replaced maintenance file, or a mismatched account. Use its recorded operation ID and history to distinguish completion, no action, refusal and recovery. Keep maintenance and the external traffic hold throughout.
3. On completion, rebuild the affected Laravel caches using the host release procedure, restart the application runtime and verify HTTPS health and served assets on a restricted route while public traffic is still held. Remove your maintenance state with `php artisan up` only after the checks pass and ownership is confirmed. If the HTTPS check requires Laravel maintenance to be lifted, keep the independent traffic hold while doing so.

### Scheduled execution

When the host already has a maintenance routine that can keep writers and traffic stopped through verification and recovery, set `SECURITY_AUDITOR_PRODUCTION_SCHEDULED=true`. In that routine, run this command as the same maintenance account after the writer hold and file maintenance are in place.

```sh
php artisan security:remediation-work --scheduled --confirm-quiesced
```

This schedules execution of an operation previously approved by an administrator. The package does not generate approvals, set downtime, or reopen traffic on a schedule. Never put this command on an unconditional cron job or ordinary web queue worker.

## Failed updates and recovery

A remediation that stops before mutation is terminal. The worker does not retry it automatically. Read the failure category in operation history, retain any verified backup, correct the reported issue, and submit a fresh dashboard preview and approval before starting another operation.

A failed install, platform check, fresh audit or application check triggers verified snapshot restoration while the maintenance state and lock remain valid. Keep traffic held and use operation history, the backup ID and the recovery journal to distinguish a restored baseline from interrupted or failed recovery.

```sh
php artisan security:backup-verify BACKUP_ID
php artisan security-health:database
php artisan security:audit --composer
```

When history shows `recovered`, the automatic restore has passed application verification and still holds admission. With writers paused and the original maintenance state in place, use the configured maintenance account to review it.

```sh
php artisan security:recovery-reconcile OPERATION_ID --acknowledge-restored --confirm-quiesced
```

The command requires matching restore evidence, an empty remediation queue and a fresh application health pass. It records the reviewing UID and result, retains the backup and transaction plan, and changes history to `reconciled`. Recheck served HTTPS, PHP-FPM and assets before the maintenance owner reopens traffic.

If Artisan cannot boot or recovery is uncertain, use the application's protected last known-good release and its matching built assets. Restore the exact approved baseline through the normal deployment mechanism under the shared deployment lock. Preserve the interrupted release, the private backup and any pending recovery evidence. Keep the application held until the restored runtime and HTTPS/assets are verified. A previous version can still have the original advisory findings. An interrupted in-place operation requires operator reconciliation before further in-place updates. See [backup and recovery](backup-and-recovery.md) for evidence and snapshot limits.

## Deploy a reviewed npm fix

Use the [CI proposal workflow](advanced/update-proposals.md) to create an exact lockfile-only candidate from the deployed base. Review the package changes and approve that exact revision using the host's normal deployment authorization. In the protected build job, use the committed lockfiles and run the application's isolated tests and build. For an npm application with a build script, the steps can include:

```sh
npm ci --ignore-scripts
npm audit --package-lock-only --ignore-scripts
npm run build
```

Use the application's standard trusted build tools and verify the output. Follow the installation's release process under its protected deployment lock. Retain the previous release including its npm lockfile and built assets. Verify health and served assets before opening traffic. On failure restore the previous complete release. The Auditor only stages npm resolution in CI. The web dashboard and the Composer worker have no npm mutation permission.

## Installation acceptance

Before authorizing production mutation, verify the effective account and path permissions, shared lock, writer hold, queue and cache settings, schedule, baseline backup, served runtime and recovery procedure for that installation. Keep the previous recovery evidence and record the exact deployed revision and approval. These checks govern activation on that installation. See [production application integration](production-applications.md) for rollout and verification examples.
