# External recovery utility (experimental)

Run as a non-root recovery account on Linux with PHP 8.3+, POSIX and GNU coreutils. Install outside the application and its vendor directory, under a canonical, account-owned parent that is not group/world writable.

```bash
mkdir -p "$HOME/.local/share"
bash install-recovery.sh "$HOME/.local/share/security-auditor-recovery-v2"
bash "$HOME/.local/share/security-auditor-recovery-v2/run-recovery.sh" --help
```

Use the launcher, not direct PHP execution, for installed bundle integrity checks. It checks the fixed file inventory, owner, modes, link count and local SHA-256 manifest before PHP runs. These checks detect accidental changes, not malicious modification of the launcher and manifest by the owner. Use a trusted source checkout and trusted ancestor directories.

Upgrade side by side:

```bash
bash update-recovery.sh "$HOME/.local/share/security-auditor-recovery" "$HOME/.local/share/security-auditor-recovery-v2"
```

Use either install or update, not both for the same destination. Existing bundles are never overwritten. The operator explicitly selects the new path after testing; no automatic activation or removal occurs.

Run bash tests/external-recovery-smoke.sh and php tests/interrupted-recovery-smoke.php from the source checkout. The external test checks launcher integrity and upgrades, not actual external reversal. The PHP suite tests fixture reversal separately.

Live application recovery, linked package recovery, interrupted reversal and power-loss recovery are not supported. Production remediation remains disabled.

## Coordinated fixture recovery (v4)

Install into a fresh private directory using `bash install-recovery.sh "$HOME/.local/share/security-auditor-recovery-v4"`. Keep previous bundles unchanged. The v4 launcher supports:

```bash
bash "$HOME/.local/share/security-auditor-recovery-v4/run-recovery.sh" coordinate "$FIXTURE_ROOT"
bash "$HOME/.local/share/security-auditor-recovery-v4/run-recovery.sh" coordinate "$FIXTURE_ROOT" --confirm
```

Without confirmation the coordinator only inspects transaction evidence under the deployment lock. With confirmation it reverses exactly one verified interrupted transaction; ambiguous, malformed or multiple unresolved transactions require manual review. A blocked result exits 1. Preserve all evidence. A replacement refuses any existing transaction entry, including terminal entries; use a fresh disposable fixture for another replacement. A clear coordinator result does not authorize another replacement in the same fixture.

Linked recovery supports matching declared and locked Composer path repositories using relative ../../packages/ links only. It does not support changed topology or arbitrary links. The external launcher verifies bundle integrity but is not a signature or protection against a malicious account owner. SIGKILL tests do not establish power-loss durability. No live application, worker or production recovery integration is enabled.

## Live application preparation (v5, non-production only)

Before protected background mutations, stop competing workers and schedulers, drain requests, run `php artisan down`, and run only the dedicated remediation worker with `--force --queue=security-remediation --timeout=1800 --tries=1`. Queue submission must occur before maintenance mode; prevent the job from being consumed until the maintenance window. Maintenance mode is not proof of quiescence. Stop the dedicated worker after the job; do not bring the app up while a pending marker remains. Direct security:fix --apply is disabled. Backup deletion and retention refuse a pending marker.

Install v5 separately. With all application processes stopped, use the same non-root worker account:

```bash
bash "$HOME/.local/share/security-auditor-recovery-v5/run-recovery.sh" live inspect /canonical/application/path
bash "$HOME/.local/share/security-auditor-recovery-v5/run-recovery.sh" live stage /canonical/application/path
```

These commands verify the marker and backup and stage a private offline copy. They do not replace live dependencies, clear the marker, or start the application. Preserve evidence and arrange supervised recovery; do not delete pending.json to bypass the guard. No live transactional restoration or production authorization is provided. The workspace remains inside application storage and must survive deployment; external backup and host-level quiescence are required. No power-loss durability guarantee.

## Experimental v6 restoration (isolated non-production testing only)

Install into a fresh v6 directory. Stop all HTTP traffic, workers, schedulers and external deployment processes. Use file-based Laravel maintenance mode (storage/framework/down). As the non-root owner of the application and backup, run the external launcher with `live restore /canonical/application/path --confirm-quiesced`. This is explicit operator attestation, not automatic process detection. Never run against production.

The restore preserves existing components under the private transaction directory and installs verified staged components on the same filesystem. Only existing ordinary components and matching Composer path link topology are supported; missing vendor, changed topology, unsafe ownership, hardlinks and ambiguous layouts are refused. Repeating restore reconciles complete rename boundaries using persisted identities. Incomplete preparation, altered evidence or power loss may require manual intervention. No automatic reversal of the live restore is provided.

Keep maintenance mode active. Review restored content and run isolated application checks without changing the restored dependencies. Then explicitly invoke `live finalize /canonical/application/path --confirm-quiesced` to reverify the completed layout and clear the marker. This does not update database job history or start workers. Reconcile job history separately before resuming service. Preserve original files and transaction evidence. No automatic production authorization, process supervision, or directory fsync guarantee is provided.

## Recovery smoke test portability

Run `php tests/live-recovery-smoke.php` and `php tests/interrupted-recovery-smoke.php` from the package checkout. The tests use temporary fixtures. If the test process cannot assign any supplementary group to a file, the live recovery smoke test reports a skip for that setup and still verifies restored group ownership and permission modes against the captured baseline.
