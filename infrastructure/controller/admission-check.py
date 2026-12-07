"""Root-owned ExecCondition helper; missing provisioning fails closed."""
import json
import os
import stat
from pathlib import Path
from admission_state import AdmissionState
from admission import Admission
from startup_authorization import current_workload_authorized

def allowed():
    try:
        directory = Path("/var/lib/security-auditor-admission")
        for path in (directory, *directory.parents):
            info = path.lstat()
            if not stat.S_ISDIR(info.st_mode) or info.st_uid != 0 or info.st_mode & 0o022:
                return False
        fd = os.open(directory / "provisioned.json", os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
        with os.fdopen(fd, "rb") as stream:
            info = os.fstat(stream.fileno())
            if not stat.S_ISREG(info.st_mode) or info.st_uid != 0 or info.st_nlink != 1 or info.st_mode & 0o022:
                return False
            if stream.read(4097) != b'{"version":1}\n':
                return False
        try:
            (directory / "blocked.json").lstat()
        except FileNotFoundError:
            return AdmissionState(directory).allowed()
        return current_workload_authorized(Admission(directory), AdmissionState(directory))
    except Exception:
        return False

if __name__ == "__main__":
    raise SystemExit(0 if allowed() else 1)
