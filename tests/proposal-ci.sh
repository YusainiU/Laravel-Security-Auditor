#!/usr/bin/env bash
# Synthetic Artisan output exercises Git handoff independently of advisory services.
set -euo pipefail
umask 077
ci=$(realpath "$(dirname "$0")/../bin/proposal-ci")
fixture=$(mktemp -d)
trap 'rm -rf -- "$fixture"' EXIT
cd "$fixture"
git init -q
git config user.name Fixture
git config user.email fixture@example.invalid
refuse() { if "$ci" "$@" >/dev/null 2>&1; then echo "Unexpected success $*" >&2; exit 1; fi; }
for file in composer.json package.json composer.lock package-lock.json; do echo '{}' >"$file"; done
cat >artisan <<'PHP'
<?php
if (array_slice($argv,1) !== ['security:propose-updates','--isolated','--no-ansi','--no-interaction']) exit(1);
foreach (['composer.json','package.json','composer.lock','package-lock.json'] as $name) {
    $before[$name] = hash_file('sha256',$name);
}
$mode = getenv('MODE');
if ($mode === 'stale') $before['composer.json'] = str_repeat('0',64);
$changed = $mode === 'clean' ? [] : array_fill_keys(['composer.lock','package-lock.json'],hash('sha256','{"fixed":true}'));
$data = compact('before','changed');
$id = hash('sha256',json_encode($data));
$dir = "storage/app/security-auditor/proposals/$id";
if (!is_dir($dir)) mkdir($dir,0700,true);
foreach ($changed as $name=>$digest) file_put_contents("$dir/$name",$mode === 'tamper' ? '{}' : '{"fixed":true}');
echo json_encode(['id'=>$id]+$data);
PHP
git add artisan composer.json package.json composer.lock package-lock.json
git commit -qm base
base=$(git rev-parse HEAD)
MODE=tamper refuse prepare "$base"
MODE=stale refuse prepare "$base"
clean=$(MODE=clean "$ci" prepare "$base")
[[ -z $clean ]]
candidate=$("$ci" prepare "$base")
[[ $(git rev-parse HEAD) == "$base" ]]
git diff --exit-code HEAD
git checkout -q --detach "$candidate"
refuse verify "$base" "$candidate" # Untracked solver output.
git worktree add -q --detach verification "$candidate"
cd verification
"$ci" verify "$base" "$candidate"
for lock in composer.lock package-lock.json; do grep -qx '{"fixed":true}' "$lock"; done
refuse verify "$candidate" "$candidate"
refuse verify "$base" "$base"
echo unrelated >> composer.json
refuse verify "$base" "$candidate"
git add composer.json
git commit -qm unrelated
refuse verify "$candidate" "$(git rev-parse HEAD)"
echo 'PASS Git proposal handoff'
