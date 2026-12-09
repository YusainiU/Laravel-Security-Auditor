"""Candidate startup authorization lifecycle; not a host acceptance assertion."""
import json
import os
import re
import time
from pathlib import Path
from deadline import budget, remaining
from journal import UUID

UNIT = re.compile(r"[a-zA-Z0-9_.-]+\.service")

class Startup:
    def __init__(self, admission, systemd, units, identities=None):
        self.admission = admission
        self.systemd = systemd
        self.units = tuple(units)
        self.identities = dict(identities or {})
        self.path = admission.directory / "startup.json"

    def closed(self, op):
        try:
            self.path.lstat()
        except FileNotFoundError:
            return True
        return False

    def workload_ready(self, unit):
        """Require the main process to have passed the guard and inherited its lock."""
        props = self.systemd.properties(unit)
        if props.get("ActiveState") != "active" or props.get("SubState") != "running":
            return False
        try:
            pid = int(props.get("MainPID", "0"))
            if pid <= 1:
                return False
            proc = Path("/proc") / str(pid)
            if proc.stat().st_uid != self.identities[unit]:
                return False
            if (proc / "cgroup").read_text() != "0::/system.slice/" + unit + "\n":
                return False
            args = (proc / "cmdline").read_bytes().split(b"\0")
            if any(arg.endswith(b"/workload-guard.py") for arg in args):
                return False
            lock = (self.admission.directory / "workloads.lock").stat()
            for fd in (proc / "fd").iterdir():
                try:
                    info = fd.stat()
                    if (info.st_dev, info.st_ino) != (lock.st_dev, lock.st_ino):
                        continue
                    records = (proc / "fdinfo" / fd.name).read_text().splitlines()
                    if any(line.startswith("lock:") and "FLOCK" in line.split()
                           and "READ" in line.split() for line in records):
                        return True
                except OSError:
                    continue
        except (OSError, ValueError, KeyError):
            return False
        return False

    def wait_ready(self, active, timeout=10):
        try:
            with budget(time.monotonic() + timeout):
                while True:
                    remaining()
                    ready = all(self.workload_ready(unit) for unit in active)
                    remaining()
                    if ready:
                        return True
                    time.sleep(remaining(0.1))
        except TimeoutError:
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
        if not active:
            return True
        if os.geteuid() != 0 or any(type(self.identities.get(u)) is not int or self.identities[u] <= 0 for u in active):
            return False
        data = json.dumps({
            "operation_id": op, "units": {u: self.identities[u] for u in active},
            "boot_id": Path("/proc/sys/kernel/random/boot_id").read_text().strip(),
            "controller_pid": os.getpid(),
            "controller_start": Path("/proc/self/stat").read_text().rsplit(")", 1)[1].split()[19],
        }, separators=(",", ":")).encode()
        if len(data) > 4096:
            return False
        remaining()
        fd = os.open(self.path, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o644)
        try:
            with os.fdopen(fd, "wb") as stream:
                os.fchmod(stream.fileno(), 0o644)
                stream.write(data)
                stream.flush()
                os.fsync(stream.fileno())
            self.admission.sync()
            self.systemd.call("start", "--", *active)
            return self.wait_ready(active)
        finally:
            self.path.unlink()
            self.admission.sync()
