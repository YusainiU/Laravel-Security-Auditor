# Version 1.0 release notes — draft

**Release held. Production supports auditing only.** No production deployment or rollback is authorized by this draft.

## Dependency updates

An isolated job uses Composer and npm to resolve findings and produce a lockfile-only Git commit. The Legal Desk draft also demonstrated one confirmation from the trusted deployment terminal for the exact prepared update. The signed deployment path uses a short-lived signature claimed once. Decision-only receipts cannot authorize promotion. The package does not deploy from a web request.

Start with [installation](installation-and-upgrade.md), [configuration](environment.md) and [audit commands](cli-reference.md). Follow [proposal preparation and approval](update-proposals.md) only in an authorized disposable environment. Keep the deployment account, approval history and backups protected. Preserve unresolved maintenance and recovery records.

## Validation and release decision

The [disposable application rehearsal](compatibility.md#in-place-deployment-and-recovery-in-a-disposable-application) covered actual installation, npm build, signed promotion, fresh audits, asset loss and in-place recovery. It did not exercise a production host. Previous rc.5 installations lack the admission-aware command. Updating the Auditor itself requires a separately reviewed application dependency change.

The [disposable runtime rehearsal](compatibility.md#disposable-php-runtime-freshness) detected stale Laravel code and rejected a replayed health response. The [terminal-confirmation rehearsal](production-acceptance.md#disposable-terminal-confirmation) restored the baseline after an audit failure. A fresh lockfile candidate then passed both audits, runtime and asset checks, and admission. The installer regressions passed on the exact draft used in the rehearsal.

Complete the [independent review and host configuration record](production-acceptance.md). Production HTTPS routing, PHP-FPM freshness, deployment identity boundaries, writer restart prevention and manual restore after interruption remain open. Retain the production gate until the operator explicitly approves the validated deployment policy. Merge, tag and publication require separate approval.
