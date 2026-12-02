#!/usr/bin/env bash
set -euo pipefail
export LC_ALL=C
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
cd "$root"
[[ $EUID != 0 ]] || exit 1
files=(src/Reporting/LiveRecoveryState.php src/Reporting/LiveDependencyRestore.php bin/recovery.php bin/live-recovery.php src/Reporting/ComposerPathLinks.php src/Reporting/BackupInventory.php src/Reporting/DependencySnapshot.php src/Reporting/WorkerPermissions.php src/Reporting/DeploymentLock.php src/Reporting/RecoveryIdentity.php src/Reporting/RecoveryComponents.php src/Reporting/LinkedRecoveryInventory.php src/Reporting/InterruptedRecovery.php VERSION run-recovery.sh)
fail() { echo "Recovery bundle integrity check failed" >&2; exit 1; }
for dir in . bin src src/Reporting; do
    [[ ! -L "$dir" && -d "$dir" && "$(stat -c '%u:%a' -- "$dir")" == "$EUID:700" ]] || fail
done
for file in "${files[@]}" SHA256SUMS; do
    [[ ! -L "$file" && -f "$file" && "$(stat -c '%u:%a:%h' -- "$file")" == "$EUID:600:1" ]] || fail
done
[[ "$(find . -mindepth 1 | wc -l)" == 19 ]] || fail
[[ "$(wc -l < SHA256SUMS)" == "${#files[@]}" ]] || fail
for file in "${files[@]}"; do
    digest="$(sha256sum -- "$file")"
    [[ "$(grep -Fxc -- "$digest" SHA256SUMS)" == 1 ]] || fail
done
if [[ "${1:-}" == live ]]; then
    shift
    exec php bin/live-recovery.php "$@"
fi
exec php bin/recovery.php "$@"
