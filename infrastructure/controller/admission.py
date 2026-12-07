"""Candidate admission gate for dedicated, explicitly provisioned units.

All competing entry points must enforce this gate. No automatic authorization
is inferred from the absence of a recovery marker.
"""
import json
import os
import stat
from pathlib import Path
from journal import UUID

class Admission:
    def __init__(self, directory):
        self.directory = Path(directory)
        for path in (self.directory, *self.directory.parents):
            info = path.lstat()
            if not stat.S_ISDIR(info.st_mode) or info.st_uid != 0 or info.st_mode & 0o022:
                raise RuntimeError("Unsafe admission directory")

    def read(self, name):
        fd = os.open(self.directory / name, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
        with os.fdopen(fd, "rb") as stream:
            info = os.fstat(stream.fileno())
            if not stat.S_ISREG(info.st_mode) or info.st_uid != 0 or info.st_nlink != 1 or info.st_mode & 0o022:
                raise RuntimeError("Unsafe admission record")
            data = stream.read(4097)
        if len(data) > 4096:
            raise RuntimeError("Oversized admission record")
        return json.loads(data)

    def sync(self):
        fd = os.open(self.directory, os.O_RDONLY | os.O_DIRECTORY)
        try:
            os.fsync(fd)
        finally:
            os.close(fd)

    def close(self, op, previous):
        if not UUID.fullmatch(op):
            return False
        data = json.dumps({"operation_id": op, "previous": previous}, separators=(",", ":")).encode()
        if len(data) > 4096:
            return False
        fd = os.open(self.directory / "blocked.json", os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o644)
        with os.fdopen(fd, "wb") as stream:
            os.fchmod(stream.fileno(), 0o644)
            stream.write(data)
            stream.flush()
            os.fsync(stream.fileno())
        self.sync()
        return True

    def closed(self, op, units):
        try:
            record = self.read("blocked.json")
            return (record["operation_id"] == op and set(record["previous"]) == set(units)
                    and all(s in ("active", "inactive") for s in record["previous"].values()))
        except Exception:
            return False

    def authorized_release(self, op):
        try:
            return self.read("release-approved.json") == {"operation_id": op, "approved": True}
        except Exception:
            return False

    # No supported topology or automatic restoration is asserted yet.
    def supported(self, units):
        return False

    def restore(self, op, units):
        return False

    def restored(self, op, units):
        return False
