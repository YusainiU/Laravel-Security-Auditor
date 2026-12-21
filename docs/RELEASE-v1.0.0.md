# Version 1.0 release notes

Laravel Security Auditor audits Composer and npm locks for Laravel 12 and 13 and reports findings and execution history.

- Schedule read-only dependency audits through Laravel's scheduler. Prepare lockfile proposals automatically in isolated CI for review.
- Approve a reviewed Composer plan in the dashboard and execute it with the dedicated worker during maintenance. Scheduled remediation consumes previously approved work. Policy-based unattended approval and remediation are unavailable.
- The Composer worker verifies a dependency backup, rechecks the plan, audits the installed dependencies, checks application health, and attempts restoration after installation or verification fails. An interruption retains recovery evidence and can require operator-assisted restoration.
- The application reviews npm proposals, builds and deploys its assets, and owns release recovery.

For a standard Laravel web session guard, configure explicit administrator IDs by ability. Select the bundled database health command or use the application's own health check and authorization gates.

Start with [installation and upgrades](installation-and-upgrade.md), [configuration](environment.md), [scheduled audits](cli-reference.md#scheduled-audits), and [backup and recovery](backup-and-recovery.md). The [production runbook](production-remediation.md) describes the separate installation requirements for enabling mutation. The [earlier application rehearsals](https://github.com/YusainiU/Laravel-Security-Auditor/blob/db6e73cbf8fe87206069a6172e5a2619207c267d/docs/RELEASE-v1.0.0.md#application-acceptance-follow-up) remain historical records.

## Validation

Package verification uses local generic Laravel applications and synthetic fixtures.

| Check | Package verification |
| --- | --- |
| Package regression | 74 PHP regression scripts passed, with the queue fixture run on both supported Laravel majors. Syntax checks on 208 PHP files, strict Composer validation, the proposal and external recovery smoke tests, and 98 legacy controller unit tests passed. |
| Installation and upgrade | A fresh Laravel 13 application installed the package through Composer, discovered its service provider, published config, migrated SQLite and passed the database health command. Applying current migrations over a v0.3.0 database schema preserved a seeded remediation history record. |
| Laravel worker and scheduler | Laravel 12.77.0 with PHP 8.3.37 and Laravel 13.48.0 with PHP 8.4.28 passed the same production-mode fixture. It checks configured and host-defined authorization, schedule opt-in, actual Laravel scheduler audit output, queue isolation, deployment lock contention, file maintenance, successful remediation, failed health, restoration, and acknowledgement with evidence retained. |
| Solver and interruption | Real Composer dry-run and lock resolution passed with synthetic packages. The interrupted-recovery suite passed 258 checks for journal state and supported recovery layouts. |
| Prior representative verification | A disposable fixture used a real Composer install and a private MySQL 8.0.46 queue and cache. Audit responses exercised approval and recovery decisions. |

## Installation prerequisites and limits

Production mutation requires explicit authorization, an appropriately isolated queue and cache, a dedicated maintenance identity, a shared deployment lock and externally quiesced writers. The bundled health check verifies application boot and the configured write-side database connection. Verify installation-specific services and the served runtime separately before activation. Composer snapshots protect manifests and dependencies. Keep separate application, database and frontend backups. PHP runtime reporting does not match CVEs. npm proposals require a separately reviewed application release. Ordinary installations leave experimental orchestration disabled.
