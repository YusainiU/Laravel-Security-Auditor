#!/usr/bin/env bash
set -euo pipefail
[[ $# == 2 && "$1" != "$2" && -d "$1" && ! -L "$1" ]] || { echo "Usage: bash update-recovery.sh OLD_DIRECTORY NEW_DIRECTORY" >&2; exit 2; }
source_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
bash "$source_dir/install-recovery.sh" "$2"
echo "Previous bundle retained. Select the new launcher explicitly after acceptance tests."
