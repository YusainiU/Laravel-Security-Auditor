"""Restoration evidence for a dedicated host; not a live admission provider."""
import json
import os
from journal import UUID

class Restoration:
    def __init__(self, admission):
        self.admission = admission

    def name(self, op, phase):
        if not UUID.fullmatch(op) or phase not in ("restoring", "restored"):
            raise ValueError("Invalid restoration identity")
        return f"{op}.{phase}.json"

    def record(self, name, op, previous):
        if not UUID.fullmatch(op) or not previous or any(
            state not in ("active", "inactive") for state in previous.values()
        ):
            raise ValueError("Invalid restoration evidence")
        data = json.dumps({"operation_id": op, "previous": previous},
                          separators=(",", ":")).encode()
        if len(data) > 4096:
            raise ValueError("Oversized restoration evidence")
        fd = os.open(self.admission.directory / name,
                     os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
        with os.fdopen(fd, "wb") as stream:
            stream.write(data)
            stream.flush()
            os.fsync(stream.fileno())
        self.admission.sync()

    def begin(self, op, units):
        if not self.admission.closed(op, units):
            raise RuntimeError("Admission ownership not established")
        previous = self.admission.read("blocked.json")["previous"]
        self.record(self.name(op, "restoring"), op, previous)
        return previous

    def finish(self, op, previous, verify):
        expected = {"operation_id": op, "previous": previous}
        if self.admission.read(self.name(op, "restoring")) != expected:
            raise RuntimeError("Restoration intent mismatch")
        if verify(previous) is not True:
            raise RuntimeError("Restoration not confirmed")
        self.record(self.name(op, "restored"), op, previous)

    def confirmed(self, op, units):
        try:
            intent = self.admission.read(self.name(op, "restoring"))
            result = self.admission.read(self.name(op, "restored"))
            return (intent == result and result["operation_id"] == op
                    and set(result["previous"]) == set(units)
                    and all(s in ("active", "inactive") for s in result["previous"].values()))
        except Exception:
            return False
