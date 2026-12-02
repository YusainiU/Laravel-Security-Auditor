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
