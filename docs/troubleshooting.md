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
| Composer doctor exits 1 with runtime OK | Review the diagnostic warnings under the account that runs Composer. |
| Non-production worker check is stale | Run `php artisan security:worker-check` and `php artisan security:doctor` with the dedicated worker running in the isolated fixture. Readiness evidence expires after 300 seconds. |
| Backup preflight fails | Inspect free space, private ownership, unsupported symlinks and recognized credential filenames. |
| Pending recovery marker | Keep traffic and writers held, preserve evidence and follow [backup and recovery](backup-and-recovery.md#interrupted-or-failed-operation). Avoid retrying until the existing operation is resolved. |

If Composer needs authentication, provision a private `auth.json` with dedicated read credentials. Use [account-specific directory permissions](environment.md#storage-and-locks).
