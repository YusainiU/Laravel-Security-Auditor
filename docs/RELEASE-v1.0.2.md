# Laravel Security Auditor v1.0.2 candidate

This maintenance candidate fixes snapshot preflight for local Composer packages that Composer symlinks by default. v1.0.1 required an explicit `options.symlink: true` even when the installed link and lock entry identified the same internal package. The candidate accepts omitted symlink options and supported wildcard declarations while checking the actual link target, package identity and unique relative path lock entry. Snapshot format, checksums, and recovery ownership are preserved.

`security:doctor` now reports a read-only **Dependency snapshot preflight** result. The doctor and backup commands share sanitized categories with the worker's snapshot failure messages.

On production-configured installations, the doctor also checks runtime dependency modes, ownership, filesystem device and hard links using the worker's permission rules. A stopped permission check records a sanitized category. Correct the reported issue and obtain a fresh preview and approval before another operation.

## Case Management acceptance of `4733ca7`

The operator tested commit `4733ca7999ecaf369b926788ef7967d27cb04ca7` on the production-configured local Case Management Application. Operation `54730e22-3cb4-400a-a560-24c7242486c2` completed with worker exit 0 in approximately 36 seconds. It upgraded 22 packages, reducing Composer advisories from 93 to 0. The backup with the same ID was verified. Baseline and post-update application health checks passed with exit 0. Automatic recovery was unnecessary, and the original implicit Composer symlink configuration was preserved.

An earlier attempt on that commit stopped after backup verification because group-write permissions remained on runtime dependencies. Correcting the affected entries' write bits allowed a newly approved operation to complete. The end-to-end result applies to `4733ca7`. The later doctor and diagnostics changes are verified in package fixtures and await local confirmation.

## Candidate acceptance

Install the reviewed development commit on the existing non-production Case Management instance using a targeted Auditor-only Composer update. Keep the original Composer manifest and lockfile and preserve the installed dependency mode. With the same nine path packages and as the configured maintenance account, run:

```sh
php artisan security:doctor
php artisan security:backup-check
php artisan security:fix --composer
```

Record the snapshot preflight and runtime permission rows and confirm that backup compatibility passes without creating a backup and that these checks leave the Composer manifests and installed dependencies unchanged. A clean audit can leave no actionable preview. Keep any earlier failed operation and its evidence. A full remediation run requires separate operator approval.

See [production snapshot compatibility](production-remediation.md#check-dependency-snapshot-compatibility) and [troubleshooting](troubleshooting.md#composer-path-package-links).
