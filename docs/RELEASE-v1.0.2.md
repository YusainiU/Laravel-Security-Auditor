# Laravel Security Auditor v1.0.2 candidate

This maintenance candidate fixes snapshot preflight for local Composer packages that Composer symlinks by default. v1.0.1 required an explicit `options.symlink: true` even when the installed link and lock entry identified the same internal package. The candidate accepts omitted symlink options and supported wildcard declarations while checking the actual link target, package identity and unique relative path lock entry. Snapshot format, checksums, and recovery ownership are preserved.

`security:doctor` now reports a read-only **Dependency snapshot preflight** result. The doctor and backup commands share sanitized categories with the worker's snapshot failure messages.

## Candidate acceptance

Install the reviewed development commit on the existing non-production Case Management instance using a targeted Auditor-only Composer update. Keep the original Composer manifest and lockfile and preserve the installed dependency mode. With the same nine path packages and as the configured maintenance account, run:

```sh
php artisan security:doctor
php artisan security:backup-check
php artisan security:fix --composer
```

Record the snapshot preflight row and confirm that backup compatibility passes without creating a backup, the Composer preview remains available, and the manifests and installed dependencies are unchanged by these checks. Keep any earlier failed operation and its evidence. A full remediation run requires separate operator approval.

See [production snapshot compatibility](production-remediation.md#check-dependency-snapshot-compatibility) and [troubleshooting](troubleshooting.md#composer-path-package-links).
