# Backup and recovery

The supported development workflow protects Composer dependencies. Back up application code, database, configuration, npm lockfile and built frontend assets through the host's established release process. The package cannot restore those from a Composer snapshot. For production Composer snapshots, automatic recovery and release-level restoration, follow the [production runbook](production-remediation.md#failed-updates-and-recovery).

## Verify the recovery point

Use a dedicated non-root worker account on an isolated non-production host. Provision its private storage and the deployment lock as described in [configuration](environment.md). Keep deployment tools and competing writers stopped. Use the same application path and account for each command.

```sh
php artisan security:backup-check
php artisan security:backup-create
php artisan security:backup-verify BACKUP_ID
```

Replace BACKUP_ID with the returned identifier. Verify the manifests and the complete dependency snapshot, including supported linked packages. Local checksums detect changes but do not prove origin. Restrict access to trusted accounts and keep independent protected backups. Never make a private backup world-readable for dashboard access.

`php artisan security:backup-restore BACKUP_ID --stage-only` prepares an offline copy for inspection. It leaves installed dependencies unchanged. Never execute staged code.

## Controlled rollback

1. Confirm no active job, held orchestration or unresolved recovery. Keep the [dedicated worker](web-dashboard.md#non-production-background-workflow) stopped during submission. Require the host's audit, remediation and separate rollback permissions. Enable rollback only in a backed-up non-production application.
2. In Backup Management, preview the selected verified backup. Review package versions and the risk of reintroducing vulnerabilities. Approve only the intended change.
3. Establish operator-owned file maintenance and quiesce competing processes before starting the dedicated worker. It rechecks authorization, creates a safety backup and verifies the installed result. When application verification is enabled, both update and rollback require a passing baseline and post-change tests.
4. Check history, manifests, installed versions, platform requirements, fresh audit results and application health independently. A completed rollback can reintroduce vulnerable versions. Do not deploy them.

## Interrupted or failed operation

Preserve maintenance ownership, the pending recovery marker, original files, locks, database history and backup directories. Keep competing processes stopped. Never blindly retry, remove a marker or reopen another operator's maintenance session. Follow [recovery inspection](cli-reference.md#backups-and-recovery) with the appropriate administrator. [External recovery](external-recovery.md) has separate prerequisites. Acknowledgement preserves a historical decision and cannot establish successful restoration.

Preview retention with `php artisan security:backup-cleanup`. Review protected backups before considering any deletion. Never delete recovery evidence to make another operation eligible.
