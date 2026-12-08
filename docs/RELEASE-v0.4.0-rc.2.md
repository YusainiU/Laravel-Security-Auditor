# v0.4.0-rc.2

Corrective candidate; not production-ready.

## Corrections
- Normalize systemd runtime metadata during topology comparison.
- Widen remediation scanner history column from 20 to 64 characters, with guarded downgrade.
- Record fixed submission failure stages without logging exception details.
- Document private runtime directories, separate audit identities, repository authentication and readiness troubleshooting.

## Reported acceptance evidence
On December 8, 2026, the developer reported 41 passing Python controller tests after the topology correction. In a Laravel 13 WSL installation, the installer, native capability, preflight, no-request service execution, dashboard audit and preview, migration and request registration succeeded. A 112 MB dependency backup including a linked Composer package was created and independently verified.

## Limits
Full regression at the final revision, isolated dependency mutation, actual workload restoration and complete host isolation are not established. Keep the timer disabled on the acceptance installation. Do not execute its pending request. Production automated remediation remains unsupported. See [installation](automated-remediation-installation.md) and [topology correction](systemd-runtime-topology-fix.md). Existing installations need the new migration and a reviewed infrastructure update; Composer alone does not update installed root-owned controller files.
