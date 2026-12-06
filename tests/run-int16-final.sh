#!/usr/bin/env bash
set -euo pipefail
SOURCE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
HOST="$(cd "${1:?Specify disposable integration host}" && pwd)"
cd "$SOURCE"
composer validate
for test in composer-failure-regression composer-authentication-regression composer-environment-regression composer-subprocess-regression snapshot-credential-regression composer-runtime-regression backup-compatibility-regression; do
    php "tests/$test.php"
done
cd "$HOST"
BEFORE="$(sha256sum composer.json composer.lock)"
php "$SOURCE/tests/int16-host-security.php"
php "$SOURCE/tests/int16-final-negative.php"
php "$SOURCE/tests/int16-operational-negative.php"
php "$SOURCE/tests/int16-http-security.php"
php "$SOURCE/tests/int16-concurrent-approval.php"
php artisan security:backup-check
php artisan security:doctor
test "$BEFORE" = "$(sha256sum composer.json composer.lock)"
echo "PASS: Live manifests unchanged."
echo "Consolidated regression subset passed; not formal release acceptance."
