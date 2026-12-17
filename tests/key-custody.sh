#!/usr/bin/env bash
set -euo pipefail
umask 077

root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
verifier=$root/bin/verify-key-custody
fixture=$(mktemp -d)
trap 'rm -r -- "$fixture"' EXIT
cd -- "$fixture"

namespace=security-auditor-key-custody-v1
auditor=0123456789abcdef0123456789abcdef01234567
application=9876543210abcdef9876543210abcdef98765432
ssh-keygen -q -t ed25519 -N '' -f owner
ssh-keygen -q -t ed25519 -N '' -f another
read -r _ fingerprint _ < <(ssh-keygen -l -E sha256 -f owner.pub)
read -r _ another_fingerprint _ < <(ssh-keygen -l -E sha256 -f another.pub)
mkdir policy
printf '%s\n' solo-fixture > policy/target
printf 'administrator %s\n' "$(cat owner.pub)" "$(cat another.pub)" > policy/allowed_signers
cp -- policy/allowed_signers original-policy
scope=(policy solo-fixture "$auditor" "$application" "$fingerprint")

sign() { ssh-keygen -q -Y sign -n "$1" -f "$2" < "$3" > "$4"; }
refused() {
    local reason=$1
    shift
    if "$@" > result 2>&1 || ! grep -Fq -- "$reason" result; then
        printf 'Expected refusal: %s\n' "$reason" >&2
        cat result >&2
        exit 1
    fi
}

"$verifier" request "${scope[@]}" > original-request
sign "$namespace" owner original-request request.sig
"$verifier" verify "${scope[@]}" original-request request.sig | grep -Fq -- "$fingerprint"

"$verifier" request "${scope[@]}" > fresh
refused 'Signature rejected' "$verifier" verify "${scope[@]}" fresh request.sig
sign "$namespace" owner fresh fresh.sig
"$verifier" verify "${scope[@]}" fresh fresh.sig > /dev/null

sign "$namespace" another original-request another.sig
refused 'Signature rejected' "$verifier" verify "${scope[@]}" original-request another.sig
refused 'Request differs' "$verifier" verify "${scope[@]:0:4}" "$another_fingerprint" original-request another.sig
sign security-auditor-update-v1 owner original-request wrong-purpose.sig
refused 'Signature rejected' "$verifier" verify "${scope[@]}" original-request wrong-purpose.sig
refused 'Request differs' "$verifier" verify policy solo-fixture "$application" "$auditor" "$fingerprint" original-request request.sig
sed '$d' original-request > incomplete
sign "$namespace" owner incomplete incomplete.sig
refused 'Request differs' "$verifier" verify "${scope[@]}" incomplete incomplete.sig

sed 's/^issued=.*/issued=1000000000/' original-request > stale
sign "$namespace" owner stale stale.sig
refused 'within 15 minutes' "$verifier" verify "${scope[@]}" stale stale.sig

printf 'administrator %s\n' "$(cat another.pub)" > policy/allowed_signers
refused 'Fingerprint absent' "$verifier" verify "${scope[@]}" original-request request.sig
printf 'observer %s\n' "$(cat owner.pub)" > policy/allowed_signers
refused 'Fingerprint absent' "$verifier" verify "${scope[@]}" original-request request.sig
cp -- original-policy policy/allowed_signers
printf '# Policy changed\n' >> policy/allowed_signers
refused 'Request differs' "$verifier" verify "${scope[@]}" original-request request.sig
cp -- original-policy policy/allowed_signers

chmod 640 policy/allowed_signers
refused 'Unsafe policy file' "$verifier" verify "${scope[@]}" original-request request.sig
chmod 600 policy/allowed_signers
printf 'wrong-installation\n' > policy/target
refused 'Policy installation mismatch' "$verifier" verify "${scope[@]}" original-request request.sig

printf 'Key custody checks passed. Fresh signatures, replay, signer pinning, purpose, scope, expiry, revocation and policy checks verified.\n'
