# INT17 release readiness

Proposed candidate: v0.3.0-rc.1 (not tagged or published).

## Review baseline
Main 5d322d873b9271fc9a2180283029744ff8270352; development 33d5c1240dbedc5223ef023d31170bb0e66c661c. Comparison: 176 commits ahead, zero behind. INT16 acceptance is recorded in README. This is not a comprehensive independent source audit.

## Release gates
- R-01: review full branch diff; comparison obtained, detailed review pending.
- R-02: review authorization, subprocess isolation, backup/recovery, queue and filesystem boundaries. Production remediation must remain prohibited.
- R-03: scan full Git history with Gitleaks; review tracked files and redacted findings privately.
- R-04: review installation, update, recovery and operational restrictions.
- R-05: validate Composer metadata and test supported framework/PHP combinations; declared compatibility is not tested compatibility.
- R-06: clean Laravel installation, package discovery, config publication, migrations, audit and doctor. No live remediation.
- R-07: draft release notes; review before publication.
- R-08: candidate readiness requires all preceding gates and operator evidence.
- R-09/R-10: explicit operator approval before merge, tag or publication.

## Local source checks
Run from a clean development checkout, not a production application.

```bash
git fetch origin
git status --short
git diff --check origin/main...HEAD
git diff --stat origin/main...HEAD
composer validate --strict
find src config tests bin -type f -name '*.php' -print0 | xargs -0 -r -n1 php -l
bash -n tests/run-int16-final.sh
bash -n tests/collect-int16-evidence.sh
bash tests/run-int16-final.sh --self-test
gitleaks detect --source . --redact --log-opts="--all"
```

Do not share unredacted findings. Missing tools or failed checks block acceptance. Review the full diff locally. Never copy production credentials or data into clean test hosts.

## Candidate release notes (draft)

Adds isolated Composer authentication diagnostics, bounded repository preview and public GitHub quota diagnostics, Composer runtime checks, backup compatibility preflight and credential filename rejection, approval expiry and replay protection, recovery reconciliation and rollback safeguards, and expanded integration regression evidence.

Production remediation remains unsupported. Local integration acceptance is not a guarantee of security or production readiness. Existing backups may predate credential filename checks; protect them privately. Review installation and recovery instructions before updating. No automatic Composer executable upgrade is provided.

## Compatibility
PHP ^8.3, Illuminate console/support ^12 or ^13, Symfony Process ^7.2 or ^8.0. INT16 tested Laravel 13/PHP 8.4. Test Laravel 12/PHP 8.3 separately and record actual resolved versions. Livewire web functionality requires a compatible host installation; test independently from CLI discovery.


## INT17 compatibility evidence — 2026-12-06

Operator transcripts report 17/17 defined compatibility checks passed on Laravel 12.75.0 and 13.45.0, PHP 8.4.28, Livewire 4.4.11, Composer 2.11.3. Both installed reference 11170cd635f75299a13f406d50efcb88b3c91f07; src, config, resources, database, bin and composer.json matched clean local source. Composer and npm audits passed, backup verification and offline staging passed, worker probes and nine permission checks passed, doctor exit 0 with optional authentication warning only. Livewire component tests passed guest and unauthorized denial, authorized PHP audit, nine locked properties, disabled remediation with permission granted, revoked audit permission, unchanged manifests and empty job/remediation tables. Source validation reported Gitleaks 508 commits, zero findings, strict Composer validation and syntax checks passed. Evidence is operator-supplied, not independently executed. Backups predate Livewire installation. Component tests do not establish external HTTP/browser security. PHP 8.3 and full source review remain outstanding. Production remediation remains unsupported; no merge or publication approved.
