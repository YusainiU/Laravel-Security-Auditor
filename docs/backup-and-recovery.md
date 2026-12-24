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

## Review a verified pre-mutation permission stop

Use this procedure when an older Composer worker rejected unsafe runtime write bits after recording a verified backup, but history stayed `running` with no terminal message or finish time. The worker's cached status can help locate the incident. Establish what actually happened from the retained evidence and the worker, deployment and maintenance records before acknowledging it.

1. Hold ingress, scheduled jobs, deployments, queue consumers, and every process capable of writing dependencies or resubmitting jobs. Preserve the existing file maintenance marker and confirm its ownership. Hold the same maintenance window throughout the review. Use the configured non-root maintenance account and the installation's existing deployment lock and persistent cache.
2. Back up the current application, original dependency and linked-package trees, database and private Auditor evidence independently. Record the exact operation ID, worker identity and timeline in a private incident record. Confirm from trusted operational records that this was a permission refusal before mutation, and that no recovery marker, transaction, restore or competing deployment was removed or hidden. Confirm the dedicated database queue has no pending, delayed or reserved jobs and that no failed-job replay, scheduler or alternate consumer can enqueue or execute the approval again.
3. Keep `composer.json`, `composer.lock`, `vendor`, linked packages and their modes as they were when the operation stopped. Inspect the associated backup before changing permissions or installing the package. The review requires matching bytes and inventoried permission bits and must still reproduce unsafe group or world write access. It refuses original owner, filesystem or hard-link problems and ambiguous or missing evidence.
4. If the corrected code is already present and the tree still matches, run the installed Artisan commands below. Otherwise use the [staged candidate procedure](#review-from-a-staged-candidate) before changing live Composer inputs.

    ```bash
    operation_id=58a8b86b-1ac4-4cf0-8891-eff1c0f8f7a7
    php artisan security:recovery-reconcile "$operation_id" --confirm-quiesced --inspect-pre-mutation
    # Set this to the actual reviewed incident or change record.
    incident_reference=INC-123
    php artisan security:recovery-reconcile "$operation_id" --confirm-quiesced \
      --acknowledge-pre-mutation="$incident_reference"
    ```

5. Inspect the durable history. It must show `stopped`, the same backup ID, a finish time and a `pre_mutation_review` entry with the previous state, operator UID, incident reference, backup digest and fresh health result. Preserve the old worker log and backup. A refusal leaves the protective hold in place. If a marker or transaction exists, use the interrupted recovery procedure above and keep the application held.
6. With the operation settled, correct the affected modes through the deployment process. Preserve necessary read/traverse and executable bits, verify owner and group, and keep the web account read-only for source and dependencies. Run the doctor under the maintenance identity. Rebuild the caches for both accounts if upgrading, and run the configured health check and independent served-application smoke tests before releasing traffic. Any later remediation needs a new preview and explicit approval.

### Review from a staged candidate

Deploying the corrected package changes the application's Composer files and installed inventory. For a held v1.0.2 application, stage the owner-approved release or exact candidate in a private directory outside the application and its Composer path repositories. Verify its revision and file integrity. From the held application root, with the maintenance account's established environment and cache:

```bash
auditor_candidate=/absolute/private/path/to/verified/auditor-source
auditor_migration="$auditor_candidate/database/migrations/2026_12_24_000001_widen_security_auditor_remediation_message.php"
php artisan migrate --force --pretend --realpath --path="$auditor_migration"
# After database backup and review of the targeted migration:
php artisan migrate --force --realpath --path="$auditor_migration"
php "$auditor_candidate/bin/security-auditor-held-review" "$operation_id" \
  --confirm-quiesced --inspect-pre-mutation
# After reviewing the evidence and independently confirming health:
php "$auditor_candidate/bin/security-auditor-held-review" "$operation_id" \
  --confirm-quiesced --acknowledge-pre-mutation="$incident_reference"
```

The CLI wrapper loads the reviewed package code for these two operations against the application's existing database, maintenance window and dependency tree. Laravel's migration ledger records the targeted migration so the later normal upgrade recognizes it. If the tree has already changed or an independent incident timeline is unavailable, keep the hold and use the appropriate recovery review.
