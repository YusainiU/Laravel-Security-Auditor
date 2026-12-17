# Version 1.0 deployment review

**Decision pending. Production remains audit-only.** The signed updater and its runtime freshness probe are restricted to disposable testing. Keep the environment and existing recovery holds intact.

## Verified checkpoint

- Auditor `4c73101965485c8bc15fec62ae42aaf9d6e0620e` on `fix/remediation-runtime-recovery`. Changes since the previously reviewed `638ed56` were documentation only.
- Legal Desk `9db79bc9f9a9bb6b16d98edf5fc7cbf53666a75f` on `main`. Its five-file runtime change reproduces the tree obtained by applying the archived rehearsal patch to `0b32361`. [Installer validation run 49623634300](https://github.com/YusainiU/Legal-Desk-Assistance/actions/runs/49623634300) passed and published no deployment artifact.
- The [disposable freshness rehearsal](compatibility.md#disposable-php-runtime-freshness) rejected a stale PHP runtime and a replayed health response. Recovery matched 9,955 baseline checksums. The same approval was refused on retry. A fresh approval passed with 105 runtime packages, 12 served assets, both dependency audits and 25 PHPUnit tests with 134 assertions.
- The evidence review checked the archive digest and its 70-entry checksum manifest, the fixture's lock-only candidate against its Git parent, all four fixture signatures and receipt digests, the runtime inventory against Composer's lock, and the manifest and assets against the archived checksums. Keep the archive and detailed evidence references private.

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
| Execution | Identify the non-root deployment and PHP-FPM accounts and their effective groups. Verify resolved executable paths and the ownership and permissions of their parent directories. Check the clean environment, private caches and protected Git, signer policy, receipt and backup paths. Review permissions and ACLs on the intended host, then demonstrate source and dependency reads and denied deployment-path writes under the web identity on an approved equivalent. Include replacement via writable parent directories in the check. Review download credentials and PHP trust separately. Bubblewrap covers only the offline frontend build. |
| Writers | Inventory request traffic and in-flight requests, queues, scheduler, integrations and other deployment tools across every instance. Identify the control that prevents each writer from starting again. On an approved equivalent witness draining, verify both locks and application admission under contention, and show that supervision and restart leave writers held. Record the authorised owner and conditions for reopening. A signed pause is an attestation. It cannot independently establish process state. |
| Inputs | Capture the baseline revision and checksums, tested runtime package versions and references, npm lock and complete CI asset hashes. Verify trusted transfer, same-filesystem moves, available space, maintenance ownership and protected backups. No migration or data restore belongs to this update. |
| Health | Record the actual HTTPS origin, base path, certificate trust, proxy route, document root, PHP-FPM pool and all serving instances. Review the intended route and protected probe design with the host owner. The current probe answers only from the testing PHP built-in server with OPcache disabled. A production-capable health check requires separate review. On an approved equivalent, prove worker and OPcache freshness across promotion and restore, reject a stale worker or cached response, and verify JSON health, the welcome page and every served asset against CI. Keep maintenance cookies off other origins. Verify failed health prevents reopening. |
| Recovery | Assign the recovery owner and backup custodian. On an approved equivalent, interrupt promotion and restart with the writer hold intact. Before further action reconcile locks, receipt, maintenance identity, revision and original, staged and failed trees. Exercise an independent manual restore from the verified backup on a disposable target, including the baseline revision and checksums, running PHP, HTTPS and asset health, and receipt retention. Preserve the interrupted state and its evidence. Missing runtime, changed ownership, unresolved history or ambiguous state requires operator review. Reopening requires demonstrated restoration and release by the maintenance owner. |
| Outcome | Verify installed Composer versions and references, exact asset bytes and fresh `php artisan security:audit --composer --npm` results on the promoted target. Require exit 0 and explicit passes for both. Retain redacted output, failed checks, approvals and recovery evidence privately. |

## Independent handoff

- The separate technical assessment of Legal Desk `0b32361` predates the freshness correction. The follow-up addresses the stale runtime finding for the disposable fixture. Independent reassessment and production evidence are pending.
- **Signing administrator and independent witness** — record the verified fingerprint, custody and policy evidence. The archived signer was ephemeral. Keep private key material off CI and the deployment host.
- **CI and deployment owners** — record protected provenance for the exact candidate's lock diff and asset manifest, the approval and receipt lifecycle, trusted transfer, executable paths, account boundaries and the verified baseline. The installer smoke run establishes test success. Obtain a protected candidate asset record separately.
- **Host and recovery owners** — supply a redacted target inventory and propose an equivalent isolated topology for the writer restart, HTTPS/PHP-FPM and interrupted restore rehearsals. Collect target evidence within the operator-approved scope.
- **Independent reviewer** — create a dated record with both repository SHAs, installation ID, protected CI run and artifact digest, target configuration revision or digest, reviewer role and conflicts, and per-control Pass, Fail or Blocked results. Give each item a private evidence reference, a witness and an owner for any gap. Sign or otherwise attribute the final decision and its scope.

Production acceptance remains blocked pending the signed decision and final checks for the exact versions and configuration. Only the operator may authorize production enablement after independent acceptance. Deployment, merge, tagging and publication are separate decisions.
