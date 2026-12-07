"""Candidate authorization reader; not enabled in production guards."""
from startup_identity import matches
from pathlib import Path
import os
from journal import UUID

def authorized(admission, state, unit, uid):
    try:
        current = state.read()
        op = current["operation_id"]
        if current["state"] != "restoring" or not UUID.fullmatch(op):
            return False
        record = admission.read("startup.json")
        if set(record) != {"operation_id", "units", "boot_id", "controller_pid", "controller_start"} or record["operation_id"] != op:
            return False
        if record["boot_id"] != Path("/proc/sys/kernel/random/boot_id").read_text().strip():
            return False
        pid = record["controller_pid"]
        if type(pid) is not int or pid <= 1:
            return False
        proc = Path("/proc") / str(pid)
        if proc.stat().st_uid != 0:
            return False
        fields = (proc / "stat").read_text().rsplit(")", 1)[1].split()
        if fields[0] == "Z" or fields[19] != record["controller_start"]:
            return False
        units = record["units"]
        if not isinstance(units, dict) or type(units.get(unit)) is not int or units[unit] != uid:
            return False
        blocked = admission.read("blocked.json")
        if blocked["operation_id"] != op or blocked["previous"].get(unit) != "active":
            return False
        return matches(unit, uid)
    except Exception:
        return False

def current_workload_authorized(admission, state):
    try:
        uid = os.getuid()
        record = admission.read("startup.json")
        units = record["units"]
        if not isinstance(units, dict) or len(units) > 64:
            return False
        return any(authorized(admission, state, unit, uid)
                   for unit, expected in units.items()
                   if type(expected) is int and expected == uid)
    except Exception:
        return False
