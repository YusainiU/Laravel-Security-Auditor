# Automated remediation installation

Development candidate for a dedicated nonproduction Linux systemd host. Production remediation remains unsupported. Disposable WSL acceptance covered controlled Composer mutation, workload restoration and WSL distro restart recovery. Review the [recorded acceptance scope](infrastructure-acceptance.md) before validating another host. Enable the timer only on an explicitly approved and accepted non-production installation for which the configured controller, deployment service and guarded workloads are still provisioned. The [Version 1.0 acceptance record](production-acceptance.md) covers the separate Legal Desk updater.

## One-time administrator setup

Use a reviewed, trusted checkout outside application-user write access. Build the native transport from that checkout using cargo build --locked --release in native/host-transport. Review the binary and source before executing the installer as root.

Create a dedicated nonroot remediation account with application dependency and storage permissions. The web account must not have those mutation permissions. From the trusted checkout run:

```bash
sudo bash infrastructure/install.sh /var/www/test-app remediation-user remediation-group /absolute/path/to/host-transport
```

The installer stages files only. It refuses existing installations and recovery directories; do not delete these to bypass the refusal.

## Private runtime directories

Before preflight, provision these five directories for the dedicated remediation identity. Defaults are relative to the application root, but configured overrides must be absolute paths on the actual host, not paths copied from another deployment.

| Directory under storage/app/security-auditor | Purpose |
| --- | --- |
| composer | COMPOSER_HOME |
| composer-cache | COMPOSER_CACHE_DIR |
| npm-cache | npm_config_cache |
| backups | Recovery backups |
| live-recovery | Durable recovery marker |

Each must be owned by the remediation account, writable and traversable by it, with mode 0700 and no symlink components. Check ancestor traversal. For a fresh installation only, after reviewing the paths:

```bash
APP=/var/www/test-app
BASE="$APP/storage/app/security-auditor"
for name in composer composer-cache npm-cache backups live-recovery; do
    sudo install -d -o remediation-user -g remediation-group -m 0700 "$BASE/$name"
done
```

For an existing installation, stop scheduled remediation and inspect recovery state and existing contents before changing ownership or ACLs. Preserve all recovery evidence; never delete pending.json to pass preflight. Existing ACLs and inherited default ACLs must be reviewed. A successful doctor check alone does not establish that the recovery workspace meets the stricter coordinator requirements.

Before the first preflight, provision the application deployment lock at `storage/app/security-auditor/deployment.lock`. Use a regular file writable by the remediation identity with a stable inode and protected parent directory. Create it only while deployment and remediation are idle and only if it is absent. Preserve the existing lock file on subsequent runs. See the [shared deployment lock requirements](environment.md#sa-445-shared-deployment-lock).

Dashboard audit and remediation accounts must use separate private Composer and npm runtime directories. Configure SECURITY_AUDITOR_COMPOSER_HOME, SECURITY_AUDITOR_COMPOSER_CACHE_DIR and SECURITY_AUDITOR_NPM_CACHE per execution identity (for example via service environment overrides with uncached Laravel configuration). Verify effective paths under both accounts; a shared cached configuration can defeat these overrides. Do not grant the dashboard access to the remediation account's private directories or credentials. Backup dashboard access must be separately verified; do not weaken backup or recovery permissions to make it work.

Run security:doctor and security:remediate --check as the remediation identity with the service's actual PATH and environment. Verify normal dashboard audits independently before activation.

## Workload inventory

Configure every competing workload as a dedicated nonroot systemd service in system.slice, with KillMode=control-group, Delegate=no, no socket/timer activation, and no competing unmanaged entry points. Preserve the actual foreground executable and arguments. Example service directives:

```ini
ExecCondition=/usr/bin/python3 -E -s /usr/local/libexec/security-auditor/admission-check.py
ExecStart=/usr/bin/python3 -E -s /usr/local/libexec/security-auditor/workload-guard.py /absolute/foreground/executable
```

When using a drop-in, reset existing ExecStart and ExecCondition lists before replacing them. Do not apply this example blindly to shared Apache, PHP-FPM, database or system services. All deployments must honor the same exclusion contract. Workloads must retain the inherited lock descriptor. Stop competing workloads before provisioning; restart only after the profile is created.

```bash
sudo systemctl daemon-reload
sudo /usr/bin/python3 -E -s /usr/local/libexec/security-auditor/provision.py --confirm-dedicated-host app-web.service app-worker.service
```

Replace the example service names with the complete reviewed inventory. The provisioning command is fresh-install only.

## Dependency access

Use the canonical application path as the remediation service's WorkingDirectory. Composer install inherits the existing vendor directory's group and other read/traverse scope, with group and other writes masked. The manifest-only update uses the service's private umask. On a group-only installation, use a shared dependency group and configure group inheritance on the dependency directories. Keep Composer, backup and recovery directories private.

The controller checks manifests and the dependency tree under the configured UID, GID and supplementary groups of each provisioned workload. It runs the filesystem check before mutation, again before recording successful remediation, and after a failed update is restored. The check runs with the controller's filesystem view. Workload-specific mount restrictions or further credential changes inside a workload require separate host validation.

The controller service declares `AmbientCapabilities=CAP_SETUID CAP_SETGID` so it can start a probe under a workload account. It checks both effective capabilities before opening its socket. Some service environments, including the WSL acceptance installation, omitted effective `CAP_SETUID` with the previous unit template. Keep `NoNewPrivileges=yes` and preserve any held operation before applying a unit update.

For an existing installation, review and deploy the updated controller files and rebuild the native transport together with the package update. Keep the timer disabled during the update and preserve existing admission and recovery state.

## Application and activation

Publish the package configuration, run migrations, enable remediation and orchestration explicitly in the package configuration, set orchestration.service_uid to the numeric remediation account UID, and refresh Laravel's configuration cache. Use file maintenance mode and the database queue and failed-job storage required by the package. Configure the audit and remediation gates for authorized administrators.

Start the guarded workloads normally. Then:

```bash
sudo systemctl start security-auditor-controller.service
sudo -u remediation-user /usr/bin/php /var/www/test-app/artisan security:remediate --check
```

## Target-host acceptance before scheduled activation

Keep the remediation timer disabled throughout acceptance. A manual rehearsal can run the coordinator service once on an approved disposable copy. Use the same workload identities, service definitions, dependency layout and relevant systemd restrictions as the target.

1. Account for all entry points that can access dependencies during remediation. Include web and queue services, scheduled jobs and deployment hooks. For WSL, stop any competing unmanaged `composer run dev` process before rehearsing the guarded topology.
2. When isolated application tests are enabled, set `SECURITY_AUDITOR_TEST_TIMEOUT` to 1–120 seconds. On the development branch, `verification_preflight_failed` means the coordinator refused the application verification setup before claiming a request. Run `security:remediate --check` and `security:remediate --inspect-request` as the remediation identity with the service's working directory and environment. Verify backup compatibility and record the workload state and application health before the rehearsal.
3. Approve one synthetic Composer update on the disposable copy. Confirm that request inspection identifies it, then start `security-auditor-remediation.service` once. Record the service result, exact package version, dependency readability under the workload identities, maintenance state and application health. Confirm that previously inactive workloads stayed stopped. Compare the observed controller exchange times with the 27-second controller and 30-second transport limits.
4. Rehearse an interrupted release in a separate disposable run. Agree on the restart scope in advance. If the deployment requires physical-reboot recovery, use a physical reboot in the rehearsal. After restart, verify that the same operation, application revision and admission barrier survived. Follow the recovery procedure below only if the evidence supports an already authorized release. Verify that restoration and exact-revision reconciliation settle both host and application state.
5. Record the candidate revision, inventory, results and unresolved findings for activation review. Keep scheduled activation separate from the rehearsal and obtain operator approval before enabling the timer.

A successful coordinator run with no pending request publishes dashboard readiness briefly. Orchestration uses the coordinator service to claim an approved request. No manual queue worker is required for orchestration.

For disposable WSL rehearsals, keep one foreground WSL session open from guarded workload startup through result verification. An idle distro can stop even with systemd services active. If the distro has stopped, check application lifecycle evidence and current unit state before starting the guarded workloads and controller. [Microsoft WSL systemd documentation](https://learn.microsoft.com/en-us/windows/wsl/systemd#how-does-enabling-systemd-affect-wsl-architecture)

## Diagnostics and recovery

Inspect systemctl status and journalctl for security-auditor-controller.service and security-auditor-remediation.service. An unresolved operation requires independent recovery review. Do not delete the journal, admission state, lock, or maintenance markers to force a restart. Disable the timer to prevent future requests; this does not cancel an active operation. Manual remediation is not a fallback for unresolved orchestration.

If controller release is interrupted on an approved dedicated systemd host, preserve the application row and controller journal. The installed offline `recover-release.py` helper is for an already authorized release, with the controller and timer stopped and unguarded workloads excluded. It can finish from matching restoration evidence and live workload readiness. With the development fix, if all managed workloads are stopped after reboot and the operation still owns the admission barrier, the helper uses controlled startup for the previously active units and checks readiness before confirming release. Uncertain evidence requires manual review. Once the controller positively confirms release, use the application's `security:orchestration-reconcile` command with the exact operation and revision. See the [CLI reference](cli-reference.md).

### Completed updates awaiting release review

For an independently decommissioned legacy installation, see the optional [retirement procedure](legacy-orchestration-retirement.md). Retirement retains the admission hold.

A completed Composer update and passing application tests do not establish that the guarded workloads restarted. Check the original workload journals for startup failures, including dependency read or directory traversal errors under each workload identity. Match the controller journal, admission state and restoration evidence to the same operation and host. An absent Laravel maintenance file alone cannot prove release.

A controller journal in `releasing` can coexist with admission in `review_required`. Matching `blocked.json` and `<operation>.restoring.json` show which workloads the controller intended to restore. They do not prove readiness or completed restoration. Unless release is already confirmed, the offline helper requires admission in `restoring` for the same operation. Admission in `review_required` has no supported outgoing transition. Preserve archived records separately from any replacement controller. Never copy them into the active installation or run recovery against another host's workloads.

A verified pre-update backup establishes snapshot integrity. An absent pending marker only describes the recovery directory at inspection time. Neither establishes the post-update dependency identity or a successful host release.

For a completed update, `security:orchestration-reconcile` requires both `release_fingerprint` and `release_vendor_digest` in the original remediation verification record. They must match the current manifests and dependency tree. An older record containing only successful baseline and post-update checks cannot be reconciled by this command. Preserve the active operation and recovery evidence for independent review. Never backfill missing digests from the current installation, reuse another host's release evidence or use rollback history acknowledgement to clear an orchestration.

An unresolved operation takes precedence over coordinator freshness. After supported settlement and target-host acceptance, the dashboard requires a successful coordinator observation (`no_request` or `completed`) less than 90 seconds old. A preflight check alone does not publish that observation. Run a fresh preview under the authorized account before submitting.

The installer does not configure arbitrary web servers, create accounts, change application ownership, or certify the host topology. These remain administrator responsibilities.

## Offline infrastructure maintenance checks

Keep the timer disabled. Stop the controller, remediation service, and every provisioned workload before checking eligibility for an infrastructure refresh or retirement. Exclude other entry points and deployment activity throughout the maintenance window. Use the existing installation's trusted controller scripts and run the Artisan check as the configured remediation account.

```bash
sudo /usr/bin/python3 -I /usr/local/libexec/security-auditor/lifecycle-check.py
sudo -u remediation-user /usr/bin/php /absolute/application/path/artisan security:orchestration-lifecycle-check
```

Both checks must pass. The host check verifies the prepared topology, a disabled timer, stopped workloads, matching admission and controller evidence, and a lock available for exclusive acquisition. The application check refuses pending or unresolved requests, maintenance mode, pending recovery markers, unresolved history, and any dedicated queue or failed-job records. These are point-in-time checks. Hold the maintenance window until the authorized work has finished.

The fresh installer refuses an existing installation. For a settled dedicated installation, perform a controller runtime refresh from a reviewed root-owned candidate source in a protected path such as `/usr/local/src`. Install the compatible application package separately so the application lifecycle command is available. The runtime refresh replaces only the controller code and native transport. It archives the old runtime under `/var/backups` and preserves unit definitions, journal and admission state. Review any required unit changes separately before starting services.

```bash
sudo /usr/bin/python3 -I /usr/local/src/auditor-candidate/infrastructure/controller/maintain.py refresh \
  /usr/local/src/auditor-candidate/infrastructure/controller \
  /usr/local/src/auditor-candidate/host-transport
```

For offline retirement, use the installed helper. Retirement archives the Auditor and provisioned workload units, their local drop-ins, controller runtime, and durable host evidence. It leaves the application, its database, and dependency backups in place. Units must be local and disabled or static. External or enabled unit definitions require independent review. The archive and moved paths must be on the same filesystem.

```bash
sudo /usr/bin/python3 -I /usr/local/libexec/security-auditor/maintain.py retire
```

Both actions hold the controller and workload locks while applying changes, recheck application eligibility as the remediation identity, and leave services stopped. Preserve the archive and its inventory. If maintenance is interrupted, review the inventory and actual paths before any retry. A refused check requires investigation before infrastructure changes.

## Release candidate troubleshooting

- Use the actual service PATH, including a trusted Node/npm installation if required. Do not rely on an interactive shell's NVM environment.
- Initialize Composer repository access and check GitHub quota separately under each execution identity using security:composer-repository --initialize, security:composer-doctor and security:github-quota. Provision only necessary read credentials in each private Composer home; never copy broad personal tokens or expose auth.json contents.
- A successful no-request coordinator run publishes readiness for 90 seconds; --check alone does not publish it. Preview approvals expire after five minutes. With the timer disabled, inspect requests before starting the service; never start it merely to refresh readiness when a request exists.
- Run package migrations on upgrade. The rc.2 scanner migration widens the history column to 64 characters. A history_registration warning can indicate a failed history insert; inspect schema and history before retrying. Fixed stage logs intentionally omit exception details.
- Run security:backup-check, security:backup-create and security:backup-verify <id> under the remediation identity. A manually copied migration may inherit a restrictive ACL mask; verify read access to that file without recursively relaxing permissions. A dependency snapshot is not a complete application or database backup.
- The disposable WSL acceptance established controlled mutation and recovery for its guarded services. Shared Apache/PHP-FPM processes and unmanaged entry points require independent review. Keep the timer disabled during acceptance.
