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

## Candidate test sequence

1. **Provision and establish a baseline.** Use a disposable systemd host with separate remediation and workload identities, an isolated database, and a reviewed installation of the package, controller and transport from the same revision. Keep the timer disabled. Record the workload inventory, active states, dedicated queue counts, manifest hashes and maintenance ownership before submitting a request.
2. **Verify dependency access and one successful release.** Start one approved request manually. Verify that every configured workload identity can read newly installed dependencies and traverse their directories, and that private state remains inaccessible to the workload accounts. Confirm only previously active workloads restart, that they hold their shared locks, and that the application responds after the controller and application record release.
3. **Verify refusal and recovery.** On isolated fixtures, remove read access for one workload identity and confirm that the operation refuses success and retains recovery evidence. Test interruption before release confirmation and after restoration evidence is written. Verify that recovery requires the matching operation and revision and that repeated reconciliation leaves history intact. Confirm a subsequent independent request can complete without removing prior evidence.
4. **Review the evidence.** Record the candidate revision, observed runtime identities, host and application states, dependency hashes, queue counts and exit codes. Leave the timer disabled until activation is separately approved.

The local suite exercised 59 Python controller tests and 12 Rust transport tests on this candidate. The workload identity tests verify the credentials passed to the probe with test doubles. The deployed UID, GID and group access checks occur in step 2.

## Recovery

Do not delete admission records, release journals, locks or application recovery markers to force a successful result. Preserve evidence and independently verify dependency integrity, maintenance ownership, queue settlement and workload topology before any manual recovery. A stopped controller is not proof of exclusion.

## Current blockers

The configured dedicated provider implements guarded startup, durable admission finalization, and recovery of a previously authorized release. Unprovisioned hosts remain unsupported. The Laravel acceptance run used a disposable application launched through Composer. The dedicated systemd acceptance gates above still require live evidence for the current candidate before activation.
