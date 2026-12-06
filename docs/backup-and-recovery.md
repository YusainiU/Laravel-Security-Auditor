# Backup and recovery

## Current v0.3.0 candidate guidance

Full dependency snapshots include Composer manifests and vendor contents with supported linked packages. They are not application source, database or npm backups. Use security:backup-check, security:backup-create and security:backup-verify ID; offline staging uses security:backup-restore ID --stage-only outside production. Never execute staged code. Current workers require acceptable baseline verification when enabled, including rollback, and attempt verified snapshot restoration after caught mutation failures. Preserve pending recovery markers and original components; follow independent review and reconciliation before returning to service. Guarded deletion and retention exist; preview cleanup before applying. Production remediation and rollback are unsupported. See [CLI reference](cli-reference.md) and [security architecture](security-architecture.md).

The following historical milestone notes are retained for development evidence; older limitations and workflows may be superseded by the current guidance and later milestones.


Development/testing only. Back up the entire application and database separately. Composer manifest backups do not include source, database, vendor or npm assets.

## Backup inventory
Open Security Auditor > Backup Management. Both audit and remediation gates are required. Search by backup ID, inspect file sizes and SHA-256 digests, and refresh to verify. Verified means matching local checksums, not authenticity. Legacy backups without checksums are unverified; incomplete or mismatched backups are not eligible for rollback. Private directories (0700) and files (0600) must be readable by the authorized web and worker accounts. Never make them publicly accessible or world writable. Directory modification time is not creation time.

## Enable rollback
Finish active jobs, stop the worker, update the package, review pending migrations and run php artisan migrate. Merge the published config with the package defaults, adding:

```php
'rollback' => ['enabled' => env('SECURITY_AUDITOR_ROLLBACK_ENABLED', false)],
```

Set SECURITY_AUDITOR_ROLLBACK_ENABLED=true in the development host .env. Existing remediation.enabled must also be true. Define run-security-rollback in the host AppServiceProvider using the actual trusted administrator policy; do not grant it to every authenticated user. Both existing gates remain required. Clear config/view caches and restart the dedicated security-remediation worker (database or Redis, retry_after >1900, timeout 1800, tries 1).

## Restore
Select Preview rollback on a verified backup. Review the locked version comparison; this is not a solver dry-run. Confirm Queue rollback. The worker rechecks gates, source checksums and current manifest fingerprint, takes a checksummed safety backup, restores the selected manifests and runs Composer install with plugins/scripts disabled, platform verification and an advisory audit. A successful restore can reintroduce known vulnerabilities; findings are recorded and must not be deployed. If execution fails after writing manifests, the worker attempts to reinstall the safety backup. History records scanner composer-rollback, source_backup_id, safety backup ID and outcome. Refresh history for status. Run composer audit, composer check-platform-reqs and php artisan test independently.

Do not run other Composer commands or modify backup files during rollback. Use a disposable host, not production. A hard interruption can leave partial state; stop the application and inspect the safety backup and worker logs before retrying. Do not retry failed jobs blindly. No automatic application tests, atomic multi-file restore, signed checksums, backup deletion or retention. Full rollback integration and fault-injection tests are outstanding. The existing backup inventory smoke test is a prerequisite, not proof of rollback safety.

## SA-31V validation

Run php tests/manifest-restore-smoke.php from the package checkout. It creates temporary synthetic manifests, verifies restoration and safety recovery byte-for-byte, rejects changed source digests even when the local checksum manifest is rewritten, rejects traversal and symlink destinations, and removes its fixtures. It does not invoke Composer or Laravel.

For end-to-end acceptance, use a disposable Laravel clone with its own database, cache, queue and storage, not a shared production or development database. Prepare two known-compatible clean dependency lock states while keeping this package installed in both. Create a verified backup of the earlier state using the backup format documented above (only in the disposable clone), install the later state, enable rollback and start the dedicated worker. Preview and restore the earlier state; verify the history source and safety IDs, compare both manifests against the original copies, run composer audit, composer check-platform-reqs and application tests. Repeat with an intentionally failing Composer install in an isolated test harness before claiming recovery is validated. The smoke test simulates only manifest recovery, not an actual failed Composer process. Full queue, authorization, Composer and database integration tests are still required.

## Environment variables and application verification

See [complete environment reference](environment.md) and [commented .env example](../.env.example). Merge updated published configuration before using environment settings. SA-32 adds optional application verification, disabled by default. Run the new verification migration before restarting workers. Enable only on an isolated disposable host with no live credentials or service access; SQLite environment overrides alone do not guarantee isolation.

## SA-32B verification policy

SA-32B: when verification is enabled, background remediation requires a passing baseline before updating, then tests again after update. Manual rollback deliberately does not require a passing baseline, because it may repair a broken application. Each test uses a separate temporary SQLite file. The child process disables auditor features through environment overrides; published literal config and application code can override them. No new environment variables. Isolation remains an operator responsibility. Run php tests/application-verification-smoke.php; this checks policy and environment construction, not actual Laravel execution. Full integration and failure recovery tests remain outstanding. Composer remediation subprocess timeout is now 240 seconds to reserve time for baseline verification; the overall 1800-second worker timeout remains and hard interruption is not guaranteed recoverable.
