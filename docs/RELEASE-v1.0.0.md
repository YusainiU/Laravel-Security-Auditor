# Version 1.0 release notes

Production Composer remediation is opt-in and requires the host authorization gates, a dedicated non-root maintenance account, and a working application health command. The approved update runs during file maintenance with traffic and competing writers held. The worker verifies a backup, rechecks the resolution plan, audits the installed dependencies and restores the baseline if installation or verification fails.

Scheduled execution is optional and processes a previously approved operation. The application retains control of maintenance, newly served runtime verification and recovery decisions. npm fixes follow the reviewed lockfile and asset release workflow.

Start with [installation and upgrades](installation-and-upgrade.md), [configuration](environment.md), and the [production runbook](production-remediation.md). The [application guide](production-applications.md) covers Legal Desk Assistance and Case Management Application. [Earlier updater rehearsals](production-acceptance.md) remain historical evidence. Release publication and actual production activation require project owner approval.

## Validation

| Check | Result |
| --- | --- |
| Package regression | 67 PHP checks, lint on 207 PHP files, strict Composer validation, 98 legacy controller tests, the CI proposal suite and the external recovery smoke test passed. |
| Fresh installation | Local Composer installation, package discovery, configuration publication, fresh migrations and Artisan command registration passed on Laravel 13.48.0 with PHP 8.4.28. |
| Production execution | Real Artisan and Laravel database queue runs passed on Laravel 12.77.0 with PHP 8.3.37 and Laravel 13 with PHP 8.4.28. The tests covered the separate schedule opt-in, inconsistent queue refusal, revoked authorization, successful update, failed health, restored snapshot and acknowledgement with evidence retained. |
| Real resolver and MySQL | The production worker ran real Composer resolution and install for a synthetic dependency and used a private MySQL 8.0.46 queue and cache. Fixture audit responses exercised the advisory and recovery decisions. |
| Application integration | Disposable Legal Desk Assistance and Case Management copies passed migrations and built Vite assets. Ubuntu 24.04.5 with Apache 2.4.71, PHP-FPM 8.4.28 and MySQL 8.0.46 served each app's `/up`, redirected unauthenticated Auditor requests to login and served the checked assets byte-for-byte. Legal Desk passed its database and asset health command and production gate tests. Case Management passed its 67-migration deployment check. |
| Reviewed npm workflow | Case Management's original disposable lock reported one critical Vite finding. A candidate changed Vite from 8.3.5 to 8.4.4 with the manifest unchanged, built successfully and returned zero npm findings. The Legal Desk fixture also returned zero npm findings. The Case Management candidate remains a disposable rehearsal. |

The loopback test used a single local account and synthetic data. Production activation still requires independent evidence on the intended release and installation for account separation, writer shutdown and restart, served HTTPS and PHP-FPM freshness, protected deployment, and interrupted recovery. Case Management uses its reviewed versioned deployment workflow for activation. The candidate remains untagged and unpublished.
