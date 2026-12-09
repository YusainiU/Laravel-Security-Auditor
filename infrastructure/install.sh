#!/usr/bin/env bash
# Stage a fresh dedicated nonproduction installation. Activation is explicit.
set -euo pipefail
[[ $EUID == 0 && $# == 4 ]] || { echo "Usage: sudo bash infrastructure/install.sh APP_DIR SERVICE_USER SERVICE_GROUP TRUSTED_NATIVE_BINARY"; exit 2; }
app=$1 user=$2 group=$3 binary=$4
[[ $app =~ ^/[a-zA-Z0-9_./-]+$ && -f "$app/artisan" && -f "$binary" ]] || exit 2
[[ $user =~ ^[a-zA-Z_][a-zA-Z0-9_-]*$ && $group =~ ^[a-zA-Z_][a-zA-Z0-9_-]*$ ]] || exit 2
uid=$(id -u "$user")
gid=$(getent group "$group" | cut -d: -f3)
[[ $uid =~ ^[1-9][0-9]*$ && $gid =~ ^[1-9][0-9]*$ ]] || exit 2
id -G "$user" | tr ' ' '\n' | grep -Fx "$gid" >/dev/null
src=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
dest=/usr/local/libexec/security-auditor
for p in "$dest" /var/lib/security-auditor-admission /var/lib/security-auditor-controller; do
    [[ ! -e "$p" && ! -L "$p" ]] || { echo "Existing installation or recovery state: $p"; exit 2; }
done
for name in controller.service remediation.service remediation.timer; do
    p=/etc/systemd/system/security-auditor-$name
    [[ ! -e "$p" && ! -L "$p" ]] || exit 2
done
[[ -d /run/systemd/system ]] || { echo "systemd required"; exit 2; }
install -d -o root -g root -m 0755 "$dest"
for name in admission admission_state controller controller-launch daemon dependency-access dedicated_admission journal lifecycle-check restoration recover-release startup startup_authorization startup_identity systemd_backend topology workload_lock workload-guard admission-check provision; do
    install -o root -g root -m 0644 "$src/controller/$name.py" "$dest/$name.py"
done
install -o root -g root -m 0755 "$binary" "$dest/host-transport"
for name in controller.service remediation.service remediation.timer; do
    sed -e "s|CLIENT_UID|$uid|g" -e "s|CLIENT_GID|$gid|g" -e "s|SERVICE_USER|$user|g" -e "s|SERVICE_GROUP|$group|g" -e "s|/absolute/application/path|$app|g" "$src/systemd/security-auditor-$name.example" > "/etc/systemd/system/security-auditor-$name"
    chmod 0644 "/etc/systemd/system/security-auditor-$name"
done
systemctl daemon-reload
echo "Files staged. Configure guarded workloads and provision the inventory before activation."
echo "No services or timers have been enabled."
