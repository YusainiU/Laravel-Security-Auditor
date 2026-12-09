"""Candidate backend. Not wired to daemon until host acceptance.

The admission provider must enforce a durable boot-safe barrier, enumerate
all competing workloads and independently authorize release.
"""
import grp
import os
import pwd
import re
import subprocess
import time
from pathlib import Path
from deadline import budget, remaining
from topology import validate

UNIT = re.compile(r"[a-zA-Z0-9_.@-]+\.service")

class Systemd:
    def call(self,*args):
        return subprocess.run(
            ["/usr/bin/systemctl",*args], check=True, capture_output=True,
            text=True, timeout=remaining(20), cwd="/", env={"PATH":"/usr/bin:/bin","LANG":"C"}
        ).stdout.strip()

    def properties(self,unit):
        raw=self.call("show","--all","--property=LoadState,ActiveState,SubState,ControlGroup,MainPID,ControlPID,UnitFileState,NeedDaemonReload,KillMode,Delegate,User,FragmentPath,DropInPaths,ExecStart,ExecCondition,TriggeredBy,Triggers,Job,WorkingDirectory,Group,SupplementaryGroups,DynamicUser","--",unit)
        return dict(line.split("=",1) for line in raw.splitlines())

    def stopped(self,unit):
        p=self.properties(unit)
        return (p.get("ActiveState")=="inactive" and p.get("SubState")=="dead"
                and p.get("MainPID")=="0" and p.get("ControlPID")=="0"
                and p.get("ControlGroup")=="")

class Backend:
    def __init__(self,units,admission,systemd,lease,expected,restoration=None):
        if not units or len(set(units))!=len(units) or any(not UNIT.fullmatch(u) or u.startswith("-") for u in units):
            raise ValueError("Invalid dedicated units")
        self.units=tuple(units)
        self.admission=admission
        self.systemd=systemd
        self.lease=lease
        self.expected=expected
        self.restoration=restoration

    def topology_valid(self):
        return validate(self.units,self.systemd.properties,self.expected)

    def supported(self):
        return self.admission.supported(self.units) is True and self.topology_valid()

    def acquire(self,op):
        if not self.supported():
            return False
        previous={}
        for unit in self.units:
            p=self.systemd.properties(unit)
            if p.get("LoadState")!="loaded" or p.get("ActiveState") not in ("active","inactive"):
                return False
            previous[unit]=p["ActiveState"]
        # Provider must persist prior state and close admission before stop.
        remaining()
        if self.admission.close(op,previous) is not True:
            return False
        self.systemd.call("stop","--",*self.units)
        if self.lease.acquire() is not True or not self.held(op):
            return False
        if self.restoration is not None:
            self.admission.mark_held(op)
        return self.held(op)

    def held(self,op):
        return self.topology_valid() and self.lease.held() is True and self.admission.closed(op,self.units) is True and all(self.systemd.stopped(u) for u in self.units)

    def dependencies_readable(self, peer_pid):
        if type(peer_pid) is not int or peer_pid <= 1:
            return False
        app = self.systemd.properties("security-auditor-remediation.service").get("WorkingDirectory")
        if not app or not os.path.isabs(app) or app == "/" or os.path.normpath(app) != app:
            return False
        if os.readlink(f"/proc/{peer_pid}/cwd") != app:
            return False

        def group_id(group):
            return int(group) if group.isdecimal() else grp.getgrnam(group).gr_gid

        identities = set()
        for unit in self.units:
            props = self.systemd.properties(unit)
            if props["DynamicUser"] != "no" or props["User"] != self.expected[unit]["User"]:
                return False
            account = pwd.getpwnam(props["User"])
            if account.pw_uid <= 0:
                return False
            gid = group_id(props["Group"]) if props["Group"] else account.pw_gid
            groups = set(os.getgrouplist(account.pw_name, gid))
            groups.update(group_id(group) for group in props["SupplementaryGroups"].split())
            identities.add((account.pw_uid, gid, tuple(sorted(groups))))

        # The child resolves and checks paths only after dropping privileges.
        probe = Path(__file__).with_name("dependency-access.py")
        with budget(time.monotonic() + 15):
            for uid, gid, groups in sorted(identities):
                result = subprocess.run(
                    ["/usr/bin/python3", "-I", str(probe), app],
                    user=uid, group=gid, extra_groups=groups, timeout=remaining(),
                    cwd="/", env={"PATH": "/usr/bin:/bin", "LANG": "C"},
                    stdin=subprocess.DEVNULL, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                )
                if result.returncode != 0:
                    return False
        return bool(identities)

    def may_release(self,op):
        return self.held(op) and (self.restoration is not None or self.admission.authorized_release(op) is True)

    def release(self,op):
        if not self.may_release(op):
            return False
        # Admission remains closed while the lease is dropped. The provider
        # must independently enforce durable release sequencing.
        if self.restoration is not None:
            previous = self.restoration.begin(op, self.units)
            if not self.held(op):
                return False
            remaining()
            self.lease.release()
            if self.admission.restore(op,self.units) is not True:
                return False
            self.restoration.finish(op, previous, lambda states:
                self.topology_valid() and self.admission.matches(states))
            if self.admission.finalize(op, self.units) is not True:
                return False
            return self.topology_valid() and self.released(op)
        remaining()
        self.lease.release()
        return self.admission.restore(op,self.units) is True and self.released(op)

    def released(self,op):
        return (self.admission.restored(op,self.units) is True
                and (self.restoration is None or self.restoration.confirmed(op,self.units)))
