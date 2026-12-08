"""Candidate admission state contract; no live activation."""
import json
import os
import re
import stat
import tempfile
from pathlib import Path

UUID = re.compile(r"[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}")
TRANSITIONS = {
    "ready": {"acquiring"},
    "acquiring": {"held", "review_required"},
    "held": {"restoring", "review_required"},
    "restoring": {"ready", "review_required"},
    "review_required": set(),
}

class AdmissionState:
    def __init__(self, directory):
        self.directory = Path(directory)
        for path in (self.directory, *self.directory.parents):
            info = path.lstat()
            if not stat.S_ISDIR(info.st_mode) or info.st_uid != 0 or info.st_mode & 0o022:
                raise RuntimeError("Unsafe admission path")
        self.path = self.directory / "state.json"

    def initialize(self):
        if os.geteuid() != 0:
            raise RuntimeError("Unauthorized provisioning")
        if (self.directory / "blocked.json").exists() or (self.directory / "blocked.json").is_symlink():
            raise RuntimeError("Unresolved admission barrier")
        fd = os.open(self.path, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o644)
        with os.fdopen(fd, "wb") as stream:
            os.fchmod(stream.fileno(), 0o644)
            stream.write(b'{"state":"ready","operation_id":null}')
            stream.flush()
            os.fsync(stream.fileno())
        directory_fd = os.open(self.directory, os.O_RDONLY | os.O_DIRECTORY)
        try:
            os.fsync(directory_fd)
        finally:
            os.close(directory_fd)

    def read(self):
        fd = os.open(self.path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
        with os.fdopen(fd, "rb") as stream:
            info = os.fstat(stream.fileno())
            if not stat.S_ISREG(info.st_mode) or info.st_uid != 0 or info.st_nlink != 1 or info.st_mode & 0o022:
                raise RuntimeError("Unsafe admission state")
            raw = stream.read(4097)
        if len(raw) > 4096:
            raise RuntimeError("Oversized state")
        record = json.loads(raw)
        if json.dumps(record, separators=(",", ":")).encode() != raw:
            raise RuntimeError("Noncanonical admission state")
        if (not isinstance(record, dict) or set(record) != {"state", "operation_id"}
                or record["state"] not in TRANSITIONS
                or (record["operation_id"] is None and record["state"] != "ready")
                or (record["operation_id"] is not None and
                    (not isinstance(record["operation_id"], str) or not UUID.fullmatch(record["operation_id"])))):
            raise RuntimeError("Invalid admission state")
        return record

    def allowed(self):
        try:
            return self.read()["state"] == "ready"
        except Exception:
            return False

    def transition(self, op, state):
        if os.geteuid() != 0 or not UUID.fullmatch(op):
            raise RuntimeError("Unauthorized transition")
        current = self.read()
        if state not in TRANSITIONS[current["state"]]:
            raise RuntimeError("Invalid transition")
        if current["state"] == "ready":
            if current["operation_id"] == op:
                raise RuntimeError("Reused operation")
        elif current["operation_id"] != op:
            raise RuntimeError("Operation mismatch")
        fd, name = tempfile.mkstemp(prefix=".state-", dir=self.directory)
        try:
            with os.fdopen(fd, "wb") as stream:
                os.fchmod(stream.fileno(), 0o644)
                stream.write(json.dumps({"state": state, "operation_id": op}, separators=(",", ":")).encode())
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
