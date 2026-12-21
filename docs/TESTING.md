# Testing and verification

## Package checkout (non-production)
Inspect before running:
```bash
git status --short --branch
git log -10 --oneline
php -v
composer --version
composer validate --strict
find src tests database -name '*.php' -print0 | xargs -0 -r -n1 php -l
find tests -maxdepth 2 -type f | sort
```
Review test entry points and their fixture prerequisites. Install locked package dependencies with Composer. Run standalone PHP scripts from the package root. The package's PHP regressions are direct scripts. INT16/INT18 require a fresh Laravel application in local maintenance mode with SQLite and mutation disabled. Queue, solver, preview and recovery integration scripts that accept an autoloader path should use a trusted local Laravel installation.

## Isolated Laravel fixtures

Use a fresh local Laravel application with synthetic data, its own database, private working directories and no production credentials or services. Confirm the working directory contains Artisan and verify the installed package version. The production worker integration constructs a disposable Laravel application and sets its synthetic environment to production to exercise the actual production guards.

```bash
php tests/production-remediation-integration.php
php tests/production-queue-integration.php /absolute/path/to/laravel/vendor/autoload.php
php tests/composer-resolution-integration.php /absolute/path/to/laravel/vendor/autoload.php
php tests/interrupted-recovery-smoke.php
```

From the fixture's application root verify discovery and registration:
```bash
composer show simplydigital/laravel-security-auditor
php artisan list security
php artisan migrate:status
php artisan security:doctor
php artisan route:list --name=security-auditor
```
Audit Composer and npm separately with `php artisan security:audit --composer` and `--npm` when network/cache access is approved. Exit 0 clean/not applicable, 1 findings, 2 incomplete; PHP runtime inspection is not CVE verification. Use current docs for worker-check and backup/restore commands; inspect help before invocation. Do not run mutation commands against real apps.

## Acceptance matrix
- Authorization: guest/non-admin denial; explicit gates; history and rollback permissions.
- Audit: clean/findings/incomplete classification; executable/cache failures; sanitized subprocess environment.
- Recovery: backup integrity, stage-only no live change, corrupted snapshot refusal, interrupted transaction handling, idempotency, acknowledgement and maintenance ownership.
- Orchestration: concurrency, stale revision, refusal, worker availability, host release intent, verification isolation.
- UI: correct status, no false success, reachable local app and no accidental maintenance changes.
- Compatibility: supported PHP/Laravel combinations, fresh install and migration upgrade; record untested combinations.

Capture baseline and final hashes/status, exit codes, failures, skipped cases and reasons. Verify database isolation before applying fixture migrations or dependency changes. Keep the fixture result separate from operator acceptance of a production installation.
