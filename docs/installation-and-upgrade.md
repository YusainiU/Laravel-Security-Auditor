# Installation and upgrade

## Install for auditing

Run commands in a backed-up development checkout of the Laravel host, alongside `artisan` and the application's lockfile. Use a non-root account. The package requires PHP ^8.3 and Illuminate 12 or 13 subject to the host's constraints. Install Composer with locked audit support and, for npm projects, working Node.js and npm executables. Run audits with the same trusted executables and private caches you will use in service.

The public stable tag is v0.3.0. The v0.4.0-rc.5 tag is a prerelease. This branch's corrections are unpublished. In particular, older tags can report malformed npm totals as clean. Independently check npm results before relying on those versions. Do not request Version 1.0 until it is published.

For a **new installation** using the stable line, add the VCS repository only if the host does not already resolve the package. Review the dry run and dependency changes first.

```sh
composer config repositories.security-auditor vcs https://github.com/YusainiU/Laravel-Security-Auditor.git
composer require 'simplydigital/laravel-security-auditor:^0.3.0' --dry-run
```

After approving those changes in the development checkout, install and verify discovery.

```sh
composer require 'simplydigital/laravel-security-auditor:^0.3.0'
composer show --locked simplydigital/laravel-security-auditor
composer show simplydigital/laravel-security-auditor
php artisan list security
php artisan security:audit --composer
```

Stop on any installation or discovery error. Audit exit 1 means findings and 2 means incomplete. Run `php artisan security:audit --npm` in projects with npm manifests. Provide a trusted executable path and separate private writable cache directories per identity if the defaults are unsuitable. See [configuration](environment.md).

## Optional features

Publish defaults once with `php artisan vendor:publish --tag=security-auditor-config` if you want a local config file. For the dashboard install compatible Livewire 4 and configure the [host gates](web-dashboard.md). Keep remediation, rollback and orchestration disabled on audit-only installations. For the Version 1.0 candidate see [production activation and operation](production-remediation.md).

Before using database-backed features, review `php artisan migrate:status` and the pending SQL with your administrator. Back up the database, then run the reviewed migrations through the host's normal deployment procedure. Never duplicate package migrations or replace an existing application key. The optional retirement ledger is outside ordinary migrations.

## Install Version 1.0 after publication

In the Laravel project, add the repository as shown above if needed, then run:

```sh
composer require 'simplydigital/laravel-security-auditor:^1.0' --dry-run
composer require 'simplydigital/laravel-security-auditor:^1.0'
php artisan vendor:publish --tag=security-auditor-config
php artisan list security
```

Start with auditing. For a fresh development application using a local database, run `php artisan migrate` after reviewing the package migrations. For an existing installation apply the reviewed migrations through its normal release process before enabling database-backed features. The optional dashboard accepts [configured administrator IDs](web-dashboard.md#configure-administrator-access) for standard Laravel web sessions. Production read-only auditing can start independently. Apply the [production prerequisites](production-remediation.md) before opting in to mutation.

## Upgrade an existing installation

Do not use the fresh installation constraint to downgrade a candidate. Record the installed version, inspect the changelog and preserve existing configuration, snapshots, queues and history. Resolve outstanding recovery before upgrading. Never interrupt an active operation. Compare published settings with the release defaults and merge deliberately.

Test the intended version in development. Review the Composer diff and migrations, verify platform requirements, run the application tests and repeat the audits. Deploy the reviewed lockfile through the existing deployment process. Clear affected caches and restart idle workers only when authorized. Run `php artisan security:doctor` under the intended audit identity to check its local setup. See [compatibility](compatibility.md) and [troubleshooting](troubleshooting.md).

A Version 1.0 development pin is for review. Record the full Auditor commit in the reviewed Composer lockfile and verify the locked version and source reference before installing. Keep activation disabled during the upgrade. An application lockfile proposal cannot upgrade the Auditor that verifies it. Review the package upgrade as a separate change.
