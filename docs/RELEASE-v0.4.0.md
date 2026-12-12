# v0.4.0 release candidate

Dashboard-driven remediation orchestration for dedicated nonproduction Linux hosts.

## Changes

- Durable approved requests and dedicated service execution without a manually started queue worker.
- Native authenticated local controller transport, workload exclusion and evidence-backed restoration.
- Dashboard readiness and lifecycle reporting.
- Staged infrastructure installer, explicit provisioning and systemd timer activation.

Changes since the published rc.4 include guarded recovery of an interrupted release after reboot and refusal to claim a remediation request when enabled application verification fails preflight.

## Validation

At `3254aee`, all 61 package PHP scripts passed on PHP 8.4.28 using a copy of the development workspace's installed dependencies in an isolated checkout. The live recovery smoke test verified baseline ownership and modes. The supplementary-group case was skipped in that run because no assignable group was available. Earlier disposable WSL acceptance exercised supplementary-group restoration. See the [compatibility matrix](compatibility.md) and [recovery portability evidence](infrastructure-acceptance.md#recovery-portability-follow-up).

The release-check revision `ef7d804` passed 83 Python controller tests, 24 PHP regression scripts and 12 Rust transport tests. Composer strict validation and syntax checks on 194 PHP files passed. The history secret scan reported zero findings.

Disposable Legal Desk Assistance rehearsals exercised the installer, dashboard-approved and manual Composer updates, dependency readability under workload identities, exact-revision reconciliation after an Ubuntu WSL restart, and archival retirement. A separate WSL fixture verified release at the eight-workload inventory limit. The final Legal Desk fixture was retired and its app, SQLite database and dependencies were removed after evidence was archived. See the [acceptance record](infrastructure-acceptance.md).

The retained rc.4 fixture subsequently passed manual and timer-triggered remediation and a read-only lifecycle follow-up. The recovery development branch passed restricted-environment recovery tests on PHP 8.4.28. See the [rc.4 acceptance and portability evidence](infrastructure-acceptance.md#recovery-portability-follow-up) and the [framework compatibility matrix](compatibility.md).

At `edf6cc3`, all 12 native transport tests passed under the current WSL account outside the command sandbox. An offline, lockfile-pinned release build exited 0 and produced the local binary with SHA-256 `1eef963f01c8c7436b8c0fdbcbec0fe8c1705f9c628069d0ff0b8c0e0173b052`.

The [Legal Desk dashboard rehearsal](infrastructure-acceptance.md#legal-desk-dashboard-submission-on-rc4) verified an authenticated rc.4 update submission, coordinator completion and restored workload health on a disposable WSL host.

## Deployment

See [Automated remediation installation](automated-remediation-installation.md). Automation is opt-in. Production mutation remains unsupported. Keep automation disabled on unvalidated hosts. Initial administrator provisioning is required. Do not bypass unresolved recovery state.

Independent security review and operator approval remain pending. Scheduled activation requires separate operator approval and validation of the intended guarded topology. A Windows restart exposed an interrupted-release defect in the published rc.4 helper. The development fix passed the [WSL reboot recovery rehearsal](infrastructure-acceptance.md#windows-reboot-during-release-on-wsl-2). The [interrupted acquisition rehearsal](infrastructure-acceptance.md#windows-reboot-during-acquisition-on-wsl-2) and [interrupted mutation rehearsal](infrastructure-acceptance.md#windows-reboot-during-mutation-on-wsl-2) verified that unresolved operations retained their admission barriers and refused ordinary workload startup on that topology.
