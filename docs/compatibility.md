# Compatibility

The package declares PHP ^8.3, Illuminate console/support ^12.0 or ^13.0 and Symfony Process ^7.2 or ^8.0. Host framework and other dependency requirements also apply.

| Laravel | PHP | Evidence |
|---|---|---|
| 12.75.0 | 8.3.37 | Core integration passed |
| 12.75.0 | 8.4.28 | Core integration passed |
| 13.45.0 | 8.4.28 | Core integration passed |
| 13.46.0 | 8.5.13 | Disposable app and Livewire action smoke tests passed with Livewire 4.4.12 |
| 12.76.0 | 8.5.13 | Disposable app and Livewire action smoke tests passed with Livewire 4.4.12 |
| 13 | 8.3 | Not verified; subject to framework constraints |

Composer 2.11.3 and Livewire 4.4.11 were used in operator-reported tests. Livewire is optional for CLI use. The disposable local SQLite tests cover the integration cases listed here. Production mutation remains unsupported. External browser penetration testing is outside this matrix. See INT17-RELEASE-READINESS.md and INT18-SECURITY-REVIEW.md for the scope of the earlier targeted worker checks.

Use composer check-platform-reqs on the actual host. CLI, FPM and worker PHP versions may differ. Never bypass platform requirements.

On PHP 8.3.37 with Symfony Process 7.4.24, the Composer subprocess regression verified credential isolation. A separate disposable filesystem fixture passed all nine worker executable and permission checks with automatic Composer discovery. Worker readiness and Composer environment smoke checks also passed on PHP 8.3.37.

The recovery branch at `8b42c3d` plus the Composer environment smoke test correction passed all 61 package PHP scripts on PHP 8.4.28 with Illuminate Console 13.44.1, Illuminate Database 13.45.0 and Symfony Process 8.2.0. The run used an isolated source export and a copy of the development workspace's installed dependencies. Host application checks were outside this run. The live recovery smoke test verified baseline ownership and modes and skipped the supplementary-group case because no assignable group was available.

The standalone live and interrupted recovery smoke tests passed on PHP 8.3.37, 8.4.28 and 8.5.13 on the recovery development branch. Each interrupted run passed 258 checks. The restricted environment exercised restored baseline groups and modes.

At `e4f2628`, nine additional package regressions passed on PHP 8.5.13 with Illuminate Database 13.45.0 and in-memory SQLite. They covered recovery transactions and final review, history acknowledgement, host finalization, release ownership, readiness, refusal, concurrency, and database-backed dashboard status isolation. The tests loaded matching SQLite and mbstring extensions from a temporary directory.

At `7450384`, a fresh disposable Laravel 13.46.0 app with Livewire 4.4.12 on PHP 8.5.13 passed Composer platform checks, package discovery, and all 14 fresh SQLite migrations. The HTTP kernel returned 401 to guests and 403 to users denied by the gates on all three Auditor routes. An authorized dashboard request returned 200 and rendered the Livewire component. Job and remediation row counts were unchanged.

A separate Laravel 12.76.0 app at `ca26e3f` passed the same install, migration, and HTTP checks with PHP 8.5.13 and Livewire 4.4.12. In both apps, the Livewire test API verified an authorized search update and HTTP 403 responses when remediation was disabled or the audit gate was revoked. Job and remediation row counts and Composer manifest hashes were preserved.

One scheduled synthetic remediation passed on the retained rc.4 WSL fixture with PHP 8.5.13 for the coordinator, Composer and PHPUnit, and PHP 8.4.28 for the guarded web and queue workloads. See the [mixed-runtime rehearsal record](infrastructure-acceptance.md#published-rc4-scheduled-coordinator-on-php-85).

A separate disposable Laravel 13.46.0 app ran its web and queue processes on PHP 8.5.13 in transient WSL user units. The loopback health endpoint returned 200, and a synthetic database queue job recorded PHP 8.5.13. Failed-job and remediation tables stayed empty. A disposable shared lock excluded an exclusive lock until both units stopped. The user units were collected after the test.

A fresh dedicated Ubuntu 24.04.5 WSL 2 distro subsequently passed timer-triggered rc.4 remediation with PHP 8.5.13 across the coordinator, Composer, PHPUnit, and both guarded workloads. The synthetic dependency was updated and readable after release, and lifecycle evidence settled. See the [dedicated rehearsal record](infrastructure-acceptance.md#dedicated-wsl-2-rehearsal-on-php-85).


## Recovery candidate acceptance on 8 December 2026

A disposable Laravel 13.46.0 app used PHP 8.4.28, Composer 2.11.3, Livewire 4.4.8 and SQLite. Composer mirrored the working tree based on `ba3f739` into the fixture. The installed package source, configuration, migrations and views matched the working tree at test time.

- Package discovery and fresh migrations registered the dashboard routes and recovery commands. An independent database initialized with the `f31ddcf` migration set upgraded successfully. A stopped rollback row retained its original status and message, and repeating the installed acknowledgement command left one acknowledgement.
- `composer run dev` returned HTTP 200 on the health route and HTTP 401 on all three dashboard routes for guests. The HTTP kernel and Livewire regressions verified authorization denial and unchanged queue and remediation history. The focused CLI regression exercised a synthetic Composer subprocess and confirmed preview and authorization behavior.
- The database worker acknowledged the diagnostic job. Doctor reported no failed checks, with warnings for optional Composer authentication and public verification keys. Dependency backup creation, full verification and offline staging passed with matching live Composer manifest hashes.
- A real PHPUnit verification subprocess compiled a Blade view and wrote to its private SQLite database. The fixture's original database, maintenance file and compiled-view sentinel retained their checksums. The temporary verification directory was cleaned up.

These checks used a local development server. Dedicated systemd workload startup, runtime access under deployed identities, and end-to-end remediation remain unverified. Keep the remediation timer disabled on the acceptance installation.

## Composer and npm checks on 13 December 2026

On the development changes following `a0210c2`, 63 standalone PHP scripts passed on PHP 8.4.28. These included 32 audit and preview assertions, with synthetic advisory subprocesses and a component action exercised using test doubles for the optional web dependencies. Host-specific INT16 and INT18 scripts were excluded. The supplementary-group case was unavailable. Five changed PHP files passed lint. Composer strict metadata validation passed.

The Composer 2.11.3 integration fixture verified that a dry run preserved the lockfile, a changed solver plan was detected and the synthetic resolved lock matched the approved plan. A separate local experiment used Node.js 22.21.0 and npm 11.19.1 with a loopback registry and one synthetic dependency. The package reported findings (1), returned an inconclusive preview (2) when npm's dry run returned 1 and preserved the original lockfile. In that temporary directory, native npm audit fix with package-lock-only and ignore-scripts advanced the test dependency from 1.0.0 to 1.0.1. The manifest remained unchanged, no node_modules directory was installed and the package's fresh audit returned clean (0).

These tests cover dependency resolution. They do not establish production installation, deployment, application health or rollback.

## Isolated proposals on 13 December 2026

Following `db082cc`, 64 standalone PHP scripts passed including 49 proposal assertions, with the same host exclusions and unavailable supplementary group. Four PHP lints, strict Composer validation, ShellCheck and `bash tests/proposal-ci.sh` passed. The Git fixture rejected artifact substitution, stale inputs, incorrect approval SHA, dirty workspaces and unrelated changes.

A separate synthetic integration used a local Composer advisory repository and loopback npm registry with the versions above. Both native solvers resolved 1.0.0 to 1.0.1 in the same proposal, with clean follow-up audits. The original inputs remained intact and neither dependency tree was installed. Both proposed lockfiles matched the verified Git checkout byte for byte. The experiment used a console test harness. Protected administrator approval, application build, deployment and recovery remain unverified.

### Server updater preflight

On 13 December 2026, the shell regression passed with Git 2.43.0 in both SHA-1 and SHA-256 repositories. It verified a synthetic installed checkout without changing HEAD or tracked files. It accepted ignored runtime data and refused untracked files, dirty locks, changed targets, missing objects, stale bases, repeated deployments, merges and unrelated edits. ShellCheck passed. No application updater, migration, installation or activation ran.

### Bundled Composer packages

On 13 December 2026 the isolated proposal failed with a missing path repository. Copying its manifest exposed a second issue where Composer inferred a different package version from the checkout branch. With the Git discovery boundary in place, the native solver rehearsal retained the bundled package version and reference. The fixture used the tracked law resources manifest from Legal Desk `5ca671c` with synthetic dependencies and advisory services. Its reference matched the application's committed lock. Composer and npm resolved the two synthetic updates and the updater accepted the candidate with its pinned `0fcdb22` verifier. No application deployment or installation ran.

64 standalone PHP scripts passed, including 66 proposal assertions. Host-only INT16 and INT18 were excluded and the supplementary-group check was unavailable. Both changed PHP files passed lint. ShellCheck and Git handoff tests passed with SHA-1 and SHA-256. The server verifier at the older pinned revision remains required by that updater.

### Synthetic installation and build on 13 December 2026

Auditor `c5cd11f` produced a combined candidate using a local Composer repository and a loopback npm registry. Both initial audits reported findings. Legal Desk `5ca671c` accepted the Git target in verification-only mode using its pinned verifier. The rehearsal supplied the expected commit IDs directly.

In the verified disposable checkout, Composer 2.11.3 installed the locked dependencies with plugins and scripts disabled. Platform checks passed on PHP 8.4.28. The installed PHP library returned 1.0.1 and the bundled package link resolved inside the checkout. With Node 22.21.0 and npm 11.19.1, `npm ci --ignore-scripts --no-audit --no-fund` and `npm run build` succeeded. The generated JavaScript contained the installed dependency version 1.0.1. Fresh Composer and npm audits were clean against the synthetic advisory sources. Both manifests and both lockfiles remained byte-identical to the candidate.

The temporary checkout was removed. This test used a small Node build script and synthetic packages. Legal Desk's full Vite build, administrator authentication, live admission, activation, health and recovery remain unverified.

### Signed approval and admission checks

On 13 December 2026, 65 standalone PHP scripts passed, including 17 deployment preflight checks and 41 submission and claim assertions. INT16 and INT18 remained excluded and the supplementary-group case was unavailable. Three PHP lints and ShellCheck passed. Ephemeral Ed25519 keys and SHA-1 and SHA-256 Git fixtures exercised invalid signatures, changed targets, expiry, future timestamps, unsafe policy permissions and replay. Exactly one of two concurrent acceptances succeeded.

A synthetic Legal Desk checkout used the updated updater and an in-memory SQLite console harness running the actual deployment lock command. A simulated retired revision 8 with an active slot blocked a valid signature before receipt creation. A clear fixture accepted the signed request without changing HEAD. The tests used temporary keys. They did not involve independent human custody, production credentials or deployment.

The signed execution helper distinguishes deployment authority from decision-only approval. Synthetic Git SHA-1 and SHA-256 tests verify purpose separation, untrusted signer rejection, preflight, one-time claim and replay refusal. This establishes helper behavior only. Production remains audit-only.

### In-place deployment and recovery in a disposable application

On 13 December 2026 the Legal Desk updater based on `06fff42` with the testing-only execution patch exercised Auditor `ae4cb0c`. It used PHP 8.4.28, SQLite, Composer 2.11.3, Node 22.21.0, npm 11.19.1, Vite 6.4.6 and a loopback PHP listener. The fixture used the application's local Composer inputs with a dedicated archive of the development package. A test-only npm development dependency supplied a finding because the original npm lock audited clean.

- The real resolvers changed only the two Git locks. Composer resolved findings for Guzzle, CommonMark and Carbon. npm changed the test dependency from 4.17.20 to 4.18.1. The candidate passed 25 PHPUnit tests with 134 assertions.
- Removing the promoted stylesheet returned HTTP 404. The updater exited 1, restored the previous revision, dependency tree, build and bootstrap cache in place and verified health. All 12,474 baseline checksums matched. The consumed request could not run again. Both application and updater locks refused competing work.
- A fresh signed request completed with exit 0. All 105 runtime Composer package versions and references matched. The staged npm installation matched the corrected test dependency. Fresh Composer and npm audits passed. The welcome page, health endpoint and 12 asset bodies passed. Building under Git metadata produced different CSS. Building in a private sibling directory restored byte equality with the complete CI Vite tree.
- All 65 standalone PHP scripts passed, including 17 deployment checks and 41 submission assertions. Four integration scripts required a Laravel autoloader argument on rerun. INT16 and INT18 were excluded. The supplementary group case was unavailable. Both Git hash formats and ShellCheck passed.

The administrator key was ephemeral. Builds ran as the disposable deployment user. The host accepted an explicit signed writer pause, with only the test listener active. This does not demonstrate independent key custody, isolation against hostile build scripts, live writer quiescence, production routing or recovery after a partial directory move. No migration or database restore was part of the signed update.

### Follow-up evidence for the signed updater

The 13 December 2026 rehearsal with Auditor `94bcd9c` and the five changes committed in Legal Desk `fefdb1d` ran Vite offline with Bubblewrap 0.9.0. A stylesheet failure restored 12,475 baseline checksums. The successful run matched 105 runtime packages and 12 assets, passed both audits and passed 25 PHPUnit tests with 134 assertions. Archive SHA-256 was `a85978468b7aab7d26e21357ae88b6933cc47fe54737f016d717d0c3a9d53930`. The npm finding was fixture-only. The results do not establish the live application's dependency status.

On 15 December the same Auditor source passed 65 standalone PHP scripts and both Git hash formats. The supplementary group case remained unavailable. Subsequent host-side checks of CI asset comparison and partial promotion used synthetic directories and a signed fixture with simulated Laravel guards and audit responses. The earlier real application evidence does not cover those changes. See the [independent review brief](production-acceptance.md).

### Full application verification of the protected CI record

On 15 December 2026 Legal Desk `30a5558` exercised Auditor `638ed56` on PHP 8.4.28 with SQLite. The disposable application used tracked Legal Desk dependencies, a local archive of the development Auditor, the locked editor package metadata and a fixture-only npm development dependency. The proposal changed only the two lockfiles. The candidate passed 25 PHPUnit tests with 134 assertions.

- The updater rejected a mismatched CI asset record before consuming the signature. A valid record allowed the same request to proceed. A simulated stylesheet HTTP 404 after promotion triggered recovery. The updater returned failure, restored the previous Git revision and matched all 9,955 regular-file hashes across the runtime vendor tree, Vite build, bootstrap cache and four dependency inputs.
- Replay failed. A new signature completed the actual updater. All 105 runtime Composer versions and source and distribution references matched the candidate, including Laravel 13.47.0. The staged npm fixture matched 4.18.1. All 12 assets and the manifest matched CI. Both fresh audits passed and admission was clear.
- A separate synthetic signer rotation between verification and claim invalidated a pending request without consuming it. In a separate Laravel 13.47.0 guard rehearsal, recovery after directory moves 2, 3, 4 and 6 succeeded. Missing vendor or bootstrap cache prevented guard startup after moves 1 and 5. Maintenance stayed in place. A hard stop after move 3 retained the maintenance identity and original trees. Automatic restart recovery remains unproven.

The signed run used HTTP on loopback. A follow-up host patch exercised HTTPS under a simulated loopback subpath with a temporary certificate. The real Laravel guard verified baseline health, maintenance access and release. The standalone checks rejected an untrusted certificate, redirect, wrong stylesheet URL and stale asset. A subsequent full signed deployment with the patch passed on the same simulated HTTPS subpath with a fresh CI build. Both fresh audits passed. All 105 runtime versions and references, the npm fixture and the complete Vite tree matched. The TLS supplement has SHA-256 `af371ece617cf66d7280aecd9657fa56b99df0fc9853624cf90c8647b6f89f14`. The private evidence archive has SHA-256 `ab7d7016350d58f7789bfa7b151517b53c5503cead0d6f9c5caff0612182c4cf`. None of these tests establishes production key custody, writer shutdown or live remediation.

### Disposable PHP runtime freshness

Legal Desk `9db79bc` adds a per-request challenge to the HTTPS health check. A disposable run detected Laravel 13.43.0 still loaded after promotion to 13.47.0 while OPcache was enabled. The testing listener checks the absolute application path, both lockfile hashes, the loaded Laravel version and Composer runtime package versions and references. The challenge changed for each probe. Replaying a previous response caused failure and recovery with 9,955 matching baseline file checksums. The claimed approval could not be reused.

With OPcache disabled for the dedicated PHP built-in listener, a fresh approval completed successfully. The private evidence records 105 matching Composer runtime packages, the corrected fixture npm package, a matching Vite manifest and 12 served assets, two passing audits, and 25 PHPUnit tests with 134 assertions. The archived patch produces the committed Legal Desk tree. PHP-FPM routing and worker freshness remain pending in the [production acceptance record](production-acceptance.md).
