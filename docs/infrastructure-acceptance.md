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

The local suite exercised 83 Python controller tests and 12 Rust transport tests on this candidate. The workload identity tests verify the credentials passed to the probe with test doubles. The deployed UID, GID and group access checks occur in step 2.

## Recovery

Do not delete admission records, release journals, locks or application recovery markers to force a successful result. Preserve evidence and independently verify dependency integrity, maintenance ownership, queue settlement and workload topology before any manual recovery. A stopped controller is not proof of exclusion.

## Ubuntu WSL acceptance on 9 December 2026

A disposable Legal Desk Assistance instance used the package and transport from `cceb17c` with this candidate's controller capability correction. The timer stayed disabled and inactive.

| Case | Observed outcome |
|---|---|
| Unreadable baseline | The runtime probe refused before mutation. The synthetic dependency stayed at 1.0.0, no backup or recovery marker was created, and the admission barrier remained held. |
| Controlled update | The synthetic dependency reached 1.0.1 and was readable by the workload account. Both guarded workloads returned active and health returned HTTP 200. |
| Interrupted restoration | After the second update to 1.0.2, a disposable fault hook exited the controller after restoration evidence was persisted. The barrier and review state remained. The offline helper confirmed release, and the Artisan command reconciled the exact operation and revision. |
| HTTP dashboard submission | A synthetic super administrator signed in through Fortify over loopback HTTP. Actual Livewire requests audited, previewed, and approved only the update from 1.0.2 to 1.0.3. The coordinator completed it and the workloads returned active. |
| WSL distro restart | The interruption was armed before writing the restoration result. After restarting Ubuntu, the same operation and application revision survived with the barrier and restoration intent intact. A recovery attempt exposed unconditional `reset-failed` on inactive units. With the corrected helper, the same operation released, reconciled, and returned both workloads to service. HTTP health returned 200. |
| Offline lifecycle checks | The host check refused while the controller and guarded workloads were active. The host and application checks both passed after the units stopped. The same workloads were restarted and returned HTTP 200. The timer stayed disabled. No installed files or durable state were replaced. |
| Controller runtime refresh | The offline refresh archived the prior runtime and preserved the admission and journal checksums. The same workloads restarted and returned HTTP 200. |
| Archival retirement | The offline retirement helper archived the disposable units, runtime and durable state. The app manifests and SQLite checksums matched after retirement. The host listed zero matching unit files, and the live runtime and state paths were absent. |
| Controller timing | A separate WSL fixture used two guarded systemd services without a Laravel app or database. A normal release returned in 0.888 seconds and restarted only the previously active workload. A 35-second stop reached the 20-second per-command cap and returned `uncertain` in 20.083 seconds, before the 30-second transport limit. The matching admission barrier and `acquiring` state remained. |
| Eight-workload controller timing | A disposable WSL systemd fixture provisioned eight guarded services in a 3,479-byte profile. Capability returned in 0.056 seconds, acquisition in 0.541 seconds, dependency verification in 0.317 seconds, and release in 1.170 seconds. All eight services were quiescent while held. Release restored the original six active services and left the other two inactive. The fixture was retired with its evidence archived and the timer disabled throughout. |
| Multi-user HTTP dashboard | A separate disposable Legal Desk app exercised two Fortify/Livewire sessions. One approval created one pending orchestration and one history row. Replaying that approval and submitting a second user's valid preview were refused. Only the submitting user saw the pending job ID and status. Composer manifests and the installed dependency stayed unchanged, and no worker job was created. |

## Current blockers

The configured dedicated provider implements guarded startup, durable admission finalization, and recovery of a previously authorized release. Unprovisioned hosts remain unsupported. Live WSL acceptance established controlled dependency mutation, restored workload access, and recovery from one interrupted release point. Recovery across an Ubuntu WSL distro restart also passed. This run exercised a distro restart on the test machine. The fresh installer refuses an existing installation. Offline host and application lifecycle checks are available to review a proposed refresh or retirement. The offline maintenance helper supports a controller runtime refresh and archival retirement. Both actions passed on the disposable WSL instance. The fixture was left offline after retirement. Activation requires a separate review.


## Release review scope

The observed WSL cases support review of a non-production candidate for dedicated hosts. The Legal Desk fixture used two workloads and an offline synthetic Composer dependency. A separate WSL fixture tested controller timing at the eight-workload inventory limit. Tests across an Ubuntu WSL distro restart do not establish behavior after a physical host reboot, and the HTTP dashboard test did not exercise browser rendering.

The package suite checks approval replay, duplicate claims, stale revisions, and per-user status lookup. The single-operator HTTP case exercised the real systemd coordinator. The separate multi-user HTTP case used a synthetic readiness observation and left the only request pending, so it covers submission and status isolation without running a controller. The acquisition and mutation rehearsals below cover the tested Windows and WSL topology. The controller applies a shared 27-second budget to each authenticated exchange, including systemd polling and dependency probes, inside the native transport’s 30-second budget. Timeout regressions verify that an interrupted operation retains its transitional journal and a late probe does not report success. A deliberately slow systemd stop was exercised in WSL. The controller regression covers serialization of an eight-service inventory against the existing 4,096-byte limit and verifies command drift detection with both profile formats. Live eight-workload timing passed for synthetic services. Review workload stop, startup and dependency verification times for each target host. Keep automated activation disabled pending review of the target topology.

## Development branch release checks on 9 December 2026

At `ef7d804`, 83 Python controller tests, 24 PHP regression scripts and 12 Rust transport tests passed. The PHP rerun covered orchestration, administrative acknowledgement, host quiescence and native transport. It used the candidate source in an isolated checkout with dependencies from the local package checkout. The Rust suite used the locked dependencies offline under normal WSL Unix-socket permissions. All 194 checked PHP files passed syntax validation, Composer metadata passed strict validation, and Gitleaks reported zero findings across 820 reachable commits.

The development branch is ready for non-production release review. Before enabling automatic remediation on a target host, review its guarded service topology and timing, and verify recovery on that host. The [December 10 rehearsal](#windows-reboot-during-release-on-wsl-2) covers interrupted release on the tested Windows and WSL topology. The [interrupted acquisition rehearsal](#windows-reboot-during-acquisition-on-wsl-2) and [interrupted mutation rehearsal](#windows-reboot-during-mutation-on-wsl-2) also passed.

## Separate Legal Desk activation rehearsal

A fresh disposable Legal Desk instance used candidate `070a668` and a new SQLite database. The dedicated remediation identity passed the offline application lifecycle check. The first manual coordinator run advanced the synthetic dependency from 1.0.0 to 1.0.1 and restored both guarded workloads with HTTP 200.

The second run interrupted restoration. The operator verified that operation `b9334525-10df-4d10-a9d9-1750a44d87aa` retained its admission barrier and application revision 8 across an Ubuntu WSL restart. The offline helper confirmed release, exact-revision application reconciliation succeeded, both workloads became active, and HTTP health returned 200. The timer stayed disabled and inactive.

## Published rc.3 recovery permission finding

A fresh Legal Desk fixture using the published tag reached guarded remediation. Its synthetic update archive was unreadable to the remediation account. Recovery restored and independently verified the baseline manifests and dependency tree, but the guarded runtime probe returned exit 2. The restored manifests and dependency roots were private to the remediation identity, and restored files had lost the workload group. The failed operation retained its admission barrier, maintenance ownership and pending recovery evidence. The timer stayed disabled.

The development fix captures baseline dependency modes and groups before mutation and applies them to the staged replacement inside the private recovery workspace. Local recovery checks pass, including supplementary group ownership and setgid preservation. A fresh Legal Desk fixture at `eee01ac` injected a synthetic install failure after the lock update. The coordinator retained operation `79620deb-39e8-492e-a3e8-a8f2582ed142` at revision 6 for review. Remediation history recorded `rolled_back`, recovery verification passed, and the guarded `auditor-web` account could read the restored dependencies at baseline version 1.0.0. Both workloads remained stopped under the held barrier. The timer stayed disabled.

## Published rc.4 manual acceptance

The retained disposable Legal Desk instance installed `v0.4.0-rc.4` from the exact tag and used a fresh SQLite database. The previous synthetic dashboard database was preserved separately. A fixture ACL correction gave the remediation account read and execute access to the offline Composer wrapper. All nine worker permission checks and the guarded preflight then passed.

The manual coordinator run advanced the synthetic dependency from 1.0.0 to 1.0.1 under remediation ID `7fbe7dc4-6377-45f8-a765-0119326750ba` and exited 0. The guarded account could read the installed dependencies, both workloads returned active, HTTP health returned 200, and the application lifecycle check reported settled evidence. The remediation timer remained disabled and inactive.

The installed rc.4 timer was started temporarily for a scheduled dispatch rehearsal on the retained instance. The journal recorded three successful coordinator starts, each reporting `no_request`, followed by the timer stopping. The rehearsal script failed to recognize the first trigger from the systemd timestamp property and stopped the timer at its timeout. The timer stayed disabled and was verified inactive afterward. The controller and both guarded workloads remained active, and HTTP health returned 200. This exercised scheduled dispatch with an empty request queue.

## Published rc.4 timer-triggered remediation

The retained disposable Legal Desk instance approved one synthetic update from 1.0.1 to 1.0.2 under remediation ID `d230297c-b066-42f9-914e-fa2daf7f94cd`. The timer dispatched exactly one coordinator run, then stopped while the run finished. The coordinator reported `completed` and exited 0. The guarded workload account could read the installed dependencies at 1.0.2, both workloads returned active, HTTP health returned 200, and the application lifecycle check reported settled evidence. The timer stayed disabled and was verified inactive afterward.

## Recovery portability follow-up

On PHP 8.4.28, development commit `461a540` passed the live recovery smoke test both directly and through a freshly installed temporary external launcher, plus all 258 interrupted-recovery checks. The restricted environment had no assignable supplementary group. Both live recovery runs verified the restored baseline groups and modes. The earlier WSL acceptance exercised supplementary-group restoration.

Read-only checks on the retained rc.4 fixture confirmed that the web service, queue service and infrastructure controller were active, HTTP health returned 200, and the timer was disabled and inactive. The operator ran the application lifecycle check as the remediation account and reported settled evidence with exit 0.

## Published rc.4 scheduled coordinator on PHP 8.5

The retained disposable Legal Desk fixture on WSL ran one approved synthetic update from 1.0.2 to 1.0.3. Temporary unit overrides selected PHP 8.5.13 for the coordinator and a single timer trigger. Composer and the isolated PHPUnit checks ran on PHP 8.5.13. The guarded web and queue workloads remained on PHP 8.4.28.

On 9 December 2026, the timer started at 18:26:29 UTC, dispatched one coordinator at 18:26:34, and stopped at 18:26:59. The PHP 8.5 coordinator reported `completed` at 18:26:57 and exited 0. The timestamp watcher missed the start, so the operator verified the recorded invocation with the systemd journal and checked the exact application records before removing the overrides.

Remediation `69db204d-af46-40c7-919a-c23efe3df611` completed and orchestration `53ce43e3-daa1-4af4-8670-83f6d076eaf0` settled at revision 8. The lockfile version comparison showed only the synthetic update, the installed marker reported 1.0.3, and both application verification runs passed. The original PHP 8.4 coordinator command and timer schedule were restored, the timer was disabled and inactive, and both guarded workloads and the controller were active with HTTP health 200. The application lifecycle check reported settled evidence before and after restoring the service configuration.

## Dedicated WSL 2 rehearsal on PHP 8.5

A fresh Ubuntu 24.04.5 WSL 2 distro used a separate systemd manager and the published rc.4 package. PHP 8.5.13 ran the coordinator, Composer, PHPUnit, and the guarded web and queue workloads. Provisioning used the complete signed PHP package set and a pre-created deployment lock. After the distro idled, the operator restarted the guarded workloads and controller and ran the preflight and rehearsal in one foreground WSL session.

The disabled timer was started for one trigger. Request inspection passed, the coordinator recorded `completed` and exited 0, and the lockfile comparison showed exactly one change from synthetic version 1.0.0 to 1.0.1. Remediation `d52c4ba6-0883-4bd6-8a60-cd3dc09c05cf` completed and orchestration `28f5935f-cd6a-4756-a47f-a206f9cf5fee` settled at revision 8. Baseline and post-update isolated PHPUnit verification passed. Both restored workload identities read the new installed marker on PHP 8.5.13, HTTP health returned 200, and application lifecycle evidence was settled. The timer ended disabled and inactive.

The log was saved outside the disposable distro before it was unregistered. Its SHA-256 is `2c0a113cc6c1aad6738fdf45ae5e17fae191b4e635cf11b2b1ae1ccdb5c875ff`. The disposable virtual disk and installation directory were confirmed absent. The retained Ubuntu fixture returned HTTP 200 after deletion.

## Windows reboot during release on WSL 2

On 10 December 2026, the operator restarted Windows with an interrupted release in the disposable `Auditor-Reboot-Acceptance` distro. The WSL boot ID changed. Operation `1de6f988-99bc-4cd1-86da-f413220c2c2b` retained its admission barrier, matching restoration records and application revision 8. Both previously active services were inactive and dead. The published rc.4 helper waited for readiness and exited 1 before reconciliation.

The patched helper verified that all workloads were stopped, the operation owned the barrier, and the workload lease was available. It used guarded startup for the previously active units and confirmed release. The staged test reconciled that exact operation to `completed` at revision 9 with the active slot cleared and maintenance ownership released. Both services returned active, the guarded web account read the synthetic 1.0.4 dependency marker, and the web health endpoint returned HTTP 200. The timer ended disabled and inactive. The application lifecycle check reported settled evidence and the rerun exited 0.

The original failure and passing rerun logs were retained outside the fixture. Their SHA-256 digests are recorded below.

| Artifact | SHA-256 |
| --- | --- |
| Original failure log | `9242f10d44abc0ecb120778fa8da5d6f4612cbc9083cc6bef1365383fbf6adff` |
| Patched helper | `74f45635ce0fff25d7a611ab29dbc47a31efa1cae24cc4a934af6f06209d0fa9` |
| Passing rerun log | `b57fa464a8a764c4c57da0477ddd58a5f6b778ad6623bcce05bae99f0c2f7d82` |

## Rehearsing interruption before release

Use separate disposable fixtures for acquisition and mutation. Both runs end with an unresolved operation. Keep the timer disabled. Record the Windows restart separately from the WSL boot ID change.

| Checkpoint | Evidence to capture before restart |
| --- | --- |
| Acquisition | Interrupt after the operation owns `blocked.json` and before the service stop completes. Verify the journal and admission state both say `acquiring`. Record the previous workload states and the current application row. An existing process can still be active at this point. |
| Mutation | Interrupt during a synthetic dependency update after the journal and admission state both reach `held`. Record the last completed update step, manifest and lockfile hashes, guarded workload states, maintenance ownership, and recovery evidence. |

For each run, save the operation ID, application revision and active slot, admission record, controller journal, boot ID, and workload and timer states outside the distro. After reboot, inspect them before starting any services. Verify the same operation still owns the barrier, the application retains the unresolved row, and no new operation or release was recorded. Verify each guarded unit is stopped and its ordinary startup is denied by the admission guard before application code runs. Record the guard outcome and workload process state. A failed HTTP request alone cannot establish that the guard ran. For the mutation case, compare the dependency and recovery evidence before any recovery action. Preserve each unresolved fixture for review.

Controller regressions reopen the journal with a fresh backend after a simulated stop timeout or loss of the exclusive workload lock. Both checkpoints refuse acquisition, dependency verification and release while retaining the original journal and barrier. The systemd units and admission provider in these tests are test doubles.

## Windows reboot during acquisition on WSL 2

On 10 December 2026, the disposable acquisition fixture stopped after recording the admission barrier and before stopping either workload. The controller journal and admission state recorded `acquiring`. After the Windows restart, operation `f1b4d147-1189-430b-8e2a-748e465753ad` remained in `review_required` at revision 2 with the active slot retained. The installed marker remained `1.0.4`, and the hashes of both Composer manifests and the admission barrier matched the pre-restart checkpoint.

The verifier attempted an ordinary start of each guarded web and queue service. For each attempt, systemd recorded a fresh admission-condition skip, the service stayed inactive with no main PID, and the main executable had no start timestamp. The checkpoint matched again after both attempts. The remediation timer was disabled and inactive.

| Evidence | SHA-256 |
| --- | --- |
| Pre-restart checkpoint | `3344762004a48e484f8948863da75bce072e2af5ad6c1f1572028550e2de222f` |
| Passing post-restart log | `232dc70f5ec2cb519cd591bd46eb587e44324f7b45b87832bd4f36ada587bbd1` |

## Windows reboot during mutation on WSL 2

On 10 December 2026, the disposable fixture running commit `9f21055` paused after Composer updated the synthetic dependency lock to `1.0.4` and before installation. The installed marker still read `1.0.3`. After Windows restarted and the WSL boot ID changed, operation `0633b266-9949-4410-a220-988979e07c73` remained `executing` at revision 4. It retained the active slot and maintenance ownership. The controller journal and admission state still recorded `held`. The Composer manifests, pending recovery marker, backup file digest, maintenance file, journal and admission records matched the saved checkpoint.

Ordinary start attempts for both guarded services produced fresh systemd admission-condition skips. Both services stayed inactive with no main PID or main executable start timestamp. The checkpoint matched again after both attempts. The remediation timer was disabled and inactive. The operator then retired `Auditor-Mutation-Acceptance` with the operation still unresolved.

| Evidence | SHA-256 |
| --- | --- |
| Pre-restart checkpoint | `444f9b581b2c1e812d58205b9c541a07c4e20cc6d8ce7f2a87c226671c4dc4b5` |
| Passing post-restart log | `dd345bd731cbe5c2f84224b40b203552bfd5c09fe0eb89a472754725b4f99893` |

## Legal Desk dashboard submission on rc.4

On 10 December 2026, a disposable WSL 2 installation of Legal Desk Assistance at `7e6dfa6` ran Auditor `v0.4.0-rc.4`. An authenticated operator session previewed the synthetic Composer update from 1.0.3 to 1.0.4, verified that the submit button was enabled, and submitted through Livewire. A manual start of the coordinator processed request `da15e2d6-e214-43d6-af1d-512e2fd08c1b`. The timer stayed disabled. The verifier found a single completed operation with the active slot cleared, the lockfile and installed marker at 1.0.4, and no pending recovery or maintenance marker. Both guarded services were active, the workload dependency access probe passed, and the health endpoint returned HTTP 200.

In an earlier run the synthetic update shipped two files with mode 0600. The updated application passed PHPUnit under the remediation identity, but the guarded workload account lacked read access to those files. Recovery restored 1.0.3 and held maintenance for review. The passing run used the same release with group-readable synthetic package files (0640). A separate fixture configuration error used a 600-second verification timeout. Development commit `e8b8978` checks verification prerequisites before the coordinator claims a request.

Passing dashboard log SHA-256: `f64f8a966ec70acabf1d83d96c3d15286ef533fbd6561fd22b77e0d5e0b10d27`.
