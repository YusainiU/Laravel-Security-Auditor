# Version 1.0 deployment review

**Decision pending. Production remains audit-only.** This is a review brief for the existing host updater. The signed rehearsal on Legal Desk `30a5558` required a disposable testing host, file maintenance and HTTP on 127.0.0.1 with an explicit port. The [follow-up HTTPS check](compatibility.md#full-application-verification-of-the-protected-ci-record) was limited to a loopback fixture. There is no production HTTPS mode. Do not change the environment to pass these checks.

## Installation and configuration

Follow [installation](installation-and-upgrade.md) and [configuration](environment.md). Retain these settings on the production application.

```dotenv
SECURITY_AUDITOR_REMEDIATION_ENABLED=false
SECURITY_AUDITOR_ALLOW_PRODUCTION_REMEDIATION=false
SECURITY_AUDITOR_ROLLBACK_ENABLED=false
```

Use [isolated preparation and signed review](update-proposals.md) for acceptance. Pin the protected helper outside the candidate tree. The execution helper reviewed at Auditor `94bcd9c` has SHA-256 `8275548f9a2359e21d29c0d2b0c77f169488c5ad927f2aa0186e17c85cc41a17`. A compatible host must already support admission checks. The lockfile proposal cannot upgrade the Auditor itself.

## Minimum acceptance record

An independent reviewer should identify the exact Auditor and host commits, installation ID, protected CI run, reviewer, date, result and private evidence location for each row. Record exceptions as blocked. Share fingerprints and redacted results only.

| Control | Evidence required before a production decision |
|---|---|
| Administrator | Witness an independent administrator confirm the Ed25519 public fingerprint out of band. Confirm only that administrator controls the private key, with no key or forwarded agent on CI or the server. Verify the exact principal, target and policy permissions. Remove a test key from the disposable policy and verify its pending signature fails. |
| Approval | Review the complete lock diff and candidate results. Check the execution purpose, installation, full base and candidate IDs and synchronized time. Require a valid signature at preparation and claim, age under 900 seconds and one atomic receipt. Preserve receipts across failure, restore and redeploy. |
| Execution | Identify the non-root account, trusted absolute executable locations, clean environment, private caches and protected Git, policy and backup paths. Verify the web identity cannot write the deployment inputs. Review download credentials and PHP trust separately. Bubblewrap covers only the offline frontend build. |
| Writers | List request traffic, queue workers, scheduler, other jobs and deployment tools. Demonstrate how each is drained and kept stopped through recovery, including restart. Verify both locks and application admission under contention. A signed pause is an attestation. It cannot independently establish process state. |
| Inputs | Capture the baseline revision and checksums, tested runtime package versions and references, npm lock and complete CI asset hashes. Verify trusted transfer, same-filesystem moves, available space, maintenance ownership and protected backups. No migration or data restore belongs to this update. |
| Health | Specify the exact HTTPS origin, optional base path, certificate trust and dedicated route to the intended instance. On a disposable equivalent verify TLS, reject redirects and stale responses, prove active revision and runtime refresh, check JSON health, welcome page and every served asset against CI. Keep maintenance cookies off other origins. Verify failed health prevents reopening. |
| Recovery | Exercise a partial rename and hard interruption in isolation. Keep writers stopped. Reconcile locks, receipt, maintenance identity, revision and original, staged and failed trees before further action. Verify restored baseline checksums and health. Missing runtime, changed ownership, unresolved history or ambiguous state requires operator review. Do not infer restoration from a status file. |
| Outcome | Verify installed Composer versions and references, exact asset bytes and fresh `php artisan security:audit --composer --npm` results on the promoted target. Require exit 0 and explicit passes for both. Retain redacted output, failed checks, approvals and recovery evidence privately. |

## Decision

Reuse [existing evidence](compatibility.md#in-place-deployment-and-recovery-in-a-disposable-application) for unchanged behavior. The signed HTTP path has passed with real Laravel admission and health. Verify the intended HTTPS path through the full updater before relying on it. Record who can keep writers stopped, the target HTTPS configuration and the recovery decision owner. The current private single-account fixture layout does not demonstrate access for a separate web identity. Leave all existing holds intact.

The reviewer records a signed or otherwise attributable accept or reject decision for the exact versions and configuration. Only the operator may authorize production enablement after independent acceptance. Deployment, merge, tagging and publication are separate decisions.
