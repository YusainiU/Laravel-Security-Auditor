#!/usr/bin/env bash
set -euo pipefail
umask 077
SOURCE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
HOST="$(cd "${1:?Specify disposable integration host}" && pwd)"
DEST="${2:?Specify new evidence directory outside repositories}"
BACKUP="${3:?Specify existing verified backup ID}"
[[ "$BACKUP" =~ ^[a-zA-Z0-9-]+$ ]]
DEST="$(realpath -m "$DEST")"
case "$DEST/" in "$SOURCE/"*|"$HOST/"*) echo "Evidence must be outside repositories"; exit 1;; esac
mkdir -m 700 "$DEST"
trap 'echo "Evidence collection incomplete; do not treat as accepted." >&2' ERR
cd "$HOST"
php -r '
require "vendor/autoload.php";
$app=require "bootstrap/app.php";
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
if (!$app->environment("local") || !$app->isDownForMaintenance() || config("security-auditor.remediation.enabled")!==false || config("database.default")!=="sqlite") exit(1);
foreach (["jobs","failed_jobs","security_auditor_remediations"] as $table) if (Illuminate\\Support\\Facades\\DB::table($table)->count()!==0) exit(1);
echo "PASS: Disposable host, remediation disabled, empty job and remediation tables\n";
' | tee "$DEST/01-safety-before.txt"
sha256sum composer.json composer.lock > "$DEST/02-manifests-before.txt"
{
    git -C "$SOURCE" rev-parse HEAD
    php -v
    composer --version
    php artisan --version
    php -r '$d=json_decode(file_get_contents("vendor/composer/installed.json"),true,512,JSON_THROW_ON_ERROR); foreach($d["packages"] as $p) if($p["name"]==="simplydigital/laravel-security-auditor") echo "Installed auditor reference: ".($p["dist"]["reference"]??$p["source"]["reference"]??"unknown").PHP_EOL;'
} > "$DEST/03-runtime.txt"
bash "$SOURCE/tests/run-int16-final.sh" --self-test 2>&1 | tee "$DEST/04-runner-self-test.txt"
bash "$SOURCE/tests/run-int16-final.sh" "$HOST" 2>&1 | tee "$DEST/05-regression.txt"
timeout 120s php artisan security:backup-verify "$BACKUP" | tee "$DEST/06-backup.txt"
timeout 45s php artisan security:worker-check | tee "$DEST/07-worker.txt"
timeout 120s php artisan security:doctor | tee "$DEST/08-doctor.txt"
if grep -Eq '\|[[:space:]]*(WARNING|FAIL)[[:space:]]*\|' "$DEST/08-doctor.txt"; then echo "Doctor not fully clean"; exit 1; fi
sha256sum composer.json composer.lock > "$DEST/09-manifests-after.txt"
cmp "$DEST/02-manifests-before.txt" "$DEST/09-manifests-after.txt"
php -r '
require "vendor/autoload.php";
$app=require "bootstrap/app.php";
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
if (!$app->environment("local") || !$app->isDownForMaintenance() || config("security-auditor.remediation.enabled")!==false || config("database.default")!=="sqlite") exit(1);
foreach (["jobs","failed_jobs","security_auditor_remediations"] as $table) if (Illuminate\\Support\\Facades\\DB::table($table)->count()!==0) exit(1);
echo "PASS: Final safety state and empty job/remediation tables\n";
' | tee "$DEST/10-safety-after.txt"
printf '%s\n' 'Evidence collection completed; operator review required. Production remediation remains unsupported.' > "$DEST/INT16-ACCEPTANCE.txt"
(cd "$DEST"; sha256sum -- *.txt > SHA256SUMS; sha256sum -c SHA256SUMS)
echo "Evidence directory: $DEST"
