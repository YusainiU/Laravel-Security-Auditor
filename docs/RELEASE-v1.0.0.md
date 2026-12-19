# Version 1.0 release notes

Production Composer remediation is opt-in and requires the host authorization gates, a dedicated non-root maintenance account, and a working application health command. The approved update runs during file maintenance with traffic and competing writers held. The worker verifies a backup, rechecks the resolution plan, audits the installed dependencies and restores the baseline if installation or verification fails.

Scheduled execution is optional and processes a previously approved operation. The application retains control of maintenance, newly served runtime verification and recovery decisions. npm fixes follow the reviewed lockfile and asset release workflow.

Start with [installation and upgrades](installation-and-upgrade.md), [configuration](environment.md), and the [production runbook](production-remediation.md). [Earlier updater rehearsals](production-acceptance.md) remain historical evidence. Release publication and actual production activation require project owner approval.

## Validation

Local PHP 8.4 verification covered production gate refusal, scheduled opt-in, maintenance continuity, the approved Composer path, verified snapshots, post-update health failure and automatic restoration. The fixture used synthetic dependency updates and SQLite. No production dependency changes or legacy host work were carried out.
