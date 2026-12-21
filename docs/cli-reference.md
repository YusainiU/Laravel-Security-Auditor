# Artisan command reference

Run from the host application root as the appropriate non-root account. Use php artisan list security and php artisan COMMAND --help to inspect installed commands. This guide describes the development branch. Older tags can differ.

| Command (prefix with php artisan) | Purpose |
|---|---|
| security:audit --composer | Audit locked Composer dependencies |
| security:audit --npm | Audit npm dependencies using package-lock.json |
| security:audit --php | Inspect PHP version without CVE matching |
| security:fix --composer | Preview Composer changes; --npm selects npm instead; --apply is refused |
| security:propose-updates --isolated | [Prepare lockfiles for review](update-proposals.md) in disposable CI only |
| security:doctor | Installation diagnostics |
| security-health:database | Check application boot and query the default write-side database connection |
| security:composer-doctor | Composer runtime diagnostics |
| security:composer-repository --initialize | Create missing isolated minimal composer.json |
| security:github-quota | Public unauthenticated GitHub API quota |
| security:worker-check | Dedicated worker probe |
| security:deployment-lock | Point-in-time lock availability |
| security:deployment-lock --check-admission | Check lock, maintenance, recovery and pending operations for [signed review](update-proposals.md). Does not reserve deployment. |
| security:backup-verify ID | Verify dependency snapshot |
| security:backup-create | Create dependency backup |
| security:backup-check | Backup compatibility preflight |
| security:backup-delete ID | Interactive permanent deletion |
| security:backup-cleanup | Retention preview |
| security:backup-restore ID --stage-only | Offline staging, not live restore |
| security:recovery-reconcile ID --confirm-quiesced | Inspect interrupted dependency recovery |
| security:recovery-reconcile ID --acknowledge-restored --confirm-quiesced | Verify an automatic production restore, record review and settle its hold |
| security:remediation-work --confirm-quiesced | Consume one approved production operation. Add `--scheduled` for the separately enabled maintenance schedule. |
| security:history-acknowledge ID BACKUP --message-sha256=HASH --reason=REASON --confirm-quiesced | Record independent review of a historical stopped rollback |
| security:orchestration-reconcile OPERATION REVISION --confirm-reviewed | Settle an already confirmed orchestration release |
| security:orchestration-retire OPERATION 8 BASELINE | [Offline legacy retirement](legacy-orchestration-retirement.md) with independent approval and retained admission hold |

## Audits and previews
Audit accepts --php, --composer and --npm together; no flags selects all. Exit 0 clean/not applicable, 1 findings, 2 incomplete (takes precedence). PHP inspection is incomplete by design, not CVE matching. Fix requires exactly one scanner, is preview-only, and can return 2 for refusal/failure. Composer preview uses the dedicated sanitized environment and preserves installation mode. Both Composer and npm previews suppress raw subprocess output and report fixed diagnostics; use the protected web preview for recognized Composer operations. Dry runs may contact repositories and write caches.

For dependency-only checks use `php artisan security:audit --composer --npm`. Findings are printed as JSON records keyed by package. Abandoned Composer packages require manual review. With no package.json, npm is reported as not applicable.

The npm preview runs `npm audit fix --ignore-scripts --package-lock-only --dry-run` with the configured cache. A nonzero npm exit can indicate remaining findings even when dependency resolution succeeded. The package returns 2 for an unsuccessful preview. Inspect the audit's fixAvailable field and repeat the audit after any separately authorized update. Neither preview supplies the full solver log.

## Scheduled audits

Schedule the read-only dependency audit with the application's existing Laravel scheduler. For example, add this event to `routes/console.php` and run the scheduler under a non-root account with access to private audit caches and the log destination.

```php
\Illuminate\Support\Facades\Schedule::command('security:audit --composer --npm')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/dependency-audit.log'));
```

Use `php artisan schedule:list` to verify the event and run `schedule:run` through your normal scheduler service. Keep the log private and rotate it. Monitor findings (exit 1) and incomplete audits (exit 2). Approved remediation uses the separate [maintenance scheduler](production-remediation.md#scheduled-execution) and authorization controls.

## Diagnostics
Doctor exit 0 means no failed checks, not absence of warnings. Composer-doctor exit 0 requires clean runtime diagnostics; mixed warnings return 1. Repository diagnostic accepts a locked vendor/package instead of --initialize; successful dry run does not prove fresh authentication. Quota checks public allowance only. Worker-check dispatches a diagnostic job; requires persistent cache and a running dedicated worker. Use `security:remediation-work --confirm-quiesced` for an approved production operation. See the [production guide](production-remediation.md) for prerequisites and scheduling. Deployment-lock exits 0 available, 1 busy, 2 unavailable; it does not reserve the lock.

## Backups and recovery
Use backup-check before backup-create, then backup-verify with the returned ID. These commands return 0 on success and 1 on refusal/failure. Keep backups private. Delete requires interactive confirmation and may offer a second confirmation for the last verified backup. Cleanup --apply deletes according to enabled retention policy outside production; preview first. Stage-only restore is non-production and does not replace live dependencies. Never execute staged code.

Production restore acknowledgement requires the configured maintenance account, fresh health and verified evidence after a successful automatic restore. Keep traffic held through served application verification. Follow the [production recovery runbook](production-remediation.md#failed-updates-and-recovery).

In the local/testing reconciliation workflow, `--record-recovery` records verified history, `--remove-job=ID` removes an exact matching reserved database job, and `--finish-review` finalizes review. Follow [backup and recovery](backup-and-recovery.md) and [external recovery](external-recovery.md).


## Orchestration review

Use the configured non-root orchestration service identity on a non-production host. To acknowledge a stopped rollback, quiesce application processes, retain maintenance mode, and provide the SHA-256 of the exact historical message and the ID of a private, verified dependency backup matching the live baseline. Use a short reason without credentials. The command records the effective UID and preserves the original history. Repeating an identical acknowledgement is safe. A conflicting acknowledgement is refused.

Reconcile an orchestration by using its exact operation ID and current revision after independent review of the controller release evidence. This command changes only orchestration metadata. It requires positive controller release confirmation, settled queues and clear recovery evidence. Completion after successful mutation also requires matching recorded manifest and dependency digests. Older completions without those digests require independent review.
