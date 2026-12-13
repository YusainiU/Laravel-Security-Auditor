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
mkdir -p packages/Example/demo
echo '{}' >packages/Example/demo/composer.json
cat >artisan <<'PHP'
<?php
if (array_slice($argv,1) !== ['security:propose-updates','--isolated','--no-ansi','--no-interaction']) exit(1);
foreach (['composer.json','package.json','composer.lock','package-lock.json'] as $name) {
    $before[$name] = hash_file('sha256',$name);
}
$mode = getenv('MODE');
$local = 'packages/Example/demo/composer.json';
if ($mode !== 'plain') $before[$local] = hash_file('sha256',$local);
if ($mode === 'stale-local') $before[$local] = str_repeat('0',64);
if ($mode === 'outside') $before['packages/../composer.json'] = $before[$local];
if ($mode === 'stale') $before['composer.json'] = str_repeat('0',64);
$changed = $mode === 'clean' ? [] : array_fill_keys(['composer.lock','package-lock.json'],hash('sha256','{"fixed":true}'));
if ($mode === 'change-local') $changed[$local] = $changed['composer.lock'];
$data = compact('before','changed');
$id = hash('sha256',json_encode($data));
$dir = "storage/app/security-auditor/proposals/$id";
if (!is_dir($dir)) mkdir($dir,0700,true);
foreach ($changed as $name=>$digest) file_put_contents("$dir/$name",$mode === 'tamper' ? '{}' : '{"fixed":true}');
echo json_encode(['id'=>$id]+$data);
PHP
git add packages artisan composer.json package.json composer.lock package-lock.json
git commit -qm base
base=$(git rev-parse HEAD)
MODE=stale-local refuse prepare "$base"
MODE=outside refuse prepare "$base"
MODE=change-local refuse prepare "$base"
plain=$(MODE=plain "$ci" prepare "$base")
[[ -n $plain ]]
MODE=tamper refuse prepare "$base"
MODE=stale refuse prepare "$base"
clean=$(MODE=clean "$ci" prepare "$base")
[[ -z $clean ]]
candidate=$("$ci" prepare "$base")
[[ $(git rev-parse HEAD) == "$base" ]]
git diff --exit-code HEAD
# Exercise administrator approval in a standalone installation with disposable keys.
git update-ref refs/heads/proposal "$candidate"
git clone -q --no-local . approval
(
    cd approval
    policy=.git/security-auditor
    request="$fixture/request"
    args=("$base" "$candidate" "$candidate")
    refuse approval-request "${args[@]}"
    mkdir -m 700 "$policy"
    echo legal-desk-test > "$policy/target"
    for key in admin other; do
        ssh-keygen -q -t ed25519 -N '' -f "$fixture/$key"
    done
    printf 'administrator %s\n' "$(cat "$fixture/admin.pub")" > "$policy/allowed_signers"
    "$ci" approval-request "${args[@]}" > "$request"
    sign(){ ssh-keygen -q -Y sign -f "$fixture/$1" -n security-auditor-update-v1 < "$request" > "$request.sig"; }
    refuse accept-proposal "${args[@]}" "$request"
    sign other
    refuse accept-proposal "${args[@]}" "$request"
    sign admin
    echo other-target > "$policy/target"
    refuse accept-proposal "${args[@]}" "$request"
    echo legal-desk-test > "$policy/target"
    chmod 640 "$policy/allowed_signers"
    refuse accept-proposal "${args[@]}" "$request"
    chmod 600 "$policy/allowed_signers"
    cp "$request" "$request.original"
    for offset in -901 300; do
        sed "1cissued=$(($(date +%s) + offset))" "$request.original" > "$request"
        sign admin
        refuse accept-proposal "${args[@]}" "$request"
    done
    cp "$request.original" "$request"
    sign admin
    echo extra >> "$request"
    refuse accept-proposal "${args[@]}" "$request"
    cp "$request.original" "$request"
    refuse accept-proposal "$base" "$candidate" "$base" "$request"
    [[ -z $(find "$policy" -name 'accepted-*') ]]
    refuse check-deployment "${args[@]}" "$request"
    refuse claim-deployment "${args[@]}" "$request"
    accept(){ "$ci" accept-proposal "${args[@]}" "$request"; }
    accept > "$fixture/one" 2>/dev/null & one=$!
    accept > "$fixture/two" 2>/dev/null & two=$!
    passed=0
    if wait "$one"; then ((++passed)); fi
    if wait "$two"; then ((++passed)); fi
    [[ $passed == 1 && $(cat "$fixture/one" "$fixture/two") == "$candidate" ]]
    refuse accept-proposal "${args[@]}" "$request"
    cmp "$request" "$policy"/accepted-*/request
    cmp "$request.sig" "$policy"/accepted-*/request.sig
    [[ $(git rev-parse HEAD) == "$base" ]]
    "$ci" deployment-request "${args[@]}" > "$request"
    grep -Fxq 'purpose=deploy-dependencies-writers-paused-v1' "$request"
    sign other
    refuse check-deployment "${args[@]}" "$request"
    sign admin
    refuse accept-proposal "${args[@]}" "$request"
    [[ $("$ci" check-deployment "${args[@]}" "$request") == "$candidate" ]]
    [[ $("$ci" claim-deployment "${args[@]}" "$request") == "$candidate" ]]
    refuse check-deployment "${args[@]}" "$request"
    refuse claim-deployment "${args[@]}" "$request"
    echo 'PASS distinct deployment purpose, signature recheck and single claim'
    echo 'PASS signed administrator approval, freshness, target binding and concurrent replay refusal'
)
# Simulate an installed server before checkout, with ignored runtime files.
git worktree add -q --detach server "$base"
(
    cd server
    refuse verify-target "$base" "$candidate" "$base"
    refuse verify-target "$base" "$base" "$candidate"
    refuse verify-target "$candidate" "$candidate" "$candidate"
    refuse verify-target "$base" "$candidate" HEAD
    refuse verify-target "$base" "$candidate"
    missing=$(printf '%040d' 1)
    refuse verify-target "$base" "$missing" "$missing"
    touch untracked
    refuse verify-target "$base" "$candidate" "$candidate"
    mv untracked runtime
    echo /runtime >> "$(git rev-parse --git-path info/exclude)"
    result=$("$ci" verify-target "$base" "$candidate" "$candidate")
    [[ $result == "$candidate" && $(git rev-parse HEAD) == "$base" && -f runtime ]]
    git diff --exit-code HEAD
    echo dirty >> composer.lock
    refuse verify-target "$base" "$candidate" "$candidate"
)
git checkout -q --detach "$candidate"
refuse verify-target "$base" "$candidate" "$candidate"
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
unrelated=$(git rev-parse HEAD)
git checkout -q --detach "$candidate"
refuse verify-target "$candidate" "$unrelated" "$unrelated"
tree=$(git rev-parse "$candidate^{tree}")
merge=$(git commit-tree "$tree" -p "$base" -p "$unrelated" -m merge)
git checkout -q --detach "$base"
refuse verify-target "$base" "$merge" "$merge"
echo 'PASS Git proposal handoff and server target checks'
