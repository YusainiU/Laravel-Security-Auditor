"""Exclusive lease on the provisioned workload lock; never creates it."""
import fcntl
import os
import stat
from pathlib import Path

class WorkloadLock:
    def __init__(self, path):
        self.path = Path(path)
        self.fd = None

    def valid(self, info):
        return (stat.S_ISREG(info.st_mode) and info.st_uid == os.geteuid()
                and info.st_nlink == 1 and not info.st_mode & 0o022)

    def held(self):
        if self.fd is None:
            return False
        try:
            a, b = os.fstat(self.fd), self.path.lstat()
            return self.valid(a) and self.valid(b) and (a.st_dev,a.st_ino)==(b.st_dev,b.st_ino)
        except OSError:
            return False

    def acquire(self):
        if self.fd is not None:
            return self.held()
        fd = None
        try:
            fd = os.open(self.path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK | os.O_CLOEXEC)
            if not self.valid(os.fstat(fd)):
                return False
            fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
            self.fd, fd = fd, None
            if self.held():
                return True
            self.release()
            return False
        except OSError:
            return False
        finally:
            if fd is not None:
                os.close(fd)

    def release(self):
        if self.fd is not None:
            fd, self.fd = self.fd, None
            os.close(fd)
