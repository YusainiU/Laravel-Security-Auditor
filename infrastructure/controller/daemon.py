"""Development daemon: refuses host mutation until a verified backend exists."""
import fcntl
import os
import socket
import stat
import sys
from pathlib import Path
from controller import Controller, exchange
from journal import Journal
from dedicated_admission import DedicatedAdmission
from systemd_backend import Backend, Systemd
from workload_lock import WorkloadLock
import pwd
import re

class DisabledBackend:
    def supported(self): return False
    def held(self,op): return False
    def released(self,op): return False

def configured_backend():
    directory = Path("/var/lib/security-auditor-admission")
    try:
        admission = DedicatedAdmission(directory, Systemd(), ())
        profile = admission.read("profile.json")
    except FileNotFoundError:
        return DisabledBackend()
    if set(profile) != {"version", "units"} or profile["version"] != 1:
        raise RuntimeError("Invalid dedicated profile")
    expected = profile["units"]
    if not isinstance(expected, dict) or not 1 <= len(expected) <= 8:
        raise RuntimeError("Invalid service inventory")
    identities = {}
    for unit, properties in expected.items():
        if not re.fullmatch(r"[a-zA-Z0-9_.-]+\.service", unit) or unit.startswith("-"):
            raise RuntimeError("Invalid unit")
        if not isinstance(properties, dict) or set(properties) != {"User", "FragmentPath", "ExecStart", "ExecCondition"}:
            raise RuntimeError("Invalid service properties")
        uid = pwd.getpwnam(properties["User"]).pw_uid
        if uid <= 0:
            raise RuntimeError("Root workload forbidden")
        identities[unit] = uid
    systemd = Systemd()
    admission = DedicatedAdmission(directory, systemd, tuple(expected), identities=identities, enabled=True)
    return Backend(tuple(expected), admission, systemd,
                   WorkloadLock(directory / "workloads.lock"), expected, admission.evidence)

def can_switch_workload_identity():
    # Linux capability numbers for CAP_SETGID and CAP_SETUID.
    required = (1 << 6) | (1 << 7)
    try:
        for line in Path("/proc/self/status").read_text().splitlines():
            if line.startswith("CapEff:"):
                effective = int(line.partition(":")[2].strip(), 16)
                return (effective & required) == required
    except (OSError, ValueError):
        return False
    return False


def main():
    if os.geteuid()!=0 or len(sys.argv)!=3:
        raise RuntimeError("Invalid service identity")
    uid,gid=map(int,sys.argv[1:])
    if not 0<uid<4294967295 or not 0<gid<4294967295:
        raise RuntimeError("Invalid client identity")
    if not can_switch_workload_identity():
        raise RuntimeError("Workload identity probe requires effective CAP_SETUID and CAP_SETGID")
    os.umask(0o077)
    journal=Journal("/var/lib/security-auditor-controller")
    lock=os.open(journal.directory/"daemon.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    try:
        info=os.fstat(lock)
        if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_nlink!=1 or info.st_mode&0o077:
            raise RuntimeError("Unsafe lock")
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        directory=Path("/run/security-auditor")
        info=directory.lstat()
        if not stat.S_ISDIR(info.st_mode) or info.st_uid!=0 or info.st_mode&0o022:
            raise RuntimeError("Unsafe runtime directory")
        path=directory/"controller.sock"
        if path.exists() or path.is_symlink():
            raise RuntimeError("Existing socket requires operator review")
        with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as listener:
            listener.bind(str(path))
            os.chown(path,0,gid)
            os.chmod(path,0o660)
            listener.listen(8)
            controller=Controller(journal,configured_backend())
            try:
                while True:
                    peer,_=listener.accept()
                    with peer:
                        try:
                            exchange(peer,uid,controller)
                        except (OSError,ValueError,TypeError):
                            pass
            finally:
                path.unlink(missing_ok=True)
    finally:
        os.close(lock)

if __name__=="__main__":
    main()
