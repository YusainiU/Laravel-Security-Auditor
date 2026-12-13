"""Offline administrator evidence collector. Never signs, starts, stops or writes state."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import time

ARCHIVES = Path("/var/backups")
LIVE = Path("/var/lib")
UUID = re.compile(r"[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}")


def trusted(path):
    for entry in (path, *path.parents):
        s = entry.lstat()
        if s.st_uid or s.st_mode & 0o022 or not stat.S_ISDIR(s.st_mode):
            raise ValueError("Untrusted archive path")


def read(path):
    trusted(path.parent)
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    with os.fdopen(fd, "rb") as stream:
        s = os.fstat(fd)
        if s.st_uid or s.st_mode & 0o022 or s.st_nlink != 1 or not stat.S_ISREG(s.st_mode):
            raise ValueError("Unsafe evidence file")
        data = stream.read(4097)
    if len(data) > 4096:
        raise ValueError("Oversized evidence")
    record = json.loads(data)
    if not isinstance(record, dict) or json.dumps(record, separators=(",", ":")).encode() != data:
        raise ValueError("Unexpected evidence encoding")
    return record, hashlib.sha256(data).hexdigest()


def absent(unit):
    result = subprocess.run(
        ["/usr/bin/systemctl", "show", "--no-pager", "-p", "LoadState", "-p", "ActiveState",
         "-p", "MainPID", "--", unit], capture_output=True, timeout=5,
        env={"PATH": "/usr/bin:/bin", "LC_ALL": "C"})
    return (result.returncode in (0, 4) and not result.stderr and
            sorted(result.stdout.splitlines()) == [b"ActiveState=inactive", b"LoadState=not-found", b"MainPID=0"])


def collect(archive, op, proposal, units):
    if (archive.parent != ARCHIVES or not re.fullmatch(r"security-auditor-(retired|retirement)\.[A-Za-z0-9_-]+", archive.name)
            or not UUID.fullmatch(op) or not re.fullmatch("[a-f0-9]{64}", proposal)
            or not units or len(set(units)) != len(units)
            or not all(re.fullmatch(r"[a-zA-Z0-9_@.-]+\.service", u) for u in units)):
        raise ValueError("Invalid review scope")
    root = archive / "state"
    admission = root / "security-auditor-admission"
    journal, j = read(root / "security-auditor-controller/operation.json")
    state, s = read(admission / "state.json")
    barrier, b = read(admission / "blocked.json")
    intent, i = read(admission / (op + ".restoring.json"))
    if (journal != {"operation_id": op, "state": "releasing"}
            or state != {"operation_id": op, "state": "review_required"}
            or set(barrier) != {"operation_id", "previous"} or barrier["operation_id"] != op
            or not isinstance(barrier["previous"], dict) or set(barrier["previous"]) != set(units)
            or not all(v in ("active", "inactive") for v in barrier["previous"].values())
            or barrier != intent or b != i):
        raise ValueError("Mismatched legacy release evidence")
    try:
        (admission / (op + ".restored.json")).lstat()
    except FileNotFoundError:
        pass
    else:
        raise ValueError("Restoration result requires independent investigation")
    live_admission = LIVE / "security-auditor-admission"
    for phase in ("restoring", "restored"):
        try:
            trusted(live_admission)
            (live_admission / f"{op}.{phase}.json").lstat()
        except FileNotFoundError:
            continue
        raise ValueError("Live restoration evidence requires review")
    for name in ("security-auditor-controller/operation.json", "security-auditor-admission/state.json",
                 "security-auditor-admission/blocked.json", "security-auditor-admission/startup.json",
                 "security-auditor-admission/release-approved.json"):
        try:
            current, _ = read(LIVE / name)
        except FileNotFoundError:
            continue
        if (current.get("state") == "ready" and current.get("operation_id") is None
                and name.endswith("/state.json") and set(current) == {"operation_id", "state"}):
            continue
        if (not isinstance(current.get("operation_id"), str) or not UUID.fullmatch(current["operation_id"])
                or current["operation_id"] == op):
            raise ValueError("Active controller evidence requires review")
    if not all(absent(unit) for unit in units):
        raise ValueError("Former workload still present or systemd unavailable")
    return {"purpose": "retire-legacy-without-release-v1", "operation": op, "proposal": proposal,
            "issued": int(time.time()), "archive": {"journal": j, "state": s, "blocked": b, "restoring": i},
            "units": sorted(units)}


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path)
    parser.add_argument("operation")
    parser.add_argument("proposal")
    parser.add_argument("units", nargs="+")
    args = parser.parse_args()
    try:
        record = collect(args.archive, args.operation, args.proposal, args.units)
        print(json.dumps(record, separators=(",", ":")), end="")
    except (OSError, ValueError, subprocess.SubprocessError):
        parser.exit(1, "Retirement evidence unavailable. Preserve the archive and review independently.\n")
