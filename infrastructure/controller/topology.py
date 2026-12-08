"""Conservative topology checks; not proof of complete host isolation."""
import re

UNIT = re.compile(r"[A-Za-z0-9_.-]+\.service")

# systemctl show includes execution results in otherwise static command records.
# Strip only the recognized trailing runtime fields, retaining all command records.
_RUNTIME = re.compile(
    r" ; start_time=\[[^\]\n]*\] ; stop_time=\[[^\]\n]*\]"
    r" ; pid=[0-9]+ ; code=[^;{}\n]+ ; status=[^;{}\n]+(?= \})"
)

def stable_command(value):
    if not isinstance(value, str) or not value:
        return None
    return _RUNTIME.sub("", value)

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
            if not isinstance(e.get(key), str) or not e[key]:
                return False
            if key in ("ExecStart", "ExecCondition"):
                if stable_command(p.get(key)) != stable_command(e[key]):
                    return False
            elif p.get(key) != e[key]:
                return False
        if p.get("TriggeredBy") != "" or p.get("Triggers") != "":
            return False
    return True
