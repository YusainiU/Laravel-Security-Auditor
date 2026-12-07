"""Candidate authorization reader; not enabled in production guards."""
from startup_identity import matches
from journal import UUID

def authorized(admission, state, unit, uid):
    try:
        current = state.read()
        op = current["operation_id"]
        if current["state"] != "restoring" or not UUID.fullmatch(op):
            return False
        record = admission.read("startup.json")
        if set(record) != {"operation_id", "units"} or record["operation_id"] != op:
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
