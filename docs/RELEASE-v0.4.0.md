# v0.4.0 release candidate

Dashboard-driven remediation orchestration for dedicated nonproduction Linux hosts.

## Changes

- Durable approved requests and dedicated service execution without a manually started queue worker.
- Native authenticated local controller transport, workload exclusion and evidence-backed restoration.
- Dashboard readiness and lifecycle reporting.
- Staged infrastructure installer, explicit provisioning and systemd timer activation.

## Validation

At revision 367f4f0, the developer reported passing 40 Python controller tests, 19 PHP orchestration suites and 12 Rust tests, with a clean working tree. Composer validation and PHP, Python and Bash syntax checks passed at the preceding implementation revision.

These are selected component regressions, not a complete package or deployed-host acceptance test. Actual installer execution, positive dashboard-to-host remediation and real systemd workload restoration remain unverified.

## Deployment

See [Automated remediation installation](automated-remediation-installation.md). Automation is opt-in. Production mutation remains unsupported. Keep automation disabled on unvalidated hosts. Initial administrator provisioning is required. Do not bypass unresolved recovery state.

This candidate is not a declaration of production readiness. Host deployment validation is a separate activity.
