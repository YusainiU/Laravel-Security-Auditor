# Artisan command reference

Run commands from the Laravel application directory as the appropriate non-root account. Use `php artisan list security` to see registered commands and `php artisan COMMAND --help` for options.

## Audits and previews

| Command after `php artisan` | Purpose |
|---|---|
| `security:audit --composer` | Audit locked Composer dependencies |
| `security:audit --npm` | Audit npm dependencies using the root lockfile |
| `security:audit --php` | Report PHP runtime information without CVE matching |
| `security:fix --composer` or `security:fix --npm` | Preview changes for one package manager. Dry runs can contact advisory services and write caches. |
| `security:propose-updates --isolated` | Prepare [reviewable lockfiles](advanced/update-proposals.md) in disposable CI |

Combine audit flags for a single report. Use `--composer --npm` for dependency-only checks. With no flags, PHP inspection makes the result incomplete. Audit exits 0 for clean or not applicable, 1 for findings and 2 for incomplete checks, which take precedence. Review abandoned Composer packages manually. Composer audits disable plugins and scripts. Private repositories that rely on a plugin may be unavailable. npm audit sends dependency metadata to the configured registry. Review the disclosure policy for private dependencies. npm is not applicable without `package.json`.

`security:fix` requires one package manager and refuses `--apply`. A failed or inconclusive preview exits 2. npm runs a lockfile-only dry run with scripts disabled. A nonzero npm exit can indicate remaining advisories. Inspect the audit's `fixAvailable` field. Use the dashboard for a reviewed Composer plan and run a fresh audit after applying any approved change.

## Scheduled audits

Add a read-only audit to the application's Laravel scheduler, for example in `routes/console.php`.

```php
\Illuminate\Support\Facades\Schedule::command('security:audit --composer --npm')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/dependency-audit.log'));
```

Verify with `php artisan schedule:list`. Run `schedule:run` through the host scheduler under a non-root account with private audit caches. Protect and rotate the log. Monitor both findings and incomplete checks. Scheduled execution of approved Composer remediation uses a [separate maintenance procedure](production-remediation.md#scheduled-execution).

## Diagnostics

| Command after `php artisan` | Purpose |
|---|---|
| `security:doctor` | Check installation and configuration. Exit 0 can include warnings. |
| `security:composer-doctor` | Diagnose Composer runtime and repository access. Warnings can return 1. |
| `security:composer-repository --initialize` | Create a missing minimal Composer manifest in the isolated home. Supply a locked package name instead to preview resolver access. A dry run cannot prove fresh authentication. |
| `security:github-quota` | Check public unauthenticated GitHub API quota |
| `security:worker-check` | Dispatch a diagnostic job to the running dedicated worker using shared cache. The result expires after five minutes. Use the dedicated production command for approved production work. |
| `security:deployment-lock` | Check current lock availability. Exit 0 available, 1 busy, 2 unavailable. `--check-admission` also checks maintenance, recovery and pending work. The check releases the lock on return. |
| `security-health:database` | Check application boot and query the default write-side database connection |

## Backups and recovery

| Command after `php artisan` | Purpose |
|---|---|
| `security:backup-check` | Check backup compatibility |
| `security:backup-create` / `security:backup-verify BACKUP_ID` | Create a private Composer snapshot or verify it and record the result |
| `security:backup-restore BACKUP_ID --stage-only` | Reconstruct a private offline copy outside production |
| `security:backup-delete BACKUP_ID` | Permanently delete one backup with interactive confirmation |
| `security:backup-cleanup` | Preview retention. `--apply` runs an enabled policy outside production. |
| `security:remediation-work --confirm-quiesced` | Process at most one approved production operation. Add `--scheduled` only in the separately enabled maintenance schedule. |
| `security:recovery-reconcile OPERATION_ID --confirm-quiesced` | Inspect interrupted recovery while writers stay stopped |
| `security:recovery-reconcile OPERATION_ID --acknowledge-restored --confirm-quiesced` | Review the verified automatic production restore with the configured maintenance account |

Follow [backup and recovery](backup-and-recovery.md) for privacy, retention and unresolved operations. Follow the [production recovery runbook](production-remediation.md#failed-updates-and-recovery) before acknowledging a restore or reopening traffic.

### Unresolved production history

`security:doctor` checks the nullable text history column on the write connection and reports unresolved operations. `security:remediation-work` refuses to consume work with an incompatible history schema and exits 1 when terminal history cannot be verified.

Use `security:recovery-reconcile <operation-uuid> --confirm-quiesced --inspect-pre-mutation` to inspect a verified permission stop. Use `--acknowledge-pre-mutation=INC-123` in place of the inspection option to record the independently reviewed incident. Both modes require the configured maintenance identity, production maintenance, shared locks and an empty dedicated database queue. See the [evidence and procedure](backup-and-recovery.md#review-a-verified-pre-mutation-permission-stop).
