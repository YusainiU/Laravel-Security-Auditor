#!/usr/bin/env bash
set -euo pipefail
umask 077
if [[ $# != 1 || "$1" != /* ]]; then
    echo "Usage: bash install-recovery.sh /absolute/private/install-directory" >&2
    exit 2
fi
source_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
dest="$1"
parent="$(dirname -- "$dest")"
[[ "$(realpath -e -- "$parent")" == "$parent" && -d "$parent" ]] || { echo "Use a canonical existing parent directory" >&2; exit 1; }
[[ "$(basename -- "$dest")" =~ ^[a-zA-Z0-9][a-zA-Z0-9._-]*$ ]] || exit 2
[[ ! -e "$dest" && ! -L "$dest" ]] || { echo "Destination already exists; choose a new version directory" >&2; exit 1; }
case "$dest/" in "$source_dir/"*) echo "Install outside source tree" >&2; exit 1;; esac
[[ $EUID != 0 ]] || { echo 'Install as the non-root recovery account' >&2; exit 1; }
[[ "$(stat -c '%u' -- "$parent")" == "$EUID" && $(( 8#$(stat -c '%a' -- "$parent") & 022 )) == 0 ]] || { echo 'Unsafe installation parent' >&2; exit 1; }
command -v php >/dev/null
command -v sha256sum >/dev/null
stage="$(mktemp -d -- "$parent/.recovery-install-XXXXXXXX")"
trap 'rm -rf -- "$stage"' EXIT
mkdir -p "$stage/bin" "$stage/src/Reporting"
files=(src/Reporting/LiveRecoveryState.php src/Reporting/LiveDependencyRestore.php bin/recovery.php bin/live-recovery.php src/Reporting/ComposerPathLinks.php src/Reporting/BackupInventory.php src/Reporting/DependencySnapshot.php src/Reporting/WorkerPermissions.php src/Reporting/DeploymentLock.php src/Reporting/RecoveryIdentity.php src/Reporting/RecoveryComponents.php src/Reporting/LinkedRecoveryInventory.php src/Reporting/InterruptedRecovery.php)
for file in "${files[@]}"; do
    [[ -f "$source_dir/$file" && ! -L "$source_dir/$file" ]] || exit 1
    install -m 600 -- "$source_dir/$file" "$stage/$file"
    php -l "$stage/$file" >/dev/null
done
install -m 600 -- "$source_dir/run-recovery.sh" "$stage/run-recovery.sh"
printf '%s\n' 'fixture-recovery-v6' > "$stage/VERSION"
(cd "$stage"; sha256sum -- "${files[@]}" VERSION run-recovery.sh > SHA256SUMS; sha256sum --check --strict SHA256SUMS; bash run-recovery.sh --help)
# GNU mv no-clobber; verify that the staging directory was actually moved.
mv -T -n -- "$stage" "$dest"
[[ ! -e "$stage" ]] || { echo "Destination collision" >&2; exit 1; }
trap - EXIT
printf 'Installed fixture-only recovery utility: %s\n' "$dest"
