# Version 1.0 deployment review

For the maintenance-window worker, see the [current v1.0 acceptance evidence](RELEASE-v1.0.0.md#validation) and the [installation-specific acceptance record](production-applications.md#record-acceptance-before-activation).

**Historical acceptance evidence for the earlier host updater.** Version 1.0 production Composer execution uses the [maintenance-window worker](production-remediation.md). The existing fixture and its recovery records are outside the current release scope. The old signed and terminal-confirmation deployment modes documented here remain disposable-only.

## Verified checkpoint

- Auditor `4c73101965485c8bc15fec62ae42aaf9d6e0620e` on `fix/remediation-runtime-recovery`. Changes since the previously reviewed `638ed56` were documentation only.
- Legal Desk `9db79bc9f9a9bb6b16d98edf5fc7cbf53666a75f` on `main`. Its five-file runtime change reproduces the tree obtained by applying the archived rehearsal patch to `0b32361`. [Installer validation run 49623634300](https://github.com/YusainiU/Legal-Desk-Assistance/actions/runs/49623634300) passed and published no deployment artifact.
- The [disposable freshness rehearsal](compatibility.md#disposable-php-runtime-freshness) rejected a stale PHP runtime and a replayed health response. Recovery matched 9,955 baseline checksums. The same approval was refused on retry. A fresh approval passed with 105 runtime packages, 12 served assets, both dependency audits and 25 PHPUnit tests with 134 assertions.
- The evidence review checked the archive digest and its 70-entry checksum manifest, the fixture's lock-only candidate against its Git parent, all four fixture signatures and receipt digests, the runtime inventory against Composer's lock, and the manifest and assets against the archived checksums. Keep the archive and detailed evidence references private.

## Disposable terminal confirmation

On 17 December 2026 the five-file Legal Desk draft on `9db79bc9f9a9bb6b16d98edf5fc7cbf53666a75f` completed an actual disposable Composer and npm deployment. The final check matched those five draft files byte for byte with the rehearsal. The updater asked for one confirmation from the deployment account in its terminal and recorded the installation, base, candidate and protected asset record. This path used no signing request, signing key or signature receipt.

The first attempt found new Composer advisories and restored the verified baseline. A refreshed lockfile-only candidate passed both fresh audits, runtime health on loopback and application admission. Its 105 Composer versions and references, installed fixture npm version and complete Vite tree matched the locks and separate build. The updated installer regressions also passed, covering non-terminal input, cancellation, a changed candidate, blocked admission, and the existing signed workflow.

The first terminal-confirmation rehearsal used the PHP built-in server. A later full disposable deployment on the Legal Desk review draft used a dedicated HTTPS listener and PHP-FPM pool. The updater prompted once in the deployment terminal and required no per-update signature. Both post-install audits passed. All 105 Composer package identities and all 12 served assets matched, admission cleared and HTTPS health passed after PHP-FPM restarted. The passing fixture was removed.

The review draft is `9600cd2d6729409cc2fe1ca9b9472f3808a84c2e` on the unprotected `review/interactive-dependency-confirmation` branch. Main remained at `9db79bc9f9a9bb6b16d98edf5fc7cbf53666a75f`. [Installer validation for the exact review commit](https://github.com/YusainiU/Legal-Desk-Assistance/actions/runs/50335883718) passed and published zero artifacts. The deployment results above come from the operator checkpoint. Keep the original report and checksum manifest in private evidence storage. The disposable result leaves intended-host writer exclusion, protected artifact provenance and interrupted manual restore open.

## Installation and configuration

Follow [installation](installation-and-upgrade.md) and [configuration](environment.md). Retain these settings on the production application.

```dotenv
SECURITY_AUDITOR_REMEDIATION_ENABLED=false
SECURITY_AUDITOR_ALLOW_PRODUCTION_REMEDIATION=false
SECURITY_AUDITOR_ROLLBACK_ENABLED=false
```

Use [isolated preparation and signed review](update-proposals.md) for acceptance. Pin the protected helper outside the candidate tree. The execution helper reviewed at Auditor `94bcd9c` has SHA-256 `8275548f9a2359e21d29c0d2b0c77f169488c5ad927f2aa0186e17c85cc41a17`. A compatible host must already support admission checks. The lockfile proposal cannot upgrade the Auditor itself.

## Solo-operator key custody

For the signed approval path, the operator approved automated verification and a signed owner attestation in place of the human custody witness. Record exclusive key custody and the absence of the key or a forwarded signing agent on CI and the deployment host as owner-attested. Automated verification establishes control of the pinned key for a fresh challenge. For terminal confirmation, document who can authenticate to the deployment account and how the web identity and unattended jobs are excluded.

Use trusted copies of `bin/verify-key-custody` and the documented OpenSSH policy. Run the verifier as the non-root policy owner in an approved environment. The policy directory must be mode 0700 and its `target` and `allowed_signers` files mode 0600. Use the explicit `administrator ssh-ed25519` entry for the expected public key. Obtain the expected `SHA256:` fingerprint from your previously trusted public key record. On the signing workstation compare it with `ssh-keygen -l -E sha256 -f /absolute/path/to/owner-key.pub`.

1. Generate the request on the verifying side. Set `POLICY` to the protected policy directory, `REQUEST` to a new file in a private directory, and the other variables to the intended installation, reviewed full commits and expected fingerprint. Keep the original request under the verifier's control.

   ```bash
   umask 077
   bash bin/verify-key-custody request "$POLICY" "$INSTALLATION" "$AUDITOR_SHA" "$APP_SHA" "$FINGERPRINT" > "$REQUEST"
   ```

2. Transfer a copy to the signing workstation. Read the complete statement and verify its installation, commits and fingerprint. Sign only if the custody statements are true. Return the detached signature while keeping the private key and any forwarded agent on the signing workstation.

   ```bash
   ssh-keygen -Y sign -n security-auditor-key-custody-v1 -f /absolute/path/to/owner-key "$REQUEST_COPY"
   ```

3. On the verifying side, verify the returned `SIGNATURE` against the locally retained `REQUEST` within 15 minutes of request issuance. Save the dated verification output, request and signature privately with the owner name and the evidence record. Generate a new request if the policy changes or the challenge expires.

   ```bash
   bash bin/verify-key-custody verify "$POLICY" "$INSTALLATION" "$AUDITOR_SHA" "$APP_SHA" "$FINGERPRINT" "$REQUEST" "$SIGNATURE"
   ```

The verifier uses a custody-only signature namespace and binds the challenge to the installation, both commits, exact public key and policy digest. A previous response fails against a fresh challenge. This attestation supplies custody evidence only. The deployment workflow still requires its own signed, short-lived approval and atomic receipt. Run `bash tests/key-custody.sh` to exercise the automated checks with disposable keys.

## Minimum acceptance record

An independent reviewer should identify the exact Auditor and host commits, installation ID, protected CI run, reviewer, date, result and private evidence location for each row. Record exceptions as blocked. Share fingerprints and redacted results only.

| Control | Evidence required before a production decision |
|---|---|
| Administrator | For terminal confirmation, establish that the operator alone can use the trusted deployment terminal and that unattended jobs and the web identity have no access. For the signed path, retain the signed owner attestation and verifier result for the pinned Ed25519 key, current policy and exact installation, or record the independent witness's fingerprint, custody and policy checks. |
| Approval | Verify the candidate results, installation and full base and candidate IDs. For terminal confirmation, preserve the dated operation record and verify that a changed revision or protected asset record refuses promotion. For signed approval, verify the execution purpose, synchronized time, valid signature at preparation and claim, age under 900 seconds and one atomic receipt. Preserve the evidence across failure, restore and redeploy. |
| Execution | Identify the non-root deployment and PHP-FPM accounts and their effective groups. Verify resolved executable paths and the ownership and permissions of their parent directories. Check the clean environment, private caches and protected Git, signer policy, receipt and backup paths. Review permissions and ACLs on the intended host, then demonstrate source and dependency reads and denied deployment-path writes under the web identity on an approved equivalent. Include replacement via writable parent directories in the check. Review download credentials and PHP trust separately. Bubblewrap covers only the offline frontend build. |
| Writers | Inventory request traffic and in-flight requests, queues, scheduler, integrations and other deployment tools across every instance. Identify the control that prevents each writer from starting again. On an approved equivalent witness draining, verify both locks and application admission under contention, and show that supervision and restart leave writers held. Record the authorised owner and conditions for reopening. A signed pause is an attestation. It cannot independently establish process state. |
| Inputs | Capture the baseline revision and checksums, tested runtime package versions and references, npm lock and complete CI asset hashes. Verify trusted transfer, same-filesystem moves, available space, maintenance ownership and protected backups. No migration or data restore belongs to this update. |
| Health | Record the actual HTTPS origin, base path, certificate trust, proxy route, document root, PHP-FPM pool and all serving instances. Review the intended route and protected probe design with the host owner. The review probe supports the disposable testing listener and the dedicated PHP-FPM fixture with OPcache disabled. A production-capable health check requires separate review. On an approved equivalent, prove worker and OPcache freshness across promotion and restore, reject a stale worker or cached response, and verify JSON health, the welcome page and every served asset against CI. Keep maintenance cookies off other origins. Verify failed health prevents reopening. |
| Recovery | Assign the recovery owner and backup custodian. On an approved equivalent, interrupt promotion and restart with the writer hold intact. Before further action reconcile locks, receipt, maintenance identity, revision and original, staged and failed trees. Exercise an independent manual restore from the verified backup on a disposable target, including the baseline revision and checksums, running PHP, HTTPS and asset health, and receipt retention. Preserve the interrupted state and its evidence. Missing runtime, changed ownership, unresolved history or ambiguous state requires operator review. Reopening requires demonstrated restoration and release by the maintenance owner. |
| Outcome | Verify installed Composer versions and references, exact asset bytes and fresh `php artisan security:audit --composer --npm` results on the promoted target. Require exit 0 and explicit passes for both. Retain redacted output, failed checks, approvals and recovery evidence privately. |

## Independent handoff

- The separate technical assessment of Legal Desk `0b32361` predates the freshness correction. The follow-up addresses the stale runtime finding for the disposable fixture. Independent reassessment and production evidence are pending.
- **Deployment operator** — record the trusted terminal and account controls if using terminal confirmation. For the signed path, retain the signed custody statement and automated verification record. Keep private key material off CI and the deployment host.
- **CI and deployment owners** — record protected provenance for the exact candidate's lock diff and asset manifest, the approval and receipt lifecycle, trusted transfer, executable paths, account boundaries and the verified baseline. The installer smoke run establishes test success. Obtain a protected candidate asset record separately.
- **Host and recovery owners** — supply a redacted target inventory and identify the outstanding writer restart, target pool and routing, and interrupted restore evidence for independent review. Collect target evidence within the operator-approved scope.
- **Independent reviewer** — create a dated record with both repository SHAs, installation ID, protected CI run and artifact digest, target configuration revision or digest, reviewer role and conflicts, and per-control Pass, Fail or Blocked results. Give each item a private evidence reference, the person or automation that verified it, and an owner for any gap. Record the applicable approval control and attribute the final decision and its scope.

Production acceptance remains blocked pending independent verification of the intended host and an attributable final decision for the exact versions and configuration. Only the operator may authorize production enablement after independent acceptance. Deployment, merge, tagging and publication are separate decisions.
