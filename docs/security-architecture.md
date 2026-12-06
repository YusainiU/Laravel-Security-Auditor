# Security architecture

## Scope
Production auditing only; production remediation and rollback are unsupported. Never change APP_ENV to bypass restrictions. PHP runtime inspection is not CVE matching; npm apply is not implemented.

## Trust boundaries
Use trusted host administrators, executable paths, queue/database/cache services and non-root execution accounts. Keep source and vendor unwritable by the web account. Separate private Composer home/cache directories by execution identity. Composer environment sanitization removes inherited COMPOSER_AUTH and disables interactive prompts; it is not a sandbox and does not eliminate Git helpers, SSH agents, proxy configuration or all other credential sources. Use dedicated least-privilege credentials. Authentication file checks do not establish token validity.

## Authorization and mutation
Dashboard access requires authentication and host gates. History and backups additionally require remediation permission; rollback requires its own gate. Workers claim history, reload the user and authorize at entry and immediately before mutation. Revocation after mutation starts does not cancel it. Shared persistent cache and deployment locks coordinate operations; external deployment tools must cooperate. File maintenance mode is necessary but does not stop every competing process. Quiesce processes before mutation.

## Recovery
Verified dependency snapshots, fingerprints, resolution plans, recovery markers and journal identities protect dependency changes. Recovery preserves original components and refuses ambiguous layouts. Backups are not full application/database backups. Filename checks are not a complete secret scan. Keep backups private, including legacy backups. Never execute staged code. Review pending recovery evidence before returning to service.

## Diagnostics
Composer and npm audit depend on advisory data availability. Incomplete audits are not clean results. Composer runtime diagnostics distinguish a clean vulnerability check from overall diagnostic warnings. Raw rollback exceptions are no longer explicitly reported by the main worker catch; this does not guarantee all host logs are free of secrets. Review logs privately.

## Compatibility
See INT17-RELEASE-READINESS.md and INT18-SECURITY-REVIEW.md. PHP 8.5 testing deferred; production mutation not accepted.
