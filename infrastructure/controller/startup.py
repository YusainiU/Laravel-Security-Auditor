"""Candidate startup authorization lifecycle; not a host acceptance assertion."""
import json
import os
import re
from journal import UUID

UNIT = re.compile(r"[a-zA-Z0-9_.-]+\.service")

class Startup:
    def __init__(self, admission, systemd, units):
        self.admission = admission
        self.systemd = systemd
        self.units = tuple(units)
        self.path = admission.directory / "startup.json"

    def closed(self, op):
        try:
            self.path.lstat()
        except FileNotFoundError:
            return True
        return False

    def start(self, op, active):
        if not UUID.fullmatch(op) or len(set(active)) != len(active):
            return False
        if any(not UNIT.fullmatch(u) or u not in self.units for u in active):
            return False
        if self.admission.state.read() != {"state": "restoring", "operation_id": op}:
            return False
        if not self.admission.closed(op, self.units) or not self.closed(op):
            return False
        previous = self.admission.read("blocked.json")["previous"]
        if set(active) != {u for u in self.units if previous[u] == "active"}:
            return False
        # A concrete guard must independently authenticate the systemd
        # invocation before consuming this record. No guard is enabled yet.
        if active:
            return False
        return True
