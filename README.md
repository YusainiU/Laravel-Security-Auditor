# Laravel Security Auditor

Audit a Laravel application's locked Composer and npm dependencies from Artisan or an optional Livewire dashboard. Review findings by package, preview fixes and verify the outcome with a fresh audit.

Production audits are available by default. The Version 1.0 development branch adds opt-in [production Composer remediation](docs/production-remediation.md) and a reviewed deployment workflow for npm updates. Published tags predate this capability.

## Start here

Follow [installation and upgrade](docs/installation-and-upgrade.md) from the Laravel application directory containing `artisan`. Use PHP ^8.3 subject to the host's Laravel 12 or 13 requirements, Composer with locked audit support, and Node.js and npm for npm projects. Livewire 4 is optional. No controller, systemd service or native transport is needed to audit.

```sh
php artisan security:audit --composer
php artisan security:audit --npm
```

You can combine both flags. The CLI returns 0 for clean or not applicable, 1 for findings and 2 for incomplete checks. Investigate incomplete checks before relying on any results. With no flags the command also inspects the PHP runtime and returns 2 because it cannot verify PHP CVE status.

The scanners contact configured advisory services. Review repository access and registry disclosure policies for private dependencies. Keep authentication files and caches private to the executing account.

## Review and remedy findings

| Capability | Composer | npm |
|---|---|---|
| Audit input | composer.lock | package.json and package-lock.json |
| Preview | `php artisan security:fix --composer` | `php artisan security:fix --npm` |
| [Isolated CI proposal](docs/update-proposals.md) | Resolve composer.lock | Resolve package-lock.json |
| Apply reviewed updates | Dedicated worker for administrator-approved updates | Reviewed application release |
| Recovery | Verified Composer manifests and dependency snapshots | Host release and asset backups required |

Both CLI previews are dry runs and can populate caches. Apply through the reviewed worker or release workflow. Review recognized Composer operations on the [dashboard](docs/web-dashboard.md) and npm's reported fixes in the audit results. Check for remaining findings after any change.

For a non-production Composer change, follow the [dedicated worker procedure](docs/web-dashboard.md#non-production-background-workflow). Prepare [backups](docs/backup-and-recovery.md), approve the exact preview and coordinate a maintenance window. Keep the web account unable to modify source and dependencies. Never switch modes or clear evidence to work around an unresolved operation.

Use the [production guide](docs/production-remediation.md) for optional Composer activation, approved scheduling, health checks and recovery. Standard Laravel web sessions can use configured administrator IDs and the bundled database health check. Existing applications can supply their own gates and health command. Follow the [update proposal guide](docs/update-proposals.md) to prepare reviewed Composer and npm lockfile changes in CI and the [CLI guide](docs/cli-reference.md#scheduled-audits) to schedule audits.

## Reference

- [Configuration](docs/environment.md) and [Artisan commands](docs/cli-reference.md)
- [Dashboard permissions and worker](docs/web-dashboard.md)
- [Backup, rollback and recovery](docs/backup-and-recovery.md)
- [Compatibility evidence](docs/compatibility.md) and [troubleshooting](docs/troubleshooting.md)
- [Security policy](SECURITY.md), [trust boundaries](docs/security-architecture.md) and [changelog](CHANGELOG.md)

Dedicated [host orchestration](docs/automated-remediation-installation.md) and [legacy retirement](docs/legacy-orchestration-retirement.md) are experimental. Leave them disabled for ordinary installations. The [historical README](https://github.com/YusainiU/Laravel-Security-Auditor/blob/a0210c239c0e3ff2bb77d79f743390b5679d7793/README.md) preserves earlier procedures and acceptance records for reference.

## Licence

[GPL-3.0-or-later](LICENSE)
