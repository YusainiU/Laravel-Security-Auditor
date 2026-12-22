# Laravel Security Auditor v1.0.1

## Composer remediation preview

Composer ANSI color codes could leave the v1.0.0 dashboard preview empty while the approval parser accepted the same output. The display also capped the list at 200 rows. The dashboard now shows every validated lockfile operation and fingerprints those same changes for approval. Composer dry runs request plain output and use a shared parser for both plain and colored output.

Approval requires a fresh, complete plan. The CLI and dashboard report missing, incomplete or unsupported plans with fixed diagnostics. A successful dry run with no lockfile changes offers no approval. Refresh any Composer preview opened before the upgrade.

## Upgrade

Use the [installation and upgrade guide](installation-and-upgrade.md#upgrade-an-existing-installation) for v1.0.0 and for replacing a temporary pinned candidate. This update requires no new Auditor migrations or configuration changes. Refresh the dashboard and run a fresh Composer preview before approving changes.

## Verification

- The v1.0.0 baseline failed the ANSI display regression. Composer 2.11.3 gave the same plan and fingerprint with plain and colored output on the fixed version.
- The integrated release passed the preview and approval regressions, including 201 displayed operations, duplicate and incomplete plan refusal, sanitized diagnostics and credential isolation. Production-mode worker, Laravel database queue, authorization and backup checks passed, along with 258 interrupted recovery checks.
- The project owner verified the exact candidate `df0ed00c84cfd830403c1dee5d5bcd8b686f31dc` on their local Case Management Application. The audit returned exit 1 with findings and the CLI dry run returned exit 0. The dashboard showed all 22 proposed upgrades without duplicates. The displayed operations matched the approved plan and its fingerprint, and dependency integrity checks passed. No remediation was executed.
