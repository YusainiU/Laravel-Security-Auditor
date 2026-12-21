# Security architecture

## Scope

Production CLI audits are available by default. Production Composer remediation requires [explicit opt-in and a maintenance window](production-remediation.md). npm remediation uses a reviewed lockfile and the host release workflow. PHP runtime inspection does not match CVEs.

## Trust boundaries

Use trusted host administrators, executable paths, queue/database/cache services and non-root execution accounts. Keep source and vendor unwritable by the web account. Separate private Composer home/cache directories by execution identity. Composer environment sanitization removes inherited `COMPOSER_AUTH` and disables interactive prompts. Git helpers, SSH agents and proxy configuration may still grant access. Use dedicated least-privilege credentials. Authentication file checks do not establish token validity.

## Authorization and mutation

Dashboard access requires authentication and explicit Laravel gate permissions. For Laravel's default web session guard, the package can define otherwise-unconfigured gates from administrator IDs supplied by the operator. Host-defined gates take precedence. History and backups additionally require remediation permission; rollback requires its own gate. Workers claim history, reload the user and authorize at entry and immediately before mutation. Revocation after mutation starts does not cancel it. Shared persistent cache and deployment locks coordinate operations; external deployment tools must cooperate. File maintenance mode is necessary but does not stop every competing process. Quiesce processes before mutation.

## Recovery

Verified dependency snapshots, fingerprints, resolution plans, recovery markers and journal identities protect dependency changes. Recovery preserves original components and refuses ambiguous layouts. Backups are not full application/database backups. Filename checks are not a complete secret scan. Keep backups private, including legacy backups. Never execute staged code. Review pending recovery evidence before returning to service.

## Diagnostics

Composer and npm audit depend on advisory data availability. Incomplete audits are not clean results. Composer runtime diagnostics distinguish a clean vulnerability check from overall diagnostic warnings. Review worker and host logs privately and remove credentials and private details before sharing diagnostic evidence.

## Compatibility

See the [compatibility matrix](compatibility.md) for tested combinations.

## Production execution

The production worker processes one approved Composer operation under a separate non-root UID, a shared deployment lock, and an unchanged file maintenance state. Base and production gate permissions are rechecked before mutation. The worker checks the installed inventory against the lockfile, verifies a backup, confirms the reviewed plan and runs a fresh audit, platform check and the configured health check. The package supplies a database health check and supports installation-specific checks. It retains recovery evidence and leaves maintenance under the operator's control.

For npm, the application build and deployment process verifies and promotes the administrator-approved lockfile and retains the previous assets. Production does not depend on the legacy systemd coordinator or its retirement workflow.

The isolated [CI proposal workflow](advanced/update-proposals.md) separates resolution from deployment. The protected host pipeline authenticates the administrator and binds the exact Git revision to the intended target. Require protected approval in addition to the proposal digest, commit and verifier result. The isolated CI deployment lock cannot establish live target admission.

For the experimental [signed server review](advanced/update-proposals.md#experimental-signed-administrator-review), the protected deployment account maintains the installation ID, OpenSSH signer policy and one-time receipt history. The signing key stays with the independent administrator. Application preflight inspects the shared lock, maintenance, recovery marker and database state. Its lock is released on return. Approval and preflight cannot substitute for exclusive coordination through promotion, verified workload state or recovery. A stored receipt must never be replayed as a deployment token.
