# Systemd runtime topology correction

The original profile stores systemctl execution records including timestamps, PID and execution result. The corrected validator ignores recognized runtime suffixes while retaining command configuration. Existing profiles remain readable.

## Dedicated nonproduction acceptance

Keep the remediation timer disabled and ensure no operation is pending or unresolved. Do not delete admission or recovery state. Run `python3 -m unittest discover -s infrastructure/controller -p 'test_*.py'` from the reviewed checkout. Inspect the change and stage the corrected topology.py in a root-owned protected directory. Stop the controller only when idle, back up its installed topology.py, install the reviewed replacement root:root mode 0644, and restart the controller. Run the native capability request and `security:remediate --check` as the configured service account. Do not enable the timer unless readiness and isolation requirements pass. A positive capability check does not prove complete remediation or host restoration. If the upgrade fails, keep the timer disabled and restore the previous controller file only while idle. No profile reset, database migration or native rebuild is required for this targeted correction.

This change is a release candidate fix, not production support. Actual host acceptance remains required.
