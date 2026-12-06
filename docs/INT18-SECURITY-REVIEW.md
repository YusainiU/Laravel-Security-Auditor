# INT18 security review

Status: partial source review, not release acceptance. Production remediation and rollback remain unsupported.

## Reviewed worker and recovery paths

- RemediateComposer and RollbackComposer claim a history record, reload the user and check authorization at worker entry. Both acquire the shared audit lock and deployment lock, require file maintenance mode, check worker permissions, verify backups and persist recovery markers before mutation.
- Remediation rechecks the advisory scope, manifest fingerprint and resolution plan; protects the auditor's own locked entry; invokes Composer without plugins or scripts; checks the resulting audit, platform requirements and configured application verification.
- Rollback verifies target manifest digests, creates a safety snapshot and checks the restored installation. A completed rollback can retain audit findings; it must not be interpreted as a clean audit.
- LiveDependencyRestore verifies snapshot and journal evidence, checks ownership, filesystem device and hardlinks, preserves original components, checks move order and refuses ambiguous layouts. It is not an atomic whole-application restore. Keep all competing processes quiescent and retain recovery evidence for independent review.
- PreviewApproval uses a short-lived binding and a cache lock to consume approval. Shared persistent cache and trusted queue/database access are operational prerequisites.

## Open review items

1. RollbackComposer reports the raw caught exception via report($e), unlike RemediateComposer's explicit suppression of raw process exceptions. Review whether process failures can expose repository diagnostics or credentials in logs; do not share raw logs. This is a source-review finding, not a demonstrated credential leak.
2. Both jobs check user authorization at entry, before potentially lengthy preflight. Revocation during an already-running operation is not guaranteed to cancel it. Review whether a second authorization check immediately before mutation is warranted.
3. ComposerEnvironment removes inherited Composer authentication and disables interactive prompts; it is not an OS sandbox. Git helpers, SSH configuration, agents, proxies and other inherited settings remain host trust boundaries.
4. ComposerAuthentication validates file type, permissions, size and JSON object shape, not token validity or ownership by itself. Use dedicated private directories and trusted execution accounts.
5. Filesystem path checks and cooperative locks do not defend against an adversary with equivalent OS write privileges. Backup credential filename checks are not a comprehensive secret scanner.

## Evidence and scope

See INT17-RELEASE-READINESS.md for operator-reported INT16–INT18 regression evidence. PHP 8.5 integration is deferred. No further full matrix runs are planned for documentation changes. Targeted regression is required for executable fixes. Full changed-file review, remaining documentation and explicit release approval are still outstanding.

## Worker hardening checkpoint — 2026-12-06

Commits fba55ba and 5e5e622 reload and reauthorize the requesting user immediately before the recovery marker and dependency mutation; the rollback main catch no longer explicitly reports the raw exception. Operator reported clean source synchronization at 16d8561, both worker PHP syntax checks, strict Composer validation, 544 rollback authorization combinations, Composer environment and subprocess credential isolation regressions, 12 failure classification checks and git diff --check all passed (exit 0). These checks do not independently exercise revocation during worker preflight or prove that every host logging path is free of sensitive diagnostics. Targeted behavioral verification remains open; no full compatibility rerun requested. Production mutation remains unsupported. Full source review and release approval remain outstanding.

## Focused CLI and authorization regression — 2026-12-06

Operator reported source commit c22b87a on PHP 8.4.28, clean synchronization, PHP syntax and branch whitespace checks passing, and tests/int18-focused-regression.php passing all 12 assertions with exit 0. Actual Artisan Composer preview used a synthetic executable and demonstrated inherited authentication removal, suppressed synthetic output, classified failure, unsafe authentication refusal and Composer/npm apply refusal. Both authorization policies denied revoked permissions; both worker source-order guards passed. Host Composer manifest hashes remained unchanged and jobs, failed jobs and remediation history remained empty. The test directly loads selected source classes into the existing disposable host; it is not proof of a fully refreshed installed package. Worker checks are policy and source-order evidence, not execution of revocation during preflight. Recovery marker inspection, actual npm preview behavior and full source review remain outside this test. Earlier supporting authentication (7 checks), failure classification (12 checks), environment and subprocess regressions passed; whitespace correction f639a9f was verified. No full compatibility rerun requested. Production mutation remains unsupported; release approval remains pending.

## Final candidate validation — 2026-12-06

Operator reported clean working tree on candidate 18f8a8467254212c810bc93136e2fc565564be2b, strict Composer validation and branch whitespace checks passing, local origin/main comparison 0 behind and 206 ahead, exit 0. Changes since the focused regression are documentation and package description only. This record does not establish an exhaustive changed-file review or authorize merge/publication. Residual verification gaps remain as documented above.
