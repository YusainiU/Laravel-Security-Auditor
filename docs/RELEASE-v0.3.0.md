# Laravel Security Auditor v0.3.0 — proposed release notes

Unreleased candidate; publication requires maintainer approval.

## Highlights

- Isolated Composer authentication and sanitized subprocess environments; fixed CLI preview diagnostics.
- Expiring single-use approvals, advisory scope and resolution-plan checks, and worker reauthorization before mutation.
- Verified dependency snapshots, offline staging, journaled recovery and interrupted-operation reconciliation.
- Composer runtime and repository diagnostics, GitHub quota checks, backup compatibility preflight and expanded regression coverage.

## Compatibility and evidence

Operator-reported integration coverage: Laravel 12 with PHP 8.3 and 8.4; Laravel 13 with PHP 8.4; Composer 2.11.3 and optional Livewire 4.4.11. PHP 8.5 formal testing deferred. Focused CLI and authorization regression passed 12 assertions on PHP 8.4.28. Worker revocation during running preflight was not exercised; policy and source ordering were checked. See INT17-RELEASE-READINESS.md and INT18-SECURITY-REVIEW.md.

## Restrictions

Production auditing only; production remediation and rollback are unsupported. Direct CLI mutation and npm apply are disabled. PHP runtime inspection is not CVE matching. Dependency backups do not replace full application/database backups. Environment isolation is not an OS sandbox. Recovery requires trusted operators and quiesced cooperating processes.

## Upgrade

Review installation-and-upgrade.md, environment.md and security-architecture.md. Back up the host, resolve outstanding recovery, test the upgrade in development, review lock changes and migrations, merge published configuration and deploy the tested lock file. Use the published v0.3.0 tag only after it exists.

Licence: GPL-3.0-or-later.
