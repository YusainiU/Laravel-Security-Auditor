# Laravel Security Auditor

Audit locked Composer and npm dependencies in Laravel 12 and 13 from Artisan or an optional Livewire 4 dashboard. Review advisory findings, preview dependency changes and run a fresh audit after deployment.

## Get started

Follow [installation and upgrade](docs/installation-and-upgrade.md), then run these commands from your Laravel application directory.

```sh
php artisan security:audit --composer
php artisan security:audit --npm
```

Use the npm command for projects with a package lockfile. Exit 0 means clean or not applicable, 1 means findings, and 2 means incomplete. Pass the dependency flags explicitly for scheduled audits. Running without flags also inspects the PHP runtime, which cannot verify PHP CVE status.

## Remediate findings

- **Composer.** Review the exact update plan in the dashboard. [Production remediation](docs/production-remediation.md) requires opt-in, administrator approval and a dedicated maintenance account. Scheduled execution consumes previously approved work during an application-controlled maintenance window.
- **npm.** Prepare and review a [lockfile proposal](docs/advanced/update-proposals.md). The application builds, deploys and recovers the approved release using its own release workflow.
- **Recovery.** Verify a [Composer dependency backup](docs/backup-and-recovery.md) and retain separate application, database and frontend backups.

The [dashboard and worker guide](docs/web-dashboard.md) covers permissions and non-production execution. The Artisan fix commands preview changes only.

## Documentation

- [Configuration](docs/environment.md), [compatibility](docs/compatibility.md) and [Artisan commands](docs/cli-reference.md)
- [Production application integration](docs/production-applications.md) and [troubleshooting](docs/troubleshooting.md)
- [Proposed v1.0.3 reliability update](docs/RELEASE-v1.0.3.md) and [held-operation review](docs/backup-and-recovery.md#review-a-verified-pre-mutation-permission-stop)
- [Security architecture](docs/security-architecture.md), [security policy](SECURITY.md) and [v1.0.2 release notes](docs/RELEASE-v1.0.2.md)

The systemd coordinator and native transport, legacy retirement, external recovery utility, signed execution helper and isolated application test runner are experimental. Use the standard installation and production workflows above. See [experimental recovery guidance](docs/backup-and-recovery.md#experimental-recovery) if an existing operation is unresolved.

[GPL-3.0-or-later](LICENSE)
