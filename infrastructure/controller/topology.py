"""Conservative topology checks; not proof of complete host isolation."""
import re

UNIT = re.compile(r"[A-Za-z0-9_.-]+\.service")

def validate(units, properties, expected):
    if not units or set(units) != set(expected) or len(set(units)) != len(units):
        return False
    for unit in units:
        if not UNIT.fullmatch(unit) or unit.startswith("-"):
            return False
        p = properties(unit)
        e = expected[unit]
        if not isinstance(p, dict) or not isinstance(e, dict):
            return False
        if p.get("LoadState") != "loaded" or p.get("NeedDaemonReload") != "no":
            return False
        if p.get("KillMode") != "control-group" or p.get("Delegate") != "no":
            return False
        if not e.get("User") or e["User"] in ("root", "0"):
            return False
        for key in ("User", "FragmentPath", "ExecStart", "ExecCondition"):
            if not isinstance(e.get(key), str) or not e[key] or p.get(key) != e[key]:
                return False
        if p.get("TriggeredBy") != "" or p.get("Triggers") != "":
            return False
    return True
