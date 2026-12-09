"""Read-only preflight for offline service upgrade or retirement."""
import os
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from daemon import configured_backend
from journal import Journal
from systemd_backend import Backend


def check(backend, journal):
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
    finally:
        backend.lease.release()


if __name__ == "__main__":
    try:
        if len(sys.argv) != 1 or os.geteuid() != 0:
            raise RuntimeError("Administrator inspection required")
        check(configured_backend(), Journal("/var/lib/security-auditor-controller"))
        print("Host lifecycle evidence is settled.")
    except Exception:
        print("Host lifecycle check refused. Review units, admission and controller evidence.", file=sys.stderr)
        raise SystemExit(2)
