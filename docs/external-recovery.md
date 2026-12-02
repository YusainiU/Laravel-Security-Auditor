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
