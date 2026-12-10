"""Root-only recovery of a previously authorized, interrupted release.

Stop the controller and remediation timer, and all unguarded workloads first.
Never use this tool to authorize a new dependency operation.
"""
import argparse
import fcntl
import os
import stat
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from daemon import configured_backend
from journal import Journal, UUID
from systemd_backend import Backend


def recover(journal, backend, op):
    if journal.read() != {"operation_id": op, "state": "releasing"}:
        raise RuntimeError("Not an interrupted release")
    if not isinstance(backend, Backend) or not backend.topology_valid():
        raise RuntimeError("Dedicated topology unavailable")
    a = backend.admission
    if backend.released(op) is True and a.startup.closed(op) is True:
        journal.write(op, "released")
        return
    if a.state.read() != {"state": "restoring", "operation_id": op}:
        raise RuntimeError("Unsupported admission recovery state")
    if not a.startup.closed(op):
        raise RuntimeError("Startup authorization still present")
    result = a.directory / a.evidence.name(op, "restored")
    has_result = result.exists() or result.is_symlink()
    if has_result:
        if not a.evidence.confirmed(op, backend.units):
            raise RuntimeError("Restoration result does not match intent")
        previous = a.read(a.evidence.name(op, "restored"))["previous"]
        active = tuple(u for u in backend.units if previous[u] == "active")
        if not active or not all(backend.systemd.stopped(u) for u in backend.units):
            if (not a.startup.wait_ready(active) or not backend.topology_valid()
                    or not a.finalize(op, backend.units, resume=True) or not backend.released(op)):
                raise RuntimeError("Previously restored workloads are not confirmed")
            journal.write(op, "released")
            return
    if not a.closed(op, backend.units):
        raise RuntimeError("Admission evidence mismatch")
    previous = a.read("blocked.json")["previous"]
    if a.read(a.evidence.name(op, "restoring")) != {
        "operation_id": op, "previous": previous
    }:
        raise RuntimeError("Restoration intent mismatch")
    if not has_result:
        backend.systemd.call("stop", "--", *backend.units)
        failed = tuple(unit for unit in backend.units
                       if backend.systemd.properties(unit).get("ActiveState") == "failed")
        if failed:
            backend.systemd.call("reset-failed", "--", *failed)
    if not all(backend.systemd.stopped(u) for u in backend.units):
        raise RuntimeError("Workloads not stopped")
    if not backend.lease.acquire():
        raise RuntimeError("Competing guarded workload")
    try:
        if not backend.topology_valid() or not a.closed(op, backend.units):
            raise RuntimeError("Recovery evidence changed")
    finally:
        backend.lease.release()
    active = tuple(u for u in backend.units if previous[u] == "active")
    try:
        if not a.startup.start(op, active) or not a.matches(previous):
            raise RuntimeError("Controlled startup failed")
        if not backend.topology_valid():
            raise RuntimeError("Recovery topology changed")
        if not has_result:
            a.evidence.finish(op, previous, lambda states:
                backend.topology_valid() and a.matches(states))
        if not a.finalize(op, backend.units) or not backend.released(op):
            raise RuntimeError("Release not confirmed")
        journal.write(op, "released")
    except Exception:
        if a.closed(op, backend.units):
            backend.systemd.call("stop", "--", *backend.units)
        raise


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation")
    parser.add_argument("--confirm-no-unguarded-workloads", action="store_true", required=True)
    args = parser.parse_args()
    if os.geteuid() != 0 or not UUID.fullmatch(args.operation):
        raise RuntimeError("Root and exact operation required")
    os.umask(0o077)
    journal = Journal("/var/lib/security-auditor-controller")
    fd = os.open(journal.directory / "daemon.lock",
                 os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW, 0o600)
    try:
        info = os.fstat(fd)
        if not stat.S_ISREG(info.st_mode) or info.st_uid != 0 or info.st_nlink != 1 or info.st_mode & 0o077:
            raise RuntimeError("Unsafe daemon lock")
        fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        recover(journal, configured_backend(), args.operation)
        print("Controller release confirmed")
    finally:
        os.close(fd)


if __name__ == "__main__":
    main()
