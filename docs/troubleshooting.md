# Troubleshooting

Run commands from the Laravel application directory. Share only redacted diagnostics.

| Symptom | Action |
|---|---|
| No security commands | Confirm the install with `composer show simplydigital/laravel-security-auditor`. Check discovery exclusions, then run `composer dump-autoload` and `php artisan package:discover`. |
| Dashboard 404 | Check Livewire, `SECURITY_AUDITOR_WEB_ENABLED` and route caches. Run `php artisan route:list --name=security-auditor`. |
| Dashboard 403 | Check the [effective permissions](web-dashboard.md#configure-administrator-access). Grant access only to authorized administrators. |
| Composer home creation fails | Check the executing UID, parent directory traversal and private directory ownership. Give CLI and web accounts separate private homes. |
| Missing cache or jobs tables | Review the effective connection and pending migrations. Apply reviewed migrations through the application's release process. |
| npm exits 127 | Check trusted Node.js and npm paths and the service account PATH. Node installed by NVM may only be visible in your interactive shell. |
| Composer returns HTTP 403 | Inspect private repository diagnostics and public quota to distinguish credential, repository and throttling problems. HTTP 429 or explicit rate-limit messages indicate throttling. |
| Composer dry run succeeds with no lockfile changes | Review the remaining advisory findings and dependency constraints. A successful resolution can leave the lockfile unchanged. |
| Composer plan unavailable for approval | Check Composer under the web account and rerun the preview. Compare the executable version, installation mode and private Composer home and cache access with the CLI. |
| Composer doctor exits 1 with runtime OK | Review the diagnostic warnings under the account that runs Composer. |
| Non-production worker check is stale | Run `php artisan security:worker-check` and `php artisan security:doctor` with the dedicated worker running in the isolated fixture. Readiness evidence expires after 300 seconds. |
| Dependency snapshot preflight fails | Run `php artisan security:doctor` or `php artisan security:backup-check` as the maintenance account. Use the reported category to check backup space and permissions, Composer metadata, package links or credential filenames. |
| Runtime dependency permissions and ownership fails | Run `php artisan security:doctor` as the maintenance account. Check the reported mode, ownership, filesystem, or hard link category using the [runtime permission checks](production-remediation.md#check-runtime-dependency-permissions). |
| Remediation stopped before changing dependencies | Inspect operation history and retain any verified backup. After correcting the cause, run a fresh preview and submit a new approval. Stopped operations do not retry automatically. |
| Pending recovery marker | Keep traffic and writers held, preserve evidence and follow [backup and recovery](backup-and-recovery.md#interrupted-or-failed-operation). Avoid retrying until the existing operation is resolved. |

If Composer needs authentication, provision a private `auth.json` with dedicated read credentials. Use [account-specific directory permissions](environment.md#storage-and-locks).

## Composer remediation preview

In v1.0.0, Composer color output could leave the web preview empty even when the solver finished successfully. In v1.0.1, refresh the dashboard and run a fresh preview. Approval requires a complete lockfile plan. The CLI may return exit 2 if Composer completes but its output cannot produce a reviewable plan.

If the CLI and web preview still differ, compare the configured Composer executable, installed dev dependency mode, process UID, and access to private Composer directories and repositories. The preview shows the lockfile operations. Review solver diagnostics privately and share only the sanitized status, operation count and relevant error category.


## Composer path package links

On v1.0.1, a legitimate linked path package could be refused if its repository omitted `options.symlink`. v1.0.2 accepts this Composer default for validated internal packages. If snapshot preflight still fails, compare the installed link target, the target package name, the path repository entry in `composer.json`, and the concrete path distribution in `composer.lock`. A declaration that explicitly disables symlinks requires a mirrored install. Keep the deployed manifests and approved inventory intact while investigating. Share only the sanitized failure category. See the [snapshot compatibility requirements](production-remediation.md#check-dependency-snapshot-compatibility).

## Production submission and history

| Symptom | Check |
|---|---|
| No approval button | Refresh routes, package discovery and the correct account's configuration cache. Check that the signed-in administrator has audit and remediation access, the production gate and opt-in are enabled, and the preview has an actionable plan. |
| HTTP 422 | Confirm the queue uses database or Redis with `retry_after` greater than 1900 seconds. Run a fresh preview in the same authenticated session. The plan must match the displayed changes and current Composer manifests. Expired and consumed approvals require a fresh preview. |
| Submission or terminal history cannot be verified | Run `security:doctor` under the maintenance identity and review the primary database connection, migrations, history and dedicated queue. Keep the maintenance hold while the outcome is unresolved. |
| Runtime dependency modes fail | Use the [inventory inspection](installation-and-upgrade.md#script--inspect-and-correct-runtime-dependency-permissions) to find unsafe modes in vendor and supported linked packages. Settle any unresolved operation before correcting modes. |
| Laravel worker prints `DONE` | Check the exit code of `security:remediation-work`, persisted status and finish time, pending recovery evidence and independent application health. |
| `running` persists after a permission refusal | Preserve backup and original dependency evidence. Follow the [pre-mutation review](backup-and-recovery.md#review-a-verified-pre-mutation-permission-stop) before modifying the original dependency files or modes. |
| Duplicate keys or stale configuration | Remove duplicate definitions without printing values. Compare effective settings for the Apache/PHP-FPM and maintenance contexts and rebuild [both caches](installation-and-upgrade.md#step-8--maintain-the-two-caches-when-upgrading). The doctor's timestamp check is an indicator. |
| Composer lock unreadable to the web account | Use the owner-authorized account access probe in the [installation guide](installation-and-upgrade.md#step-4--check-production-permissions-before-building-caches). Check file read permissions and ancestor traversal. Keep write access restricted to the deployment account. |
| Git reports dubious ownership | Verify the checkout and its owner privately. For an approved shared checkout, configure only that exact trusted path for the affected account if needed. Avoid global wildcard exceptions. Diagnose lockfile readability separately. |
