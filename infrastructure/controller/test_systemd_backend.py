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

class Systemd:
    def __init__(self,a): self.a=a; self.active=set(UNITS)
    def properties(self,u): return {"LoadState":"loaded","ActiveState":"active" if u in self.active else "inactive"}
    def call(self,action,separator,u):
        assert self.a.blocked
        self.a.events.append(("stop",u))
        self.active.remove(u)
    def stopped(self,u): return u not in self.active

class Tests(unittest.TestCase):
    def setUp(self):
        self.a=Admission()
        self.s=Systemd(self.a)
        self.b=Backend(UNITS,self.a,self.s)
    def test_order_and_release(self):
        self.assertTrue(self.b.acquire(OP))
        self.assertEqual(self.a.events[0],("close",dict.fromkeys(UNITS,"active")))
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
            with self.assertRaises(ValueError): Backend(units,self.a,self.s)

if __name__=="__main__": unittest.main()
