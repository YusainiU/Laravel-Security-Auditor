"""Infrastructure-owned journal. No service mutations in this module."""
import json
import os
import re
import stat
import tempfile
from pathlib import Path

UUID = re.compile(r"[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}")
STATES = {"acquiring", "held", "releasing", "released", "uncertain"}
TRANSITIONS = {
    "acquiring": {"held", "uncertain"},
    "held": {"releasing", "uncertain"},
    "releasing": {"released", "uncertain"},
    "released": set(),
    "uncertain": set(),
}

class Journal:
    def __init__(self, directory):
        self.directory = Path(directory)
        self.path = self.directory / "operation.json"
        info = self.directory.lstat()
        if not stat.S_ISDIR(info.st_mode) or info.st_uid != os.geteuid() or info.st_mode & 0o077:
            raise RuntimeError("Unsafe journal directory")

    def read(self):
        try:
            fd = os.open(self.path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
        except FileNotFoundError:
            return None
        with os.fdopen(fd, "rb") as stream:
            info = os.fstat(stream.fileno())
            if not stat.S_ISREG(info.st_mode) or info.st_uid != os.geteuid() or info.st_nlink != 1 or info.st_mode & 0o077:
                raise RuntimeError("Unsafe journal")
            data = stream.read(4097)
        if len(data) > 4096:
            raise RuntimeError("Oversized journal")
        record = json.loads(data)
        if not isinstance(record, dict) or set(record) != {"operation_id", "state"} or not isinstance(record["operation_id"], str) or not UUID.fullmatch(record["operation_id"]) or record["state"] not in STATES:
            raise RuntimeError("Invalid journal")
        return record

    def write(self, operation_id, state):
        if not UUID.fullmatch(operation_id) or state not in STATES:
            raise RuntimeError("Invalid transition")
        current = self.read()
        if current is None or current["state"] == "released":
            if state != "acquiring" or (current and current["operation_id"] == operation_id):
                raise RuntimeError("Invalid initial transition")
        elif current["operation_id"] != operation_id or state not in TRANSITIONS[current["state"]]:
            raise RuntimeError("Invalid transition")
        fd, name = tempfile.mkstemp(prefix=".operation-", dir=self.directory)
        try:
            with os.fdopen(fd, "wb") as stream:
                stream.write(json.dumps({"operation_id": operation_id, "state": state}, separators=(",", ":")).encode())
                stream.flush()
                os.fsync(stream.fileno())
            os.replace(name, self.path)
            directory_fd = os.open(self.directory, os.O_RDONLY | os.O_DIRECTORY)
            try:
                os.fsync(directory_fd)
            finally:
                os.close(directory_fd)
        finally:
            if os.path.exists(name):
                os.unlink(name)
