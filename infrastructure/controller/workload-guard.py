"""Candidate wrapper for every competing workload, including deployments.

The lock descriptor is inherited across exec. Workloads must remain foreground
and must not close the descriptor. Dedicated systemd cgroups remain required.
"""
import fcntl
import os
import stat
import sys
from pathlib import Path
from admission_state import AdmissionState

def main():
    if len(sys.argv)<2 or not os.path.isabs(sys.argv[1]):
        return 2
    directory=Path("/var/lib/security-auditor-admission")
    for path in (directory,*directory.parents):
        info=path.lstat()
        if not stat.S_ISDIR(info.st_mode) or info.st_uid!=0 or info.st_mode&0o022:
            return 2
    fd=os.open(directory/"workloads.lock",os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    info=os.fstat(fd)
    if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_nlink!=1 or info.st_mode&0o022:
        return 2
    fcntl.flock(fd,fcntl.LOCK_SH|fcntl.LOCK_NB)
    # Check after locking to close the admission/check race.
    try:
        (directory/"blocked.json").lstat()
        return 2
    except FileNotFoundError:
        pass
    provision=directory/"provisioned.json"
    with os.fdopen(os.open(provision,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK),"rb") as stream:
        info=os.fstat(stream.fileno())
        if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_nlink!=1 or info.st_mode&0o022 or stream.read(4097)!=b'{"version":1}\n':
            return 2
    if not AdmissionState(directory).allowed():
        return 2
    os.set_inheritable(fd,True)
    os.execv(sys.argv[1],sys.argv[1:])

if __name__=="__main__":
    try:
        raise SystemExit(main())
    except (OSError,ValueError,RuntimeError):
        raise SystemExit(2)
