"""Fresh dedicated-host provisioning; never resets existing recovery state."""
import json
import os
import pwd
import re
from pathlib import Path
from admission_state import AdmissionState
from systemd_backend import Systemd
from topology import stable_command, validate

def encode_profile(expected):
    inventory = {
        unit: dict(properties, ExecStart=stable_command(properties["ExecStart"]),
                   ExecCondition=stable_command(properties["ExecCondition"]))
        for unit, properties in expected.items()
    }
    profile = json.dumps({"version": 1, "units": inventory}, separators=(",", ":")).encode()
    if len(profile) > 4096:
        raise RuntimeError("Profile too large")
    return profile

def main():
    import argparse
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("units", nargs="+")
    parser.add_argument("--confirm-dedicated-host", action="store_true", required=True)
    args = parser.parse_args()
    if os.geteuid() != 0:
        raise RuntimeError("Root provisioning required")
    units = args.units
    if not 1 <= len(units) <= 8 or len(set(units)) != len(units):
        raise RuntimeError("Invalid inventory")
    systemd = Systemd()
    expected = {}
    for unit in units:
        if not re.fullmatch(r"[a-zA-Z0-9_.-]+\.service", unit) or unit.startswith("-") or unit.startswith("security-auditor-"):
            raise RuntimeError("Invalid workload")
        p = systemd.properties(unit)
        if pwd.getpwnam(p["User"]).pw_uid <= 0:
            raise RuntimeError("Root workload forbidden")
        if "/usr/local/libexec/security-auditor/workload-guard.py" not in p["ExecStart"] or "/usr/local/libexec/security-auditor/admission-check.py" not in p["ExecCondition"]:
            raise RuntimeError("Workload guards required")
        expected[unit] = {k: p[k] for k in ("User", "FragmentPath", "ExecStart", "ExecCondition")}
    if not validate(units, systemd.properties, expected):
        raise RuntimeError("Unsupported topology")
    directory = Path("/var/lib/security-auditor-admission")
    journal = Path("/var/lib/security-auditor-controller")
    if os.path.lexists(directory) or os.path.lexists(journal):
        raise RuntimeError("Existing state requires operator review; refusing reset")
    profile = encode_profile(expected)
    directory.mkdir(mode=0o755)
    directory.chmod(0o755)
    state = AdmissionState(directory)
    for name, data in (("workloads.lock", b""), ("profile.json", profile)):
        write(directory / name, data)
    state.initialize()
    write(directory / "provisioned.json", b'{"version":1}\n')
    fd = os.open(directory, os.O_RDONLY | os.O_DIRECTORY)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)
    print("Fresh admission profile created; services not enabled.")

def write(path, data):
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o644)
    with os.fdopen(fd, "wb") as stream:
        os.fchmod(stream.fileno(), 0o644)
        stream.write(data)
        stream.flush()
        os.fsync(stream.fileno())

if __name__ == "__main__":
    main()
