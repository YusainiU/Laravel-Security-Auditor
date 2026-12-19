# Environment configuration

## Storage and locks

Use dedicated private directories under `storage/app/security-auditor`. The default names are `composer`, `composer-cache` and `npm-cache`. Assign separate absolute paths for each executing identity. A dedicated non-root mutation worker also needs `backups` and `live-recovery`. Use owner-only directories (0700), protect credentials and keep source and vendor unwritable by the web account.

For controlled changes, provision `storage/app/security-auditor/deployment.lock` once as a regular single-link file accessible to cooperating operators and the worker. Never replace or truncate an existing lock. Review existing ownership and recovery evidence before any setup. Use `php artisan security:deployment-lock` for a point-in-time check.

## Host configuration

No package-specific environment variable is mandatory for CLI audit with discoverable executables. Copy only relevant entries from the example into the host .env; never replace the host file. Existing published config must be merged manually, because literal settings override environment defaults. Clear config cache and restart workers after changes.

```dotenv
# Optional features; disabled by default.
SECURITY_AUDITOR_WEB_ENABLED=false
SECURITY_AUDITOR_REMEDIATION_ENABLED=false
SECURITY_AUDITOR_ALLOW_PRODUCTION_REMEDIATION=false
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

| Variable | Default | Explanation |
|---|---|---|
| SECURITY_AUDITOR_WEB_ENABLED | false | Enable Livewire routes; requires Livewire and host gates |
| SECURITY_AUDITOR_REMEDIATION_ENABLED | false | Enable background Composer updates |
| SECURITY_AUDITOR_ALLOW_PRODUCTION_REMEDIATION | false | Separate production opt-in alongside remediation and the production gate |
| SECURITY_AUDITOR_PRODUCTION_WORKER_UID | unset | Non-root maintenance account UID |
| SECURITY_AUDITOR_PRODUCTION_HEALTH_COMMAND | unset | Host-owned read-only Artisan command named `security-health:<name>` |
| SECURITY_AUDITOR_PRODUCTION_SCHEDULED | false | Permit scheduled consumption of approved work during an operator-controlled window |
| SECURITY_AUDITOR_ROLLBACK_ENABLED | false | Enable verified backup restoration; also requires remediation and rollback gate |
| SECURITY_AUDITOR_QUEUE_CONNECTION | database | Named Laravel database or Redis queue connection |
| SECURITY_AUDITOR_COMPOSER | auto | Absolute trusted Composer executable |
| SECURITY_AUDITOR_NODE | auto | Absolute Node executable; sibling of npm preferred when omitted |
| SECURITY_AUDITOR_NPM | auto | Absolute npm executable |
| SECURITY_AUDITOR_COMPOSER_HOME | storage/app/security-auditor/composer | Private audit Composer home |
| SECURITY_AUDITOR_COMPOSER_CACHE_DIR | storage/app/security-auditor/composer-cache | Private audit Composer cache |
| SECURITY_AUDITOR_NPM_CACHE | storage/app/security-auditor/npm-cache | Private audit npm cache |
| SECURITY_AUDITOR_TEST_ENABLED | false | Opt in to application verification |
| SECURITY_AUDITOR_TEST_ISOLATED_HOST | false | Required true for tests; operator attestation, not a sandbox |
| SECURITY_AUDITOR_TEST_TIMEOUT | 120 | Test timeout in seconds, 1–120 |

Host prerequisites: APP_ENV local/testing for automated tests; non-production for remediation/rollback. QUEUE_CONNECTION is the host default; package queue connection is separately configured. DB_QUEUE_RETRY_AFTER=2100 works if host queue config reads it; Redis requires its own retry_after >1900. CACHE_STORE=database is one option; shared atomic locks are required. Run cache/jobs/failed-job and package migrations as applicable. Host DB_CONNECTION, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD and APP_KEY are normal Laravel settings, not package credentials. Never copy real secrets into this example. The dedicated Composer home and cache settings are also used by the current Composer mutation worker and CLI preview.

For an audit-only installation, keep the mutation flags disabled. Use the optional web flag after configuring the [dashboard gates](web-dashboard.md). For the opt-in production workflow and identity-specific settings, see [production dependency remediation](production-remediation.md).

## Historical implementation notes

The milestone sections below preserve development history, not current operating instructions. For v0.3.0, use the [CLI reference](cli-reference.md), [backup and recovery guide](backup-and-recovery.md), [web dashboard guide](web-dashboard.md) and [security architecture](security-architecture.md). Direct CLI apply is prohibited; verified offline staging and journaled dependency recovery are implemented; guarded deletion and full backup verification supersede earlier manifest-only guidance. Production mutation remains prohibited.

## Automated application verification (SA-32 initial)

Run package migrations before upgrading workers. The optional fixed command is PHP artisan test --stop-on-failure, using the host's PHPUnit/Pest setup. Requires pdo_sqlite and uncached host config. A temporary SQLite file, testing environment, array cache/session/mail and sync queue are supplied to the subprocess. Results (status, exit code, duration) are stored in history. Failure/timeout invokes existing recovery. Disabled means not tested.

IMPORTANT: environment overrides are not a security sandbox. PHPUnit configuration, .env.testing, application code, named DB connections, external APIs, filesystem and subprocesses can bypass these defaults. Only enable on a disposable isolated host/container with no live credentials, no access to live databases or services, and a reviewed SQLite-compatible suite. The isolation flag is an operator attestation. Never enable on a normal working host with live access. Tests may have side effects and recovery only restores Composer manifests/dependencies, not application data. No npm build automation or hard timeout recovery guarantee. Current workers require acceptable baseline verification when enabled. Existing 1800-second worker budget remains; test timeout capped at 120 seconds.

## Commented PHP configuration reference

The package's [config/security-auditor.php](../config/security-auditor.php) documents every configuration key, environment mapping, default, prerequisite and relevant safety restriction inline. Publish it for a new installation using `php artisan vendor:publish --tag=security-auditor-config`. For existing installations, compare and merge the updated file rather than overwriting local customizations. Environment values are read through the config file; literal overrides in an older published file take precedence. Clear configuration cache and restart workers after changes.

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
