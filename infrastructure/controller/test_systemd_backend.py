import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch
from controller import Controller
from journal import Journal
from workload_lock import WorkloadLock
from systemd_backend import Backend

OP="12345678-1234-1234-1234-123456789abc"
UNITS=("app-http.service","app-queue.service")

class Admission:
    def __init__(self): self.events=[]; self.blocked=False; self.approved=False
    def supported(self,units): return True
    def close(self,op,previous):
        self.events.append(("close",previous))
        self.blocked=True
        return True
    def closed(self,op,units): return self.blocked
    def authorized_release(self,op): return self.approved
    def restore(self,op,units): self.blocked=False; return True
    def restored(self,op,units): return not self.blocked

EXPECTED={u:{"User":"app","FragmentPath":"/etc/systemd/system/"+u,"ExecStart":"guard app","ExecCondition":"check"} for u in UNITS}

class Systemd:
    def __init__(self,a): self.a=a; self.active=set(UNITS)
    def properties(self,u): return dict(EXPECTED[u],LoadState="loaded",ActiveState="active" if u in self.active else "inactive",NeedDaemonReload="no",KillMode="control-group",Delegate="no",TriggeredBy="",Triggers="")
    def call(self,action,separator,*units):
        assert self.a.blocked and action == "stop" and separator == "--"
        self.a.events.append(("stop",units))
        self.active.difference_update(units)
    def stopped(self,u): return u not in self.active

class Lease:
    def __init__(self): self.active=False; self.available=True
    def acquire(self): self.active=self.available; return self.active
    def held(self): return self.active
    def release(self): self.active=False

class Tests(unittest.TestCase):
    def setUp(self):
        self.a=Admission()
        self.s=Systemd(self.a)
        self.lease=Lease()
        self.b=Backend(UNITS,self.a,self.s,self.lease,EXPECTED)
    def test_order_and_release(self):
        self.assertTrue(self.b.acquire(OP))
        self.assertEqual(self.a.events[0],("close",dict.fromkeys(UNITS,"active")))
        self.assertEqual(self.a.events[1:], [("stop", UNITS)])
        self.assertTrue(self.b.held(OP))
        self.assertFalse(self.b.release(OP))
        self.a.approved=True
        self.assertTrue(self.b.release(OP))
    def test_lost_exclusion(self):
        self.b.acquire(OP)
        self.s.active.add(UNITS[0])
        self.a.approved=True
        self.assertFalse(self.b.held(OP))
        self.assertFalse(self.b.release(OP))
    def test_invalid_units(self):
        for units in [(),("bad.timer",),("-bad.service",),("a.service","a.service")]:
            with self.assertRaises(ValueError): Backend(units,self.a,self.s,self.lease,EXPECTED)

    def test_lease_contention(self):
        self.lease.available=False
        self.assertFalse(self.b.acquire(OP))
        self.assertTrue(self.a.blocked)
        self.assertFalse(self.b.held(OP))
    def test_lease_loss(self):
        self.assertTrue(self.b.acquire(OP))
        self.lease.release()
        self.a.approved=True
        self.assertFalse(self.b.release(OP))
        self.assertTrue(self.a.blocked)

    def test_restart_after_barrier_closes_during_acquisition(self):
        with tempfile.TemporaryDirectory() as directory:
            journal = Journal(directory)
            with patch.object(self.s, "call", side_effect=TimeoutError):
                with self.assertRaises(TimeoutError):
                    Controller(journal, self.b).execute("acquire", OP)
            self.assertTrue(self.a.blocked)
            self.assertEqual(self.s.active, set(UNITS))
            self.check_restarted_controller(directory, "acquiring")

    def test_restart_with_held_journal_and_lost_workload_lock(self):
        with tempfile.TemporaryDirectory() as directory:
            lock_path = Path(directory) / "workloads.lock"
            lock_path.touch(mode=0o600)
            self.b.lease = WorkloadLock(lock_path)
            try:
                self.assertEqual(Controller(Journal(directory), self.b).execute("acquire", OP), "held")
                self.assertTrue(self.b.lease.held())
            finally:
                self.b.lease.release()
            self.assertFalse(self.s.active)
            self.check_restarted_controller(directory, "held")

    def check_restarted_controller(self, directory, phase):
        journal = Journal(directory)
        backend = Backend(UNITS, self.a, self.s, WorkloadLock(Path(directory) / "workloads.lock"), EXPECTED)
        controller = Controller(journal, backend)
        other = "22345678-1234-1234-1234-123456789abc"
        events = self.a.events.copy()
        self.a.approved = True
        self.assertEqual(controller.execute("capability", None), "unsupported")
        with (patch.object(backend, "dependencies_readable") as probe,
              patch.object(backend.lease, "acquire") as reacquire):
            for operation in (OP, other):
                for action in ("acquire", "inspect", "verify_dependencies", "release"):
                    with self.subTest(phase=phase, action=action, operation=operation):
                        self.assertEqual(controller.execute(action, operation), "uncertain")
            probe.assert_not_called()
            reacquire.assert_not_called()
        self.assertEqual(journal.read(), {"operation_id": OP, "state": phase})
        self.assertEqual(self.a.events, events)
        self.assertTrue(self.a.blocked)
        self.assertFalse(backend.lease.held())

    def test_topology_change(self):
        self.assertTrue(self.b.acquire(OP))
        self.a.approved=True
        original=self.s.properties
        self.s.properties=lambda u: dict(original(u),NeedDaemonReload="yes")
        self.assertFalse(self.b.held(OP))
        self.assertFalse(self.b.release(OP))
        self.assertTrue(self.a.blocked)

class DependencyIdentityTests(unittest.TestCase):
    def setUp(self):
        apps = {
            "security-auditor-remediation.service": {"WorkingDirectory": "/srv/auditor"},
            UNITS[0]: {"User": "web", "Group": "runtime", "SupplementaryGroups": "readers 30", "DynamicUser": "no"},
            UNITS[1]: {"User": "worker", "Group": "", "SupplementaryGroups": "", "DynamicUser": "no"},
        }
        self.apps = apps
        self.backend = Backend(UNITS, None, SimpleNamespace(properties=apps.__getitem__), None,
                               {u: {"User": apps[u]["User"]} for u in UNITS})
        self.cwd = self.start_patch("os.readlink", return_value="/srv/auditor")
        self.start_patch("pwd.getpwnam", side_effect=lambda user: SimpleNamespace(
            pw_name=user, pw_uid=1100 if user == "web" else 1200, pw_gid=10))
        self.start_patch("grp.getgrnam", side_effect=lambda group: SimpleNamespace(
            gr_gid={"runtime": 20, "readers": 25}[group]))
        self.start_patch("os.getgrouplist", side_effect=lambda user, gid: [gid, 40])
        self.probe = self.start_patch("subprocess.run", return_value=SimpleNamespace(returncode=0))

    def start_patch(self, name, **options):
        mock = patch("systemd_backend."+name, **options)
        self.addCleanup(mock.stop)
        return mock.start()

    def test_probes_each_configured_identity_with_primary_and_supplementary_groups(self):
        self.assertTrue(self.backend.dependencies_readable(123))
        self.cwd.assert_called_once_with("/proc/123/cwd")
        calls = self.probe.call_args_list
        self.assertEqual(len(calls), 2)
        for actual, expected in zip(calls, [(1100, 20, (20, 25, 30, 40)), (1200, 10, (10, 40))]):
            self.assertEqual(actual.args[0][:2], ["/usr/bin/python3", "-I"])
            self.assertEqual(actual.args[0][-1], "/srv/auditor")
            self.assertEqual(tuple(actual.kwargs[k] for k in ("user", "group", "extra_groups")), expected)
            self.assertGreater(actual.kwargs["timeout"], 0)
            self.assertLessEqual(actual.kwargs["timeout"], 15)

    def test_peer_outside_configured_application_never_launches_probe(self):
        self.cwd.return_value = "/srv/unrelated"
        self.assertFalse(self.backend.dependencies_readable(123))
        self.probe.assert_not_called()

    def test_dynamic_workload_identity_never_launches_probe(self):
        self.apps[UNITS[1]]["DynamicUser"] = "yes"
        self.assertFalse(self.backend.dependencies_readable(123))
        self.probe.assert_not_called()

    def test_denial_under_one_identity_blocks_success(self):
        self.probe.side_effect = [SimpleNamespace(returncode=0), SimpleNamespace(returncode=2)]
        self.assertFalse(self.backend.dependencies_readable(123))


if __name__=="__main__": unittest.main()
