# Testing and verification

## Package checkout (non-production)
Use a clean checkout of the exact candidate commit, PHP compatible with the selected Laravel major, and Composer with current advisory support. Start with an empty Composer home and cache in a private temporary directory. From the package root:
```bash
git status --short --branch
git log -10 --oneline
php -v
composer --version
auditor_composer_temp=$(mktemp -d)
export COMPOSER_HOME="$auditor_composer_temp/home"
export COMPOSER_CACHE_DIR="$auditor_composer_temp/cache"
composer validate --strict
composer install --no-interaction --prefer-dist
composer check-platform-reqs
composer audit --locked
find src tests database -name '*.php' -print0 | xargs -0 -r -n1 php -l
find tests -maxdepth 2 -type f | sort
```
The package checkout resolves development dependencies from Packagist on the first install. Composer creates a local lockfile. Keep it for repeat runs of that environment and record the resolved versions and audit result for verification. The library does not ship its local lockfile. Run standalone PHP regressions from the package root. INT16/INT18 require a fresh Laravel application in local maintenance mode with SQLite and mutation disabled. Queue, solver, preview and recovery integration scripts that accept an autoloader path should use a trusted local Laravel installation.

## Isolated Laravel fixtures

Use a fresh local Laravel application with synthetic data, its own database, private working directories and no production credentials or services. Confirm the working directory contains Artisan and verify the installed package version. The production worker integration constructs a disposable Laravel application and sets its synthetic environment to production to exercise the actual production guards.

```bash
php tests/composer-path-links-integration.php
php tests/runtime-dependency-permissions-regression.php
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

## Composer web preview regression

Run `php tests/dependency-audit-regression.php`, `php tests/resolution-plan-smoke.php` and the Composer resolution integration above. The fixtures exercise ANSI and plain output, all lock operations beyond the former 200-row limit, and refusal of incomplete, undisplayable or empty plans. They check that repository diagnostics stay out of CLI and dashboard output.

On the authorized test installation, run `php artisan security:fix --composer` and refresh the dashboard before requesting a new Composer preview. Compare the complete displayed lockfile change set with a targeted Composer dry run using the same packages, Composer version and installation mode. Check that the manifest and lockfile hashes are unchanged and that preview alone did not add queue or history records. An Artisan exit code of zero can mean the solver found no lockfile changes. For an unreviewable plan, compare the configured executable, dev mode, private Composer home and cache access, and repository permissions under the CLI and web accounts. Keep raw solver logs private. Approval requires a fresh preview after upgrade.

## Acceptance matrix
- Authorization: guest/non-admin denial; explicit gates; history and rollback permissions.
- Audit: clean/findings/incomplete classification; executable/cache failures; sanitized subprocess environment.
- Recovery: backup integrity, stage-only no live change, corrupted snapshot refusal, interrupted transaction handling, idempotency, acknowledgement and maintenance ownership.
- Orchestration: concurrency, stale revision, refusal, worker availability, host release intent, verification isolation.
- UI: correct status, no false success, reachable local app and no accidental maintenance changes.
- Compatibility: supported PHP/Laravel combinations, fresh install and migration upgrade; record untested combinations.

Capture baseline and final hashes/status, exit codes, failures, skipped cases and reasons. Verify database isolation before applying fixture migrations or dependency changes. Keep the fixture result separate from operator acceptance of a production installation.

## Existing Case Management Application test instance

Run these commands from the root of the existing non-production instance with Auditor v1.0.0 installed. Use the account that normally manages its Composer dependencies. Keep the evidence directory private. The candidate installation updates only the Auditor package. The audit and preview steps are read-only.

### Preserve v1.0.0 and install the candidate

Set `auditor_source` to the absolute path of the package checkout on the test machine. For a historical reproduction of the candidate acceptance, use the reviewed commit `df0ed00c84cfd830403c1dee5d5bcd8b686f31dc`. For a regular upgrade use the [stable upgrade instructions](../installation-and-upgrade.md#upgrade-an-existing-installation).

```bash
auditor_source=/absolute/path/to/Laravel-Security-Auditor
auditor_evidence=$(mktemp -d)
auditor_candidate=$(mktemp -d "$PWD/.auditor-preview-source.XXXXXXXX")
auditor_install=()
if php -r 'exit(json_decode(file_get_contents("vendor/composer/installed.json"), true, 512, JSON_THROW_ON_ERROR)["dev"] === false ? 0 : 1);'; then
    auditor_install=(--no-dev)
fi

(
    set -euo pipefail
    test -f artisan
    php -r 'require "vendor/autoload.php"; exit(\Composer\InstalledVersions::isInstalled("simplydigital/laravel-security-auditor") && ltrim(\Composer\InstalledVersions::getPrettyVersion("simplydigital/laravel-security-auditor"), "v") === "1.0.0" ? 0 : 1);'
    cp -p composer.json composer.lock "$auditor_evidence/"
    umask 022
    chmod 0755 "$auditor_candidate"
    git -C "$auditor_source" archive df0ed00c84cfd830403c1dee5d5bcd8b686f31dc | tar -xf - -C "$auditor_candidate"
    auditor_repo=$(php -r 'echo json_encode(["type"=>"path","url"=>$argv[1],"options"=>["symlink"=>false,"versions"=>["simplydigital/laravel-security-auditor"=>"1.0.1"]]], JSON_THROW_ON_ERROR);' "$auditor_candidate")
    composer --no-plugins --no-scripts config repositories.auditor-preview "$auditor_repo"
    composer --no-plugins --no-scripts require simplydigital/laravel-security-auditor:1.0.1 --no-update
    composer --no-plugins --no-scripts update simplydigital/laravel-security-auditor --no-install --no-interaction >"$auditor_evidence/install.log" 2>&1
    php -r '
        $original = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
        $candidate = json_decode(file_get_contents("composer.lock"), true, 512, JSON_THROW_ON_ERROR);
        $name = "simplydigital/laravel-security-auditor";
        $packages = static fn ($items) => array_column($items, null, "name");
        foreach (["packages", "packages-dev"] as $section) {
            $before = $packages($original[$section]);
            $after = $packages($candidate[$section]);
            unset($before[$name], $after[$name]);
            if ($before !== $after) {
                fwrite(STDERR, "The candidate would change another locked package. Restore the original manifests.\n");
                exit(1);
            }
        }
    ' "$auditor_evidence/composer.lock"
    composer --no-plugins --no-scripts install --no-interaction "${auditor_install[@]}" >>"$auditor_evidence/install.log" 2>&1
    php artisan package:discover --no-interaction >>"$auditor_evidence/install.log" 2>&1
    composer --no-plugins show simplydigital/laravel-security-auditor --no-ansi
)
```

The archived package source is under the application root, outside `public/`, so the web Composer process can resolve it. The original files and command logs stay in the private evidence directory. If the install stops after backing up the manifests, use the restoration commands below. If the application runs a long-lived PHP process, reload it via the test instance's usual workflow before testing.

### Run the audit and compare the web preview

```bash
(
    set -euo pipefail
    sha256sum composer.json composer.lock >"$auditor_evidence/before.manifests"
    find -L vendor -type f -print0 | LC_ALL=C sort -z | xargs -0 -r sha256sum >"$auditor_evidence/before.vendor"
)
auditor_audit=0
php artisan security:audit --composer >"$auditor_evidence/audit.log" 2>&1 || auditor_audit=$?
printf 'Artisan audit exit %s\n' "$auditor_audit"
auditor_preview=0
php artisan security:fix --composer >"$auditor_evidence/preview.log" 2>&1 || auditor_preview=$?
printf 'Artisan dry-run exit %s\n' "$auditor_preview"
```

For a fresh comparison with the targeted solver, run the command below after the Artisan audit. It uses the audited package keys and the application's configured Composer environment. It prints a count and plan fingerprint from the direct dry run. Compare the fingerprint with the dashboard value. A changed advisory or repository result may change the proposed plan, so record the audit and both preview times when comparing with the previous 22 upgrades.

```bash
php /dev/stdin "$auditor_evidence/audit.log" <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$packages = [];
foreach (file($argv[1], FILE_IGNORE_NEW_LINES) as $line) {
    $record = json_decode($line, true);
    if (!is_array($record)) continue;
    foreach (array_keys($record) as $name) {
        if (is_string($name) && preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $name)) $packages[$name] = true;
    }
}
if (!$packages) {
    fwrite(STDERR, "No actionable Composer package keys in the audit.\n");
    exit(2);
}
$binary = config('security-auditor.executables.composer') ?: (new \Symfony\Component\Process\ExecutableFinder())->find('composer');
$env = \Simplydigital\SecurityAuditor\Reporting\ComposerInstallMode::environment(
    \Simplydigital\SecurityAuditor\Reporting\ComposerInstallMode::detect(base_path())
);
$env['SHELL_VERBOSITY'] = '0';
$process = new \Symfony\Component\Process\Process(
    [$binary, '--no-plugins', '--no-scripts', '--no-ansi', 'update', ...array_keys($packages),
        '--with-all-dependencies', '--minimal-changes', '--no-interaction', '--dry-run'],
    base_path(), $env, null, 600
);
$process->run();
if (!$process->isSuccessful()) {
    fwrite(STDERR, "Targeted Composer dry run failed. Review the private Artisan diagnostics.\n");
    exit(2);
}
$operations = \Simplydigital\SecurityAuditor\Reporting\ResolutionPlan::operationsFromDryRun($process->getErrorOutput()."\n".$process->getOutput());
printf("Operations: %d; upgrades: %d; fingerprint: %s\n", count($operations),
    count(array_filter($operations, static fn ($operation) => $operation['action'] === 'Upgrading')),
    $operations ? \Simplydigital\SecurityAuditor\Reporting\ResolutionPlan::fingerprint($operations) : 'none');
PHP
```

Sign in to the existing dashboard with the authorized test administrator. Run **Composer audit**, record the advisory and package counts, then run **Remediate Composer vulnerabilities — preview**. Record the proposal count and whether approval is offered. Compare the proposed count and fingerprint with the targeted dry run and record any difference from the previous 22 upgrades. Capture the dashboard result with private identifiers redacted. Leave the approval control untouched.

With the completed preview visible, run this in the browser console. It compares the rendered rows to the structured Livewire plan and copies the safe fields needed to verify the server fingerprint to the browser clipboard if the browser permits it.

```javascript
const root = document.querySelector('.lsa-dashboard');
const wire = Livewire.find(root.getAttribute('wire:id'));
const state = wire.$get('preview');
const operations = state.operations ?? {};
const rows = Object.entries(operations).map(([name, change]) => {
    const versions = change.before !== null && change.after !== null
        ? `${change.before} => ${change.after}`
        : (change.before ?? change.after);
    return `- ${change.action} ${name} (${versions})`;
});
const displayed = [...root.querySelectorAll('pre')].find(pre => pre.textContent.startsWith('- '));
const button = root.querySelector('button[wire\\:click="applyRemediation"]');
console.log({
    operations: rows.length,
    upgrades: Object.values(operations).filter(change => change.action === 'Upgrading').length,
    displayedMatchesPlan: displayed?.textContent.trim() === rows.join('\n'),
    uniqueRows: new Set(rows).size === rows.length,
    approvalAvailable: Boolean(button && !button.disabled),
});
copy(JSON.stringify({operations, fingerprint: wire.$get('resolutionPlan')}));
```

Paste that JSON into the command below at the prompt. This checks the approval fingerprint using the installed package's PHP implementation.

```bash
( IFS= read -r auditor_plan
  printf '%s\n' "$auditor_plan" | php -r '
      require "vendor/autoload.php";
      $data = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
      $matches = $data["operations"] && is_string($data["fingerprint"]) && hash_equals(
          $data["fingerprint"],
          \Simplydigital\SecurityAuditor\Reporting\ResolutionPlan::fingerprint($data["operations"])
      );
      echo $matches ? "Displayed operations match the approval fingerprint.\n" : "No matching approval fingerprint.\n";
      exit($matches ? 0 : 1);
  '
)
(
    set -euo pipefail
    sha256sum -c "$auditor_evidence/before.manifests"
    find -L vendor -type f -print0 | LC_ALL=C sort -z | xargs -0 -r sha256sum >"$auditor_evidence/after.vendor"
    cmp "$auditor_evidence/before.vendor" "$auditor_evidence/after.vendor"
)
```

An empty or rejected plan should show only the corresponding status and have no approval control. The package regression exercises empty, duplicate, incomplete and unsupported plans without changing the test application's Composer configuration or manufacturing solver failures on it.

### Restore v1.0.0

```bash
(
    set -euo pipefail
    test -f "$auditor_evidence/composer.json"
    test -f "$auditor_evidence/composer.lock"
    cp -p "$auditor_evidence/composer.json" "$auditor_evidence/composer.lock" .
    composer --no-plugins --no-scripts install --no-interaction "${auditor_install[@]}" >"$auditor_evidence/restore.log" 2>&1
    php artisan package:discover --no-interaction >>"$auditor_evidence/restore.log" 2>&1
    cmp composer.json "$auditor_evidence/composer.json"
    cmp composer.lock "$auditor_evidence/composer.lock"
    composer --no-plugins show simplydigital/laravel-security-auditor --no-ansi
)
```

After restoring v1.0.0, remove the temporary source directory printed by `printf '%s\n' "$auditor_candidate"`. Keep the private evidence directory for review.

## Strict MySQL remediation history regression

Use a disposable MySQL server running as the local non-root test account with networking disabled and a private Unix socket under `/tmp/auditor-mysql.*`. Keep strict SQL mode enabled at the server and connection levels. These scripts create and remove randomly named fixture databases and must use the isolated server. Set `laravel_autoload` to a trusted Laravel 12 or 13 autoloader. Extract the original migrations and v1.0.2 source from the signed or independently verified release references.

```bash
export AUDITOR_TEST_MYSQL_SOCKET=/tmp/auditor-mysql.EXAMPLE/mysql.sock
auditor_releases=$(mktemp -d)
for release in v1.0.0 v1.0.1 v1.0.2; do
    mkdir "$auditor_releases/$release"
    git archive "$release" | tar -xf - -C "$auditor_releases/$release"
done
php tests/remediation-history-mysql-integration.php "$auditor_releases"
AUDITOR_TEST_V102_SOURCE="$auditor_releases/v1.0.2" \
  php tests/production-queue-integration.php "$laravel_autoload"
env -u AUDITOR_TEST_MYSQL_SOCKET php tests/production-queue-integration.php "$laravel_autoload"
```

The queue replay verifies strict schema rejection before consumption, tagged v1.0.2 `DONE` with unresolved history, migration and staged review against the original dependency tree, a real Laravel failed-job event when the terminal update is rejected, preserved pending evidence after mutation, and a new approval after reconciliation and permission correction. The fixture also exercises a linked package and rejects changes to its inventory. MySQL trigger failures use synthetic diagnostics and the original permission stop uses real fixture file modes.

## Documented runtime permission helper

Set `AUDITOR_TEST_PERMISSION_GUIDE=1` when running `tests/production-queue-integration.php` on Linux with util-linux `script`. The fixture extracts the Bash function from the installation guide and exercises it against ordinary vendor files and a linked package. It uses a private pseudo-terminal to test cancellation and approval. The checks cover wrong authority, active worker locks, reserved jobs, pending markers, hard links, permission-bit preservation and an unchanged lockfile.
