import fcntl
import os
import tempfile
import unittest
from pathlib import Path
from workload_lock import WorkloadLock

class Tests(unittest.TestCase):
    def setUp(self):
        directory=tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.path=Path(directory.name)/"workloads.lock"
        self.path.touch(mode=0o644)
        self.lock=WorkloadLock(self.path)
        self.addCleanup(self.lock.release)

    def test_contention(self):
        with self.path.open("rb") as stream:
            fcntl.flock(stream,fcntl.LOCK_SH)
            self.assertFalse(self.lock.acquire())
        self.assertTrue(self.lock.acquire())
        self.assertTrue(self.lock.held())
        with self.path.open("rb") as stream:
            with self.assertRaises(BlockingIOError):
                fcntl.flock(stream,fcntl.LOCK_SH|fcntl.LOCK_NB)
        self.lock.release()
        self.assertFalse(self.lock.held())

    def test_replacement(self):
        self.assertTrue(self.lock.acquire())
        self.path.rename(self.path.with_suffix(".old"))
        self.path.touch(mode=0o644)
        self.assertFalse(self.lock.held())

    def test_unsafe(self):
        self.path.chmod(0o666)
        self.assertFalse(self.lock.acquire())
        self.path.unlink()
        self.assertFalse(self.lock.acquire())
        self.path.symlink_to("/dev/null")
        self.assertFalse(self.lock.acquire())

if __name__=="__main__": unittest.main()
