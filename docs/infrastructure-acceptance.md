# Infrastructure acceptance gate

Status: experimental, activation prohibited. The manual remediation workflow remains the supported option. Production mutation remains prohibited.

## Mandatory acceptance

Use a disposable Linux systemd host with dedicated non-root workloads and no shared application services. Do not install candidate units on a live application.

Before activation, demonstrate:

- Root-owned controller, configuration, helper executables and persistent state; no writable ancestors or application-controlled root execution.
- Complete workload inventory, guarded entry points, exclusive lease, empty competing cgroups and no pending activation jobs.
- Persistent admission state initialized only during explicit provisioning.
- Controlled restoration restricted to previously active units, without granting arbitrary callers a startup bypass.
- Durable release intent and matching completion evidence; normal admission remains denied until release is committed.
- Interrupted acquisition, mutation and restoration retain unresolved state across controller restart and host reboot.
- Failure to restore any service prevents completion and requires operator review.
- A second operation succeeds without deleting previous recovery evidence.
- Bounded controller operations compatible with native transport deadlines.
- Actual authorized dashboard submission, duplicate refusal, cross-user status isolation and completion reporting.
- Installation, upgrade and removal refuse unresolved operations and never silently reopen admission.

## Recovery

Do not delete admission records, release journals, locks or application recovery markers to force a successful result. Preserve evidence and independently verify dependency integrity, maintenance ownership, queue settlement and workload topology before any manual recovery. A stopped controller is not proof of exclusion.

## Current blockers

Controlled startup and final admission commit are not implemented. The dedicated provider reports unsupported and the daemon uses a disabled backend. Component tests do not establish host acceptance. No installer may activate these candidates until the above gates are satisfied.
