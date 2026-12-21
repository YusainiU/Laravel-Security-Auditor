# Environment configuration

CLI auditing works with default settings when the required executables are discoverable. Publish package defaults with `php artisan vendor:publish --tag=security-auditor-config`. Merge updates into existing published configuration so local overrides are preserved. Literal PHP values take precedence over environment defaults. Refresh configuration caches and restart idle workers after changes. See the [configuration file](../config/security-auditor.php) and [example environment](../.env.example).

| Variable | Default | Purpose |
|---|---|---|
| `SECURITY_AUDITOR_WEB_ENABLED` | false | Enable the optional Livewire dashboard with explicit [administrator permissions](web-dashboard.md#configure-administrator-access) |
| `SECURITY_AUDITOR_REMEDIATION_ENABLED` | false | Enable approved background Composer changes |
| `SECURITY_AUDITOR_ALLOW_PRODUCTION_REMEDIATION` | false | Separately enable the [production workflow](production-remediation.md) with its additional authorization gate |
| `SECURITY_AUDITOR_PRODUCTION_WORKER_UID` | unset | Effective UID of the dedicated non-root maintenance account |
| `SECURITY_AUDITOR_PRODUCTION_HEALTH_COMMAND` | unset | `security-health:database` or a read-only `security-health:<name>` command |
| `SECURITY_AUDITOR_PRODUCTION_SCHEDULED` | false | Allow the maintenance command to consume previously approved work on a schedule |
| `SECURITY_AUDITOR_ROLLBACK_ENABLED` | false | Opt in to verified Composer rollback with separate rollback authorization |
| `SECURITY_AUDITOR_QUEUE_CONNECTION` | database | Named Laravel database or Redis connection for remediation |
| `SECURITY_AUDITOR_COMPOSER` | auto | Trusted absolute path to Composer |
| `SECURITY_AUDITOR_NODE` | auto | Trusted absolute path to Node.js, with npm's sibling executable preferred when omitted |
| `SECURITY_AUDITOR_NPM` | auto | Trusted absolute path to npm |
| `SECURITY_AUDITOR_COMPOSER_HOME` | `storage/app/security-auditor/composer` | Private Composer home |
| `SECURITY_AUDITOR_COMPOSER_CACHE_DIR` | `storage/app/security-auditor/composer-cache` | Private Composer cache |
| `SECURITY_AUDITOR_NPM_CACHE` | `storage/app/security-auditor/npm-cache` | Private npm cache |

Keep mutation flags disabled for audit-only use. Give each executing account its own private absolute home and cache paths outside the web root. The Composer settings also apply to previews and the worker. Provide least-privilege repository credentials in a private Composer home only when required. For npm, check that the service account can run Node.js with its effective PATH. Interactive shell setup such as NVM may be absent in web and worker processes.

## Storage and locks

Provision worker-owned private directories with mode 0700 for `backups` and `live-recovery` under `storage/app/security-auditor`. Keep source, vendor, the lock and recovery evidence unwritable by the web account, including through writable parent directories.

Provision `storage/app/security-auditor/deployment.lock` once while all writers are stopped. Use an existing lock if present. Use a regular single-link file with a protected parent on a local filesystem, accessible to cooperating deployment tools and the worker. All tools must lock the same inode through execution, verification and recovery. Never remove, replace or truncate it. `php artisan security:deployment-lock` checks availability at that moment. After interruption, inspect recovery evidence even if the lock is free. This lock coordinates cooperating processes on one host. Multi-host deployments need separate coordination.

## Queue and cache

Use a dedicated `security-remediation` queue with a 1800-second worker timeout, one attempt and `retry_after` above 1900 seconds on the named connection. Check the actual connection name in `config/queue.php`, the database connection and jobs table where applicable, and persistent failed-job storage. For example, `QUEUE_FAILED_DRIVER=database-uuids` requires a compatible failed-jobs migration. An empty failed-job driver leaves the feature unconfigured even if its table exists.

Use a shared cache with atomic locks and a common namespace across the dashboard and worker. Apply reviewed package, queue and cache migrations as applicable. Use [worker diagnostics](cli-reference.md#diagnostics) under the intended identities. Keep production file maintenance and the host's external writer hold in place during execution.

## Experimental settings

Leave `SECURITY_AUDITOR_ORCHESTRATION_ENABLED` false for ordinary installations. The experimental systemd coordinator uses `SECURITY_AUDITOR_ORCHESTRATION_SERVICE_UID` for its dedicated non-root identity. Follow [experimental recovery guidance](backup-and-recovery.md#experimental-recovery) before changing settings on an installation with an unresolved operation.

`SECURITY_AUDITOR_TEST_ENABLED` and `SECURITY_AUDITOR_TEST_ISOLATED_HOST` both default to false. Enable both only on a disposable local or testing host with PDO SQLite, uncached configuration, a reviewed suite and no access to live credentials or services. The isolation setting records operator attestation. Application and test configuration can override the subprocess environment. The runner uses a readable, non-symlinked `vendor/bin/pest` or `vendor/bin/phpunit` with `--stop-on-failure`. `SECURITY_AUDITOR_TEST_TIMEOUT` defaults to 120 seconds and accepts 1–120. The overall worker timeout still applies. Updates and rollback require a passing baseline and post-change run when enabled. Keep separate application and database backups for test side effects.
