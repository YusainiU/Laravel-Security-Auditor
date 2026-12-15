# Security architecture

## Scope
Production auditing only; production remediation and rollback are unsupported. Never change APP_ENV to bypass restrictions. PHP runtime inspection is not CVE matching; Direct npm apply is unavailable. The signed host updater has exercised Composer and npm in disposable testing only.

## Trust boundaries
Use trusted host administrators, executable paths, queue/database/cache services and non-root execution accounts. Keep source and vendor unwritable by the web account. Separate private Composer home/cache directories by execution identity. Composer environment sanitization removes inherited COMPOSER_AUTH and disables interactive prompts; it is not a sandbox and does not eliminate Git helpers, SSH agents, proxy configuration or all other credential sources. Use dedicated least-privilege credentials. Authentication file checks do not establish token validity.

## Authorization and mutation
Dashboard access requires authentication and host gates. History and backups additionally require remediation permission; rollback requires its own gate. Workers claim history, reload the user and authorize at entry and immediately before mutation. Revocation after mutation starts does not cancel it. Shared persistent cache and deployment locks coordinate operations; external deployment tools must cooperate. File maintenance mode is necessary but does not stop every competing process. Quiesce processes before mutation.

## Recovery
Verified dependency snapshots, fingerprints, resolution plans, recovery markers and journal identities protect dependency changes. Recovery preserves original components and refuses ambiguous layouts. Backups are not full application/database backups. Filename checks are not a complete secret scan. Keep backups private, including legacy backups. Never execute staged code. Review pending recovery evidence before returning to service.

## Diagnostics
Composer and npm audit depend on advisory data availability. Incomplete audits are not clean results. Composer runtime diagnostics distinguish a clean vulnerability check from overall diagnostic warnings. Raw rollback exceptions are no longer explicitly reported by the main worker catch; this does not guarantee all host logs are free of secrets. Review logs privately.

## Compatibility
See the [compatibility matrix](compatibility.md) for tested combinations. Production mutation remains unapproved.

## Version 1.0 acceptance boundary

Automated production remediation of both Composer and npm dependencies is required for Version 1.0. Current releases permit production audits only. Leave the production restriction in force until the selected workflow is explicitly approved and independently validated.

For each package manager, demonstrate the following on an authorized disposable target before release.

- Use the standard Composer or npm resolver with the project's committed manifests and lockfiles. Bind authorization to the intended application and changes. Reject incomplete audits, stale inputs, concurrent work and unresolved recovery.
- Verify resolved versions, run the application's applicable tests and build checks, and re-audit the resulting dependencies. Distinguish remaining findings from successful fixes. A dry run or lockfile change alone cannot establish deployment.
- Confirm the running application uses the accepted release, including rebuilt frontend assets when applicable. Demonstrate that failure leaves the prior release available or recoverable and retains evidence. A Composer snapshot cannot recover npm assets.
- Preserve the existing authorization and production denials for every path outside the approved workflow. Never infer approval from the environment name or a configuration flag.

Legacy controller replacement and infrastructure retirement are separate from this acceptance boundary.

The approved [CI proposal workflow](update-proposals.md) separates resolution from deployment. The protected host pipeline authenticates the administrator and binds the exact Git revision to the intended target. A proposal digest, a local commit or a successful verifier run alone grants no authority. The isolated CI deployment lock cannot establish live target admission.

For [signed server approval](update-proposals.md), the protected deployment account maintains the installation ID, OpenSSH signer policy and one-time receipt history. The signing key stays with the independent administrator. Application preflight inspects the shared lock, maintenance, recovery marker and database state. Its lock is released on return. Approval and preflight cannot substitute for exclusive coordination through promotion, verified workload state or recovery. A stored receipt must never be replayed as a deployment token.
