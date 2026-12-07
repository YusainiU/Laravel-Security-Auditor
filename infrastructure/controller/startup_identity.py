"""Candidate identity check for unified systemd cgroups.

Membership is necessary, not sufficient: provisioning must independently
verify unit ownership, delegation, executable identity and invocation scope.
"""
import os
import re
from pathlib import Path

UNIT = re.compile(r"[a-zA-Z0-9_.-]+\.service")

def matches(unit, expected_uid):
    if not isinstance(unit, str) or not UNIT.fullmatch(unit):
        return False
    if type(expected_uid) is not int or expected_uid <= 0:
        return False
    if os.getuid() != expected_uid or os.geteuid() != expected_uid:
        return False
    try:
        with Path("/proc/self/cgroup").open("rb") as stream:
            raw = stream.read(4097)
        if len(raw) > 4096:
            return False
        return raw == ("0::/system.slice/" + unit + "\n").encode("ascii")
    except (OSError, UnicodeError):
        return False
