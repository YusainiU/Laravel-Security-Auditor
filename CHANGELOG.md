# Changelog

## v1.0.3

- Expand existing remediation history diagnostics to nullable text and retain history across upgrades and downgrades.
- Verify terminal history on the primary database, fail the worker job when the write cannot be verified, and check schema compatibility before production execution.
- Add maintenance-only inspection and acknowledgement for verified pre-mutation permission stops with retained backup and independent health evidence.
- Report unresolved history, configuration cache age, incompatible schema and submission failures with actionable diagnostics.
- Document inventory-based runtime permission inspection and interactive correction for regular and supported linked dependencies.

## v1.0.2

- Support Composer's default symlinks for validated local path packages. Match standard `*` and `?` repository paths and normalize safe relative path spelling.
- Report sanitized snapshot failure categories in `security:doctor` and before remediation or rollback can change dependencies.
- Check production runtime dependency modes, ownership, filesystem and hard links in `security:doctor`. Explain pre-mutation permission stops and require a fresh approval after correction.

See the [v1.0.2 release notes](docs/RELEASE-v1.0.2.md).

## v1.0.1

See the [v1.0.1 release notes](docs/RELEASE-v1.0.1.md).

- Fix Composer web previews that appeared empty when the solver emitted ANSI colors. The dashboard displays the full lockfile plan, and the worker checks the fingerprint of those same changes.
- Require a fresh, complete plan before approval. Incomplete or unsupported plans show a safe diagnostic, and a successful solver run with no lockfile changes offers no approval.

## v1.0.0

- Add opt-in production Composer remediation with an administrator-approved queue, a dedicated maintenance worker, platform and installed-inventory checks, and a configurable health check.
- Add a database health command and optional explicit administrator IDs for Laravel's default web session guard. Retain application-defined gates and health checks.
- Document scheduled dependency audits and verify audit output through the Laravel scheduler in an isolated application.
- Support explicit scheduled execution of approved production operations during application-owned maintenance. Preserve the existing deployment lock, dependency snapshot and recovery evidence.
- Correct rollback queue claims and document reviewed npm asset releases separately from the Composer worker.
- Keep a restored production operation on hold until the maintenance account verifies the backup and restored application, confirms the queue is empty and records the review. Preserve the transaction plan and maintenance state.
- Verify production maintenance-file ownership and refuse execution when dedicated queue counts differ from approved history. Document installation prerequisites separately from local package verification.

### Pre-release proposals and experimental workflows

- Record the offline Vite rehearsal and [minimum host acceptance evidence](https://github.com/YusainiU/Laravel-Security-Auditor/blob/v1.0.0/docs/production-acceptance.md) for signed Composer and npm updates. Production execution remains blocked.

- Separate signed deployment authority from decision-only approval. Verify the signature before preparation and claim it once under the updater lock before promotion. Record [disposable Composer and npm deployment and in-place recovery](https://github.com/YusainiU/Laravel-Security-Auditor/blob/v1.0.0/docs/compatibility.md#in-place-deployment-and-recovery-in-a-disposable-application). Production execution remains disabled.

- Verify an administrator's OpenSSH signature over a specific installation and Git revision pair. Record each approved request once and check application holds before acceptance in the server updater. No production execution is enabled.

- Support tracked, locked Composer path packages under `packages/` during isolated preparation. Keep their lock entries unchanged and verify their manifest hashes against the Git base.

- Add a read-only `proposal-ci verify-target` check for existing server updaters before checkout. It requires the installed and resolved revisions to match the administrator-approved pair.

- Prepare Composer and npm lockfile changes in disposable CI and verify the exact reviewed Git revision with [proposal-ci](docs/advanced/update-proposals.md). Production deployment remains blocked.
- Treat malformed npm totals, inconsistent counts and mismatched package names as incomplete audits. Preserve package identifiers in CLI findings and print advisory text literally.
- Use the configured npm cache for CLI previews. Limit npm previews to lockfile resolution and explain nonzero dry-run results in the CLI and dashboard. Neither preview applies updates.
- Consolidate installation, worker, backup and recovery instructions. Production automation for Composer and npm remains a Version 1.0 requirement.

- Refuse manual, rollback and automated submissions inside the shared submission transaction while a host operation remains unresolved or holds the active slot, including after Composer completes.
- Add optional signed offline retirement for legacy revision 8. Preserve failed release history, maintenance ownership, the active slot and admission denial. Protect both backups and reject conflicting live restoration evidence. See the [security review and deployment gates](https://github.com/YusainiU/Laravel-Security-Auditor/blob/v1.0.0/docs/retirement-acceptance.md).

## v0.4.0-rc.5 — non-production orchestration candidate

- Recover an interrupted release after reboot when matching restoration evidence survives and all guarded workloads are stopped. The helper uses controlled startup behind the operation’s existing admission barrier before confirming release.
- Refuse to claim a scheduled remediation request when enabled application verification fails preflight.
- Make the recovery permission smoke test portable across environments with different group permissions.
- Record retained Legal Desk acceptance, recovery smoke results across PHP versions, and native transport build verification.

## v0.4.0-rc.4 — non-production orchestration candidate

- Verify dependency access using the guarded workload identities before recording successful Composer remediation. Preserve the service's private umask for manifest-only updates.
- Isolate compiled Blade views during application verification and retain separate records for administrative rollback acknowledgements.
- Retain and reconcile interrupted release evidence. Recover guarded workloads after a WSL distro restart, including when systemd has no failed units to reset.
- Check controller identity-switching capabilities before accepting requests. Support offline controller runtime refresh and archival retirement on settled dedicated installations.
- Use one deadline for controller operations and keep transitional evidence if a host action exceeds the transport budget.
- Omit systemd execution timestamps, PIDs and exit results from newly provisioned workload profiles so a typical eight-service inventory fits the existing profile limit.
- Exercise manual and dashboard-approved Composer updates, controlled interruption, WSL restart recovery, refresh, and retirement on disposable Legal Desk Assistance. See the [acceptance evidence](https://github.com/YusainiU/Laravel-Security-Auditor/blob/v1.0.0/docs/infrastructure-acceptance.md).

The retained fixture's remediation timer is disabled and inactive following the manual and timer-triggered acceptance runs. Production remediation and rollback are unsupported.

## Historical v0.3.0 development notes

- Isolated Composer authentication checks, sanitized environment and bounded repository resolution diagnostics.
- Composer runtime diagnostics and unauthenticated GitHub quota checks.
- Backup compatibility preflight, private dependency snapshots and credential filename rejection.
- Preview expiry, binding and replay protections; resolution-plan verification.
- Recovery reconciliation, journal verification and abandoned queue cleanup safeguards.
- Worker authorization recheck immediately before dependency mutation; raw rollback exception reporting removed from the main catch.
- Expanded standalone, HTTP, Livewire, concurrency and recovery integration coverage.
- Verified operator-reported Laravel 12/PHP 8.3 and 8.4 and Laravel 13/PHP 8.4 combinations. PHP 8.5 testing deferred.
- Installation and security documentation improvements.

Production remediation and rollback remain unsupported. PHP CVE matching and npm apply are not implemented. The focused CLI and authorization regression passed all 12 assertions on PHP 8.4.28. Worker reauthorization was checked at policy and source-order level, not during a running worker preflight. Final source review and release acceptance remain pending.

## Earlier releases

Consult the repository's published tags and release notes for historical versions.
