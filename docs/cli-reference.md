# Artisan command reference (v0.3.0 candidate)

Run from the host application root as the appropriate non-root account. Use php artisan list security and php artisan COMMAND --help to inspect installed commands. The candidate is unreleased; older tags may lack commands.

| Command (prefix with php artisan) | Purpose |
|---|---|
| security:audit --composer | Audit locked Composer dependencies |
| security:fix --composer | Preview Composer changes; --npm selects npm instead; --apply is refused |
| security:doctor | Installation diagnostics |
| security:composer-doctor | Composer runtime diagnostics |
| security:composer-repository --initialize | Create missing isolated minimal composer.json |
| security:github-quota | Public unauthenticated GitHub API quota |
| security:worker-check | Dedicated worker probe |
| security:deployment-lock | Point-in-time lock availability |
| security:backup-verify ID | Verify dependency snapshot |
| security:backup-create | Create dependency backup |
| security:backup-check | Backup compatibility preflight |
| security:backup-delete ID | Interactive permanent deletion |
| security:backup-cleanup | Retention preview |
| security:backup-restore ID --stage-only | Offline staging, not live restore |
| security:recovery-reconcile ID --confirm-quiesced | Inspect interrupted operation |

## Audits and previews
Audit accepts --php, --composer and --npm together; no flags selects all. Exit 0 clean/not applicable, 1 findings, 2 incomplete (takes precedence). PHP inspection is incomplete by design, not CVE matching. Fix requires exactly one scanner, is preview-only, and can return 2 for refusal/failure. Composer preview uses the dedicated sanitized environment and preserves installation mode. Both Composer and npm previews suppress raw subprocess output and report fixed diagnostics; use the protected web preview for recognized Composer operations. Dry runs may contact repositories and write caches.

## Diagnostics
Doctor exit 0 means no failed checks, not absence of warnings. Composer-doctor exit 0 requires clean runtime diagnostics; mixed warnings return 1. Repository diagnostic accepts a locked vendor/package instead of --initialize; successful dry run does not prove fresh authentication. Quota checks public allowance only. Worker-check dispatches a diagnostic job; requires persistent cache and a running dedicated worker. Do not start a remediation worker on production. Deployment-lock exits 0 available, 1 busy, 2 unavailable; it does not reserve the lock.

## Backups and recovery
Use backup-check before backup-create, then backup-verify with the returned ID. These commands return 0 on success and 1 on refusal/failure. Keep backups private. Delete requires interactive confirmation and may offer a second confirmation for the last verified backup. Cleanup --apply deletes according to enabled retention policy outside production; preview first. Stage-only restore is non-production and does not replace live dependencies. Never execute staged code.

Reconciliation is an advanced operator workflow: --record-recovery records verified history, --remove-job=ID removes an exact matching reserved database job, --finish-review finalizes review. Do not use these as generic retry commands. Follow [backup and recovery](backup-and-recovery.md) and the detailed recovery workflow in the README. Keep the application offline until independent review. Production mutation is unsupported.
