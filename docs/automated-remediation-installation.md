# Automated remediation installation

Development candidate for a dedicated nonproduction Linux systemd host. Production remediation remains unsupported. Real host validation is deferred to deployment testing; this procedure is not a claim of host compatibility.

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

## Application and activation

Publish the package configuration, run migrations, enable remediation and orchestration explicitly in the package configuration, set orchestration.service_uid to the numeric remediation account UID, and refresh Laravel's configuration cache. Use file maintenance mode and the database queue and failed-job storage required by the package. Configure the audit and remediation gates for authorized administrators.

Start the guarded workloads normally. Then:

```bash
sudo systemctl start security-auditor-controller.service
sudo -u remediation-user /usr/bin/php /var/www/test-app/artisan security:remediate --check
```

Only after successful preflight and review of the dedicated host configuration:

```bash
sudo systemctl enable security-auditor-controller.service
sudo systemctl enable --now security-auditor-remediation.timer
systemctl list-timers security-auditor-remediation.timer
```

The dashboard should report recently verified readiness after the service runs successfully. Submit a fresh preview and approve remediation from the dashboard. No manual queue worker is required for orchestration.

## Diagnostics and recovery

Inspect systemctl status and journalctl for security-auditor-controller.service and security-auditor-remediation.service. An unresolved operation requires independent recovery review. Do not delete the journal, admission state, lock, or maintenance markers to force a restart. Disable the timer to prevent future requests; this does not cancel an active operation. Manual remediation is not a fallback for unresolved orchestration.

The installer does not configure arbitrary web servers, create accounts, change application ownership, or certify the host topology. These remain administrator responsibilities.
