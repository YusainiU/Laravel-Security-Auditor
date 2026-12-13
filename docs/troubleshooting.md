# Troubleshooting

Run from the host Laravel root. Never paste credentials or unredacted verbose logs into public issues.

| Symptom | Action |
|---|---|
| No security commands | composer show simplydigital/laravel-security-auditor; inspect install errors and discovery exclusions; run composer dump-autoload and php artisan package:discover |
| Dashboard 404 | Verify Livewire, web_enabled, route cache and php artisan route:list --name=security-auditor |
| Dashboard 403 | Check actual host gates; do not grant all authenticated users access |
| COMPOSER_HOME creation failure | Inspect actual executing UID, ancestor traversal and private directory ownership; separate CLI and web homes |
| Missing cache/jobs tables | Inspect existing migrations and migrate reviewed pending migrations; do not use migrate:fresh |
| npm exit 127 | Check Node/npm executable paths and actual account PATH |
| Composer HTTP 403 | Ambiguous access failure; inspect private diagnostics and public quota; 429 or explicit rate-limit messages indicate throttling |
| Composer doctor exit 1 with runtime OK | Overall diagnostic warnings still require review; commit-pinned test dependencies may trigger warnings |
| Worker readiness stale | On disposable non-production host only, run fresh worker-check then doctor; evidence expires after 300 seconds |
| Backup preflight fails | Inspect free space, private ownership, unsupported symlinks and recognized credential filenames |
| Pending recovery marker | Keep offline, stop competing processes, preserve evidence and follow recovery guide; never blindly retry |

Use dedicated private auth.json only when needed; do not copy personal credentials. Public verification keys are not credentials; copy only from a trusted source. Never chmod 777 or recursively change production ownership. See [installation](installation-and-upgrade.md) and [account-specific permissions](environment.md#storage-and-locks).
