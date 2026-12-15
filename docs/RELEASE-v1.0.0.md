# Version 1.0 release notes — draft

**Release held. Production supports auditing only.** No production deployment or rollback is authorized by this draft.

## Dependency updates

An isolated job uses Composer and npm to resolve findings and produce a lockfile-only Git commit. An administrator reviews the exact versions, target and revisions. The host updater verifies a separate, short-lived deployment signature and claims it once. Decision-only receipts cannot authorize promotion. The package does not deploy from a web request.

Start with [installation](installation-and-upgrade.md), [configuration](environment.md) and [audit commands](cli-reference.md). Follow [proposal preparation and approval](update-proposals.md) only in an authorized disposable environment. Keep the deployment account, signing key, approval history and backups protected. Preserve unresolved maintenance and recovery records.

## Validation and release decision

The [disposable application rehearsal](compatibility.md#in-place-deployment-and-recovery-in-a-disposable-application) covered actual installation, npm build, signed promotion, fresh audits, asset loss and in-place recovery. It did not exercise a production host. Previous rc.5 installations lack the admission-aware command. Updating the Auditor itself requires a separately reviewed application dependency change.

Complete the [independent review and host configuration record](production-acceptance.md). The [full signed run](compatibility.md#full-application-verification-of-the-protected-ci-record) used loopback HTTP. A separate guard check covered a simulated HTTPS subpath. Production HTTPS routing, independent key custody and enforced writer quiescence remain open. Validate the intended host configuration and recovery procedure, including uncertain or interrupted promotion. Retain the production gate until the operator explicitly approves the validated deployment policy. Merge, tag and publication require separate approval.
