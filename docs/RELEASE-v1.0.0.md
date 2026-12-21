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

## Application acceptance follow-up

On 21 December 2026, both disposable application checkouts installed Auditor `c3f3eec142cb1633d25e3f205d30372e3a9ee138`. The Legal Desk draft was based on `9600cd2` and Case Management was based on `57da2de`. Keep the integration change and the dependency remediation changes as separately reviewed revisions.

| Check | Result |
| --- | --- |
| Composer candidates | The baseline locks reported 73 Legal Desk and 90 Case Management advisories for runtime dependencies. The Auditor-equivalent resolver prepared 18 and 22 package updates respectively, preserving the manifests and Auditor lock entries. Both resulting full lock audits returned zero findings and exit 0. Locked installs, platform checks and package discovery passed on PHP 8.4.28. |
| npm candidates | Legal Desk's existing lock reported zero findings and passed the application build and asset verification. Case Management's manifest stayed byte-identical. Its Vite lock-only proposal moved from 8.3.5 to 8.4.5, built successfully and returned zero npm findings. |
| Application checks | Legal Desk passed 26 tests with 144 assertions, including its production authorization test. Its database and asset health command passed. Case Management passed the 67-migration deployment check on private MySQL 8.0.46 and completed 278 tests with 1,276 assertions and one skip for live AI. The existing two-factor settings test passed after the application adopted the Livewire 4 layout key. Its draft gate allowed a Super Admin to audit and denied guests and regular users. The in-place worker remained disabled. |
| HTTPS and recovery rehearsal | Apache and PHP-FPM served both candidate applications over loopback HTTPS with a locally trusted test certificate. Health, login, guest denial, served release identity and built asset bytes passed. The Case Management candidate and its schema-compatible baseline were promoted and restored under a disposable lock, with a new PHP-FPM process verified on each switch. |
| Intended host observation | The Case Management `/up` and login URLs named by its deployment workflow returned HTTPS 200 with certificate verification. The GitHub branch API showed no protection or active rules on `main`, and the deployment job declares no protected environment. The deployed revision, server-side controls, process identities and writer state remain unverified. [Most recent successful deployment run](https://github.com/YusainiU/Case-Management-Application/actions/runs/48826573641) |

The disposable HTTPS rehearsal used a single local account and synthetic data. The intended installations still require independent evidence for permissions, writer shutdown and restart, HTTPS/PHP-FPM freshness, protected deployment and interrupted recovery. The [application integration guide](production-applications.md) records the lock mismatch in the Legal Desk updater and the checks still needed around Case Management's existing versioned deployment workflow. The candidate remains untagged and unpublished.
