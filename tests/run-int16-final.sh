#!/usr/bin/env bash
set -euo pipefail
SOURCE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

run_php_test() {
    echo "=== Running $(basename "$1") ==="
    timeout --kill-after=5s 120s php -r '
        $script = $argv[1];
        array_shift($argv);
        $argc = count($argv);
        $_SERVER["argv"] = $argv;
        $_SERVER["argc"] = $argc;
        try { require $script; }
        catch (Throwable $e) {
            fwrite(STDERR, "Test failed: ".get_class($e).PHP_EOL);
            exit(1);
        }
    ' "$1"
}
if [[ "${1:-}" == "--self-test" ]]; then
    fixture="$(mktemp)"
    trap 'rm -f "$fixture"' EXIT
    printf '%s\n' '<?php throw new RuntimeException("synthetic");' > "$fixture"
    if run_php_test "$fixture"; then echo "FAIL: exception accepted"; exit 1; fi
    printf '%s\n' '<?php exit(7);' > "$fixture"
    if run_php_test "$fixture"; then echo "FAIL: nonzero accepted"; exit 1; fi
    printf '%s\n' '<?php if (isset($argv[1])) exit(8);' > "$fixture"
    run_php_test "$fixture"
    echo "PASS: Runner exception, exit status and argument semantics"
    exit 0
fi
cd "$SOURCE"
composer validate
for test in composer-failure-regression composer-authentication-regression composer-environment-regression composer-subprocess-regression snapshot-credential-regression composer-runtime-regression backup-compatibility-regression; do
    run_php_test "tests/$test.php"
done
HOST="$(cd "${1:?Specify disposable integration host}" && pwd)"
cd "$HOST"
BEFORE="$(sha256sum composer.json composer.lock)"
run_php_test "$SOURCE/tests/int16-host-security.php"
run_php_test "$SOURCE/tests/int16-final-negative.php"
run_php_test "$SOURCE/tests/int16-operational-negative.php"
run_php_test "$SOURCE/tests/int16-http-security.php"
run_php_test "$SOURCE/tests/int16-concurrent-approval.php"
run_php_test "$SOURCE/tests/int16-livewire-security.php"
php artisan security:backup-check
php artisan security:doctor
test "$BEFORE" = "$(sha256sum composer.json composer.lock)"
echo "PASS: Live manifests unchanged."
echo "Consolidated regression subset passed; not formal release acceptance."
