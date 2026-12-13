# Legacy orchestration retirement

This is an opt-in development feature for a dedicated non-production Linux host. It records that an administrator retired a failed legacy installation after independent review. It cannot restore services, reconcile a release, repair a dependency tree or activate another controller.

See the [security review, DBA procedure and disposable acceptance gates](retirement-acceptance.md) before rehearsal.

## Outcome and boundaries

| Before | After approved retirement |
|---|---|
| Orchestration at revision 8 in `review_required` | Revision 9 in `retired` |
| Completed Composer history, release unconfirmed | Original remediation row unchanged |
| Active slot 1, ownership and release intent retained | All retained, including the original digests |
| Controller journal and admission archive | Unchanged |
| Current operator's maintenance file | Unchanged |
| Submission and execution | Still blocked, even with a fresh observation |

The ordinary state machine cannot enter or leave `retired`. The unique slot prevents another claim. The shared submission transaction also checks unresolved orchestration on the primary database before inserting manual, rollback or automated work. Keep the ordinary package migrations current even when orchestration is disabled. The readiness, lifecycle and coordinator checks still require review. The dashboard identifies retirement separately from completion or refusal. Neither a manual queue nor rollback is a fallback. There is no command here to release the reservation. Any replacement deployment needs a separate reviewed design for transferring responsibility, independent host acceptance and explicit activation approval.

Use ordinary [release reconciliation](automated-remediation-installation.md#completed-updates-awaiting-release-review) when its evidence is available. This narrow procedure accepts only a completed Composer operation at the legacy revision with passing baseline and after PHPUnit checks, **both** release digests absent, an expired original approval matching a verified pre-update backup, retained maintenance ownership, release intent and active slot. Partial, malformed or newer evidence requires investigation.

## Administrative prerequisites

- Keep the original application database, complete backup directories, controller journal, admission records and system logs under independent retention. Verify the archive belongs to this application and operation, including the workload inventory and former working directories. A hash alone cannot establish provenance.
- Use a separate trusted administrator for archive review and signing. Keep the Ed25519 private key off the application host. Provision its dedicated public key at `/etc/security-auditor/retirement.pub` as 64 lowercase hexadecimal characters with an optional newline. The file must have one link. The file and parent directories must be root-owned, free of symlinks and unwritable by group and others. The remediation identity must be able to read it. Use a distinct key per host and retain its fingerprint independently. PHP sodium is required for verification.
- Have the database administrator review the optional [migration](../database/retirement/2026_12_12_000001_create_orchestration_retirements.php) separately. It is outside automatic package migrations. Use a disposable rehearsal first. For approved SQLite installations, use Laravel's migration path option for `vendor/simplydigital/laravel-security-auditor/database/retirement`. The migration creates an append-only ledger and rejects routine rollback. SQLite and transactional MySQL are tested. MariaDB requires separate validation. Other drivers are refused.
- MySQL binary logging can restrict trigger creation. Arrange installation through an authorized database administrator. Never grant the application administrative privileges or weaken server logging or trust settings for this feature. Verify the update and delete triggers and InnoDB tables independently. MySQL may commit partial DDL. The required timestamp column is installed last. Stop and investigate any migration error. SQLite also guards against replacement inserts. The command checks SQLite triggers and MySQL storage engines. It relies on the MySQL administrator to maintain the triggers.
- Restrict the service to SELECT and INSERT on the ledger and deny web access to its contents except for any required read-only retention checks. Deny application DDL privileges. Retain the signed evidence separately. A database owner can alter schema, remove triggers or replace a database. The ledger contains private operation metadata. Do not copy it to public logs.
- Require explicit operator approval before any target change. Exclude all entry points, including web, queues, scheduled jobs, development servers and deployments. Verify the old workload units are removed, the former host is decommissioned and automatic restart is impossible. Keep other installations isolated. The collector cannot discover unmanaged processes or prove an operator's inventory is exhaustive.
- Use a **new** file maintenance session controlled by the reviewing operator. Never reuse or remove a maintenance file held by someone else. The command verifies its identity and leaves it in place. Configure the dedicated non-root service UID, the shared atomic cache lock, the deployment lock and database queues. Ensure no other requests, recovery markers or unresolved jobs exist. Use the same non-production application path, database and service identity throughout.

## Review sequence

1. After separately authorized isolation, create a fresh verified `security:backup-create` snapshot under the service identity. Keep its `manual-...` identifier. This is the new baseline. Never put its hashes into the historical verification fields.
2. As that identity, run the inspection below. Inspection takes coordination locks and reads the database and files. It writes no retirement history. Protect the output. It includes the operation, backup identities, current path, file hashes and proposal SHA-256. The proposal commits to both original database rows, the installed public key, persistent database identity, application filesystem identity, service UID, current maintenance identity, both backup inventories and current dependency digests.

```sh
php artisan security:orchestration-retire OPERATION 8 BASELINE --inspect --confirm-quiesced
```

3. Independently compare the proposal to the evidence on the original machine. From a trusted copy of the reviewed [collector](../infrastructure/controller/review_retirement.py), an authorized administrator with read access to the protected archive collects the compact JSON below. Supply the complete former inventory, replacing the example names. The collector only reads files and systemd properties. Preserve its exact stdout privately.

```sh
/usr/bin/python3 -I -B /trusted/review_retirement.py /var/backups/security-auditor-retired.EXAMPLE OPERATION PROPOSAL_SHA256 old-web.service old-queue.service
```

The collector checks the archived `state/` subtree, root ownership and modes, operation identity, journal in `releasing`, admission in `review_required`, identical barrier and restoration intent, absence of restoration completion, and absence of the old units. It refuses matching live controller or admission records. An unrelated live barrier stays untouched. The archive and the current application must be reviewed together. A copied archive or an absent unit alone is insufficient.

4. Only after independent sign-off, sign the exact compact JSON bytes with detached Ed25519 using the administrator's offline signing system. Do not add a newline or reformat the JSON. Supply the signature as 128 lowercase hexadecimal characters. The signing decision attests to physical retirement, the reviewed proposal, archive hashes and unit inventory. The application verifies the signature and its binding to the proposal. It cannot inspect root-only infrastructure from the service account. Never sign arbitrary operator-provided JSON. The approval expires 900 seconds after collection. A future timestamp is refused.
5. Under separate authorization to **record retirement**, use the same service identity, approved JSON and signature. Keep the quiescence and maintenance session intact. The values in this example are shell variables for public verification material. Never supply a private key.

```sh
php artisan security:orchestration-retire OPERATION 8 BASELINE --confirm-quiesced --confirm-retirement \
  --approval="$APPROVAL_JSON" --signature="$SIGNATURE_HEX"
```

6. Confirm the ledger row, signed evidence digest, revision 9, retained slot and ownership, unchanged remediation row, unchanged maintenance file and blocked coordinator independently. The retention planner and deletion command protect both referenced backups even under deletion override. Preserve the archives. Do not start a timer or manually reopen services.

Exit 0 means the requested inspection or recording completed. Exit 1 requires independent review. Re-read state after any interruption or uncertain commit. Never retry by changing evidence. A new review is necessary after maintenance replacement, dependency changes, key rotation, lock loss or expiry. The ledger insert and exact revision update share one transaction. Duplicate retirement is refused.

## Verification

Run `php tests/orchestration-retirement-regression.php` in a package checkout with dependencies, and `python3 -B -m unittest discover -s infrastructure/controller -p 'test_*.py'`. The PHP fixture uses a temporary file-backed SQLite database, real file locks and snapshots, simulated system key storage and ephemeral signing keys. The controller tests substitute the protected archive and systemd boundary. No test establishes acceptance of a particular deployment.
