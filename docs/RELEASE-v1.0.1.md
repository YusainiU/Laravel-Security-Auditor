# Version 1.0.1 release candidate

## Composer remediation preview

Composer ANSI color codes could leave the v1.0.0 dashboard preview empty while the approval parser accepted the same output. The display also capped the list at 200 rows. The dashboard now shows every validated lockfile operation and fingerprints those same changes for approval. Composer dry runs request plain output and use a shared parser for both plain and colored output.

Approval requires a fresh, complete plan. The CLI and dashboard report missing, incomplete or unsupported plans with fixed diagnostics. A successful dry run with no lockfile changes offers no approval. Refresh any Composer preview opened before the upgrade.

## Verification

- The v1.0.0 baseline failed the ANSI display regression. The candidate passed it with Composer 2.11.3, including identical plain and ANSI fingerprints and the same rendered lock operation.
- Package regressions cover 201 displayed operations, duplicate and incomplete plans, sanitized output, stale approvals and unchanged Composer inputs.
- Production-mode worker, database queue, authorization, backup and interrupted recovery regressions passed.
- The reported Case Management Application v1.0.0 test installation was unavailable in this workspace. The visible local checkout has no Auditor package in its manifest, lockfile or installed inventory. The operator can verify the existing installation using the [local acceptance commands](development/TESTING.md#existing-case-management-application-test-instance). The reported 22 upgrades and the actual web preview remain pending.
