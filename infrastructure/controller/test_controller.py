import tempfile
import unittest
from journal import Journal
from controller import Controller, request

OP="12345678-1234-1234-1234-123456789abc"
OTHER="22345678-1234-1234-1234-123456789abc"

class Backend:
    active=False
    done=False
    permit=True
    readable=False
    def supported(self): return True
    def acquire(self,op): self.active=True; return True
    def held(self,op): return self.active
    def may_release(self,op): return self.permit
    def release(self,op): self.active=False; self.done=True; return True
    def released(self,op): return self.done and not self.active
    def dependencies_readable(self,pid): return self.readable and pid == 42

class Tests(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.j=Journal(self.temp.name)
        self.b=Backend()
        self.c=Controller(self.j,self.b)
    def test_lifecycle(self):
        self.assertEqual(self.c.execute("capability",None),"supported")
        self.assertEqual(self.c.execute("acquire",OP),"held")
        self.assertEqual(self.c.execute("inspect",OP),"held")
        self.assertEqual(self.c.execute("acquire",OTHER),"uncertain")
        self.assertEqual(self.c.execute("release",OTHER),"uncertain")
        self.b.permit=False
        self.assertEqual(self.c.execute("release",OP),"uncertain")
        self.b.permit=True
        self.assertEqual(self.c.execute("release",OP),"released")
        self.assertEqual(self.c.execute("inspect",OP),"released")
    def test_interrupted_acquire(self):
        self.j.write(OP,"acquiring")
        c=Controller(Journal(self.temp.name),self.b)
        self.assertEqual(c.execute("capability",None),"unsupported")
        self.assertEqual(c.execute("release",OP),"uncertain")
        self.assertEqual(c.execute("acquire",OTHER),"uncertain")
    def test_interrupted_release(self):
        self.c.execute("acquire",OP)
        self.j.write(OP,"releasing")
        c=Controller(Journal(self.temp.name),self.b)
        self.assertEqual(c.execute("release",OP),"uncertain")
        self.assertTrue(self.b.active)
    def test_lost_exclusion(self):
        self.c.execute("acquire",OP)
        self.b.active=False
        self.assertEqual(self.c.execute("inspect",OP),"uncertain")
        self.assertEqual(self.c.execute("release",OP),"uncertain")
    def test_dependency_access_requires_matching_held_operation_and_probe(self):
        self.b.readable = True
        self.assertEqual(self.c.execute("verify_dependencies", OP, 42), "uncertain")
        self.c.execute("acquire", OP)
        self.assertEqual(self.c.execute("verify_dependencies", OTHER, 42), "uncertain")
        self.assertEqual(self.c.execute("verify_dependencies", OP, 43), "uncertain")
        self.assertEqual(self.c.execute("verify_dependencies", OP, 42), "verified")
        self.assertEqual(self.j.read(), {"operation_id": OP, "state": "held"})
        self.b.readable = False
        self.assertEqual(self.c.execute("verify_dependencies", OP, 42), "uncertain")
        self.b.active = False
        self.b.readable = True
        self.assertEqual(self.c.execute("verify_dependencies", OP, 42), "uncertain")

    def test_bad_frame(self):
        for frame in [b"{}",b"{}\n",b"x"*4097]:
            with self.assertRaises(ValueError): request(frame)
    def test_corrupt_journal(self):
        self.j.path.write_text("invalid")
        self.j.path.chmod(0o600)
        with self.assertRaises(ValueError): self.c.execute("capability",None)

    def test_unsafe_journal_permissions(self):
        self.j.write(OP,"acquiring")
        self.j.path.chmod(0o644)
        with self.assertRaisesRegex(RuntimeError,"Unsafe journal"):
            self.c.execute("capability",None)

if __name__=="__main__": unittest.main()
