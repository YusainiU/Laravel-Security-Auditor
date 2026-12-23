# Laravel Security Auditor v1.0.2

This maintenance release supports dependency snapshots for validated local Composer packages that Composer symlinks by default. It accepts omitted `options.symlink` and supported wildcard path repositories after checking the installed link target, package identity and unique relative path lock entry. The snapshot format, checksums and recovery ownership are preserved.

`security:doctor` reports a read-only **Dependency snapshot preflight** and, on production-configured installations, checks runtime dependency modes, ownership, filesystem device and hard links using the worker's permission rules. The doctor, backup commands and workers report sanitized failure categories. If an operation stops before mutation, correct the reported issue and obtain a fresh preview and approval for a new operation.

## Install or upgrade

Run these commands from a backed-up Laravel development checkout. For a fresh installation, configure the trusted Composer repository first if your application cannot already resolve the package.

```sh
composer config repositories.security-auditor git https://github.com/YusainiU/Laravel-Security-Auditor.git
```

The same exact version constraint upgrades v1.0.0, v1.0.1 and pinned development candidates. If you added a temporary repository solely for testing a candidate, remove that entry first. For example, run `composer config --unset repositories.auditor-preview` if it is named `auditor-preview`. Keep the normal trusted repository. Preserve `--dev` if the package is currently in `require-dev`, or add `--update-no-dev` for an existing installation that excludes development dependencies.

```sh
composer require 'simplydigital/laravel-security-auditor:1.0.2' --dry-run
```

After reviewing and accepting the dry run, install and verify the release.

```sh
composer require 'simplydigital/laravel-security-auditor:1.0.2'
composer show --locked simplydigital/laravel-security-auditor
composer check-platform-reqs
php artisan security:doctor
```

Confirm the lockfile contains only expected changes. This release adds no migration or published configuration keys. Preserve installation-specific settings, backups, and remediation history. Follow the [installation and upgrade guide](installation-and-upgrade.md#upgrade-an-existing-installation) and the [production remediation guide](production-remediation.md) before authorizing any production operation.

## Local Case Management Application acceptance

- **Final candidate `9c7e33bd4bbdbb6e651cc8de091a8ed8d6a651dc`.** The operator installed the exact commit using a targeted Auditor-only Composer update and confirmed all other locked package entries stayed unchanged. Dependency snapshot preflight, runtime dependency permissions and ownership, backup compatibility and the application database health check passed. Composer audit reported zero vulnerabilities, the preview had no actionable records, and the live recovery marker was clear.
- **Earlier candidate `4733ca7999ecaf369b926788ef7967d27cb04ca7`.** On the same production-configured local application, a full remediation upgraded 22 packages and reduced reported Composer advisories from 93 to zero in approximately 36 seconds. The worker exited 0, its backup verified, and baseline and post-update application health checks passed. The original implicit Composer symlink configuration was preserved. This was the end-to-end remediation run. The final candidate checks exercised installation and diagnostics.

See [snapshot compatibility](production-remediation.md#check-dependency-snapshot-compatibility), [runtime permissions](production-remediation.md#check-runtime-dependency-permissions) and [Composer path package troubleshooting](troubleshooting.md#composer-path-package-links).
