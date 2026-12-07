import unittest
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

    def test_topology_change(self):
        self.assertTrue(self.b.acquire(OP))
        self.a.approved=True
        original=self.s.properties
        self.s.properties=lambda u: dict(original(u),NeedDaemonReload="yes")
        self.assertFalse(self.b.held(OP))
        self.assertFalse(self.b.release(OP))
        self.assertTrue(self.a.blocked)

if __name__=="__main__": unittest.main()
