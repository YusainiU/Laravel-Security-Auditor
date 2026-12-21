# Backup and recovery

Composer snapshots protect the Composer manifests and dependency tree. Use the application's established backup and release process for code, database, configuration, npm lockfile and built frontend assets. For production Composer snapshots, automatic recovery and release-level restoration, follow the [production runbook](production-remediation.md#failed-updates-and-recovery).

## Verify the recovery point

Use a dedicated non-root worker account for a standalone backup. Rehearse recovery on an isolated non-production host. Provision its private storage and the deployment lock as described in [configuration](environment.md). Keep deployment tools and competing writers stopped. Use the same application path and account for each command.

```sh
php artisan security:backup-check
php artisan security:backup-create
php artisan security:backup-verify BACKUP_ID
```

Replace BACKUP_ID with the returned identifier. Verify the manifests and the complete dependency snapshot. The default `vendor` layout supports exact relative links to locked Composer path packages under `packages/`. Other links, custom vendor paths and special files are unsupported. Legacy manifest-only and partial backups cannot pass full verification. Local checksums detect changes. Establish provenance separately and keep independent protected backups. Never make a private backup world-readable for dashboard access. A saved verification result is historical evidence. Verify again before recovery.

`php artisan security:backup-restore BACKUP_ID --stage-only` prepares an offline copy for inspection. Run as the non-root backup owner outside production. It requires a bootable Artisan and leaves live dependencies unchanged. It restores supported permission modes. Ownership, ACLs and extended attributes must be handled separately. Staged copies live under the private `storage/app/security-auditor/restore-staging` directory. Allow space for successful or partial staging. Never execute staged code or move the staged copy into the live tree.

## Controlled rollback

The steps below apply outside production. The [production runbook](production-remediation.md) describes the additional rollback gates, private backup access and maintenance worker required in production.

1. Confirm no active job, held orchestration or unresolved recovery. Keep the [dedicated worker](web-dashboard.md#non-production-background-workflow) stopped during submission. Require the host's audit, remediation and separate rollback permissions. Enable rollback only in a backed-up non-production application.
2. In Backup Management, preview the selected verified backup. Review package versions and the risk of reintroducing vulnerabilities. Approve only the intended change.
3. Establish operator-owned file maintenance and quiesce competing processes before starting the dedicated worker. It rechecks authorization, creates a safety backup and verifies the installed result. When application verification is enabled, both update and rollback require a passing baseline and post-change tests.
4. Check history, manifests, installed versions, platform requirements, fresh audit results and application health independently. A completed rollback can reintroduce vulnerable versions. Do not deploy them.

## Interrupted or failed operation

Preserve maintenance ownership, the pending recovery marker, original files, locks, database history and backup directories. Keep competing processes stopped. Never blindly retry, remove a marker or reopen another operator's maintenance session. Follow the [production recovery runbook](production-remediation.md#failed-updates-and-recovery) for a production recovery hold. Use [Artisan evidence inspection](cli-reference.md#backups-and-recovery) where the application can still boot and there is finalized recovery evidence to inspect. Keep the application held if the evidence is missing or ambiguous.

## Deletion and retention

Use `php artisan security:backup-delete BACKUP_ID` as the non-root backup owner to delete one backup interactively under the deployment lock. Normal deletion requires another freshly verified full snapshot. A separate confirmation can override that minimum for manual deletion. Keep an independent verified recovery copy and preserve protected backups, pending recovery and history. An interrupted deletion can leave a partial backup.

Preview retention with `php artisan security:backup-cleanup`. The database policy is disabled by default. Its initial targets are 30 days, 10 backups and 2 GiB, with a minimum of two verified snapshots. The optional Backup Management form requires all three audit, remediation and rollback gates outside production. Keep backup directories private if the web identity cannot safely inspect them. An enabled policy runs daily at 03:00 in the application's timezone when its scheduler runs. Manual execution uses `--apply` outside production only. Automatic cleanup rechecks current settings and the minimum verified recovery points under the lock. Targets are best effort. Never delete recovery evidence to make another operation eligible.

## Experimental recovery

- **External utility.** Use only on a separately isolated non-production host. Keep traffic and writers stopped, retain the original file maintenance state, and use a trusted launcher installed outside the application. Inspection or staging does not clear an operation. A confirmed restore is a separate action. Verify the restored runtime and reconcile history and the exact reserved job before reopening. On an eligible local or testing installation, `security:recovery-reconcile` uses `--record-recovery` to record verified recovery, `--remove-job=ID` to remove the exact matching reserved database job, and `--finish-review` to finish review after the audit lock expires. Existing locks must expire naturally. If Artisan cannot boot or evidence is ambiguous, preserve all trees and evidence and use the independently verified recovery plan. See the [v1.0.0 external recovery procedure](https://github.com/YusainiU/Laravel-Security-Auditor/blob/v1.0.0/docs/external-recovery.md#experimental-v6-restoration-isolated-non-production-testing-only).
- **Experimental host orchestration.** Keep the timer disabled and preserve the admission hold, locks, maintenance identity, application history and controller journals. Independently verify matching operation and workload release evidence. Reconcile only the exact operation and revision after positively confirmed release. Never backfill missing digests, reuse another host's records, or switch to manual execution to bypass a hold. Follow [v1.0.0 host release recovery](https://github.com/YusainiU/Laravel-Security-Auditor/blob/v1.0.0/docs/automated-remediation-installation.md#diagnostics-and-recovery).
- **Legacy retirement and stopped rollbacks.** Legacy retirement records an independently reviewed terminal state and leaves admission blocked, with the active slot and protected backups retained. See the [v1.0.0 retirement procedure](https://github.com/YusainiU/Laravel-Security-Auditor/blob/v1.0.0/docs/legacy-orchestration-retirement.md). A historical rollback acknowledgement records operator review against the original message and a verified baseline. It cannot establish restoration, authorize service reopening or settle a host operation. See the [v1.0.0 acknowledgement procedure](https://github.com/YusainiU/Laravel-Security-Auditor/blob/v1.0.0/docs/cli-reference.md#orchestration-review).
