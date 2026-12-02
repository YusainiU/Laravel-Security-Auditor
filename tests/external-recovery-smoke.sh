#!/usr/bin/env bash
set -euo pipefail
umask 077
source_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
root="$(mktemp -d)"
trap 'rm -rf -- "$root"' EXIT
bash "$source_dir/install-recovery.sh" "$root/old"
bash "$source_dir/update-recovery.sh" "$root/old" "$root/new"
(cd /; bash "$root/new/run-recovery.sh" --help)
bash "$root/old/run-recovery.sh" --help
refuse() { if bash "$root/new/run-recovery.sh" --help; then echo "Unexpected acceptance" >&2; exit 1; fi; }
touch "$root/new/unexpected"
refuse
rm "$root/new/unexpected"
chmod 644 "$root/new/VERSION"
refuse
chmod 600 "$root/new/VERSION"
printf 'tampered\n' >> "$root/new/src/Reporting/RecoveryIdentity.php"
refuse
bash "$root/old/run-recovery.sh" --help
echo "External bundle integrity and side-by-side upgrade checks passed."
