"""Offline lifecycle validation and host lock ownership."""
from contextlib import contextmanager
import fcntl
import os
import stat

from systemd_backend import Backend


@contextmanager
def controller_lock(journal):
    fd = os.open(journal.directory / "daemon.lock",
                 os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW | os.O_NONBLOCK, 0o600)
    try:
        info = os.fstat(fd)
        if not stat.S_ISREG(info.st_mode) or info.st_uid != 0 or info.st_nlink != 1 or info.st_mode & 0o077:
            raise RuntimeError("Unsafe controller lock")
        fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        yield
    finally:
        os.close(fd)


@contextmanager
def settled_host(backend, journal):
    if not isinstance(backend, Backend) or not backend.topology_valid():
        raise RuntimeError("Dedicated topology unavailable")
    admission = backend.admission
    state = admission.state.read()
    if state["state"] != "ready" or not admission.provisioned(backend.units):
        raise RuntimeError("Admission is not settled")

    op = state["operation_id"]
    result = journal.read()
    if result != ({"operation_id": op, "state": "released"} if op is not None else None):
        raise RuntimeError("Controller journal does not match admission")
    if op is not None and not admission.evidence.confirmed(op, backend.units):
        raise RuntimeError("Restoration evidence unavailable")

    for name in ("security-auditor-controller.service", "security-auditor-remediation.service", *backend.units):
        props = backend.systemd.properties(name)
        if (props.get("Job") != "" or props.get("NeedDaemonReload") != "no"
                or not backend.systemd.stopped(name)):
            raise RuntimeError("Controller or workload is not stopped")

    timer = backend.systemd.properties("security-auditor-remediation.timer")
    if (timer.get("UnitFileState") != "disabled" or timer.get("ActiveState") != "inactive"
            or timer.get("Job") != "" or timer.get("NeedDaemonReload") != "no"):
        raise RuntimeError("Remediation timer is not disabled and inactive")

    if os.path.lexists("/run/security-auditor/controller.sock"):
        raise RuntimeError("Controller socket still present")
    if not backend.lease.acquire():
        raise RuntimeError("Workload lock is occupied")
    try:
        if not backend.lease.held() or admission.state.read() != state or journal.read() != result:
            raise RuntimeError("Host evidence changed during inspection")
        yield
    finally:
        backend.lease.release()
