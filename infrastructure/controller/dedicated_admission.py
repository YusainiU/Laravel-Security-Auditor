"""Candidate only: requires independently accepted dedicated host topology."""
from admission import Admission
from deadline import remaining
from restoration import Restoration
from admission_state import AdmissionState
from startup import Startup

class DedicatedAdmission(Admission):
    def __init__(self, directory, systemd, units, startup=None, identities=None, enabled=False):
        super().__init__(directory)
        self.enabled = enabled is True
        self.systemd = systemd
        self.units = tuple(units)
        self.evidence = Restoration(self)
        self.state = AdmissionState(directory)
        self.startup = startup if startup is not None else Startup(self, systemd, self.units, identities)

    def provisioned(self, units):
        try:
            if tuple(units) != self.units or not units:
                return False
            if self.read("provisioned.json") != {"version": 1}:
                return False
            if not self.state.allowed():
                return False
            for name in ("blocked.json", "startup.json"):
                try:
                    (self.directory / name).lstat()
                    return False
                except FileNotFoundError:
                    pass
            return all(type(self.startup.identities.get(u)) is int
                       and self.startup.identities[u] > 0 for u in units)
        except Exception:
            return False

    def restoration_allowed(self, op, units):
        try:
            return (tuple(units) == self.units
                    and self.state.read() == {"state": "held", "operation_id": op}
                    and self.closed(op, units)
                    and self.startup.closed(op) is True)
        except Exception:
            return False

    def supported(self, units):
        return getattr(self, "enabled", False) is True and self.provisioned(units)

    def close(self, op, previous):
        current = self.state.read()
        if current["state"] == "ready":
            self.state.transition(op, "acquiring")
        elif current != {"state": "acquiring", "operation_id": op}:
            return False
        return super().close(op, previous)

    def mark_held(self, op):
        self.state.transition(op, "held")

    def mark_review(self, op):
        current = self.state.read()
        if current["operation_id"] != op:
            raise RuntimeError("Operation mismatch")
        if current["state"] != "review_required":
            self.state.transition(op, "review_required")

    def restore(self, op, units):
        if tuple(units) != self.units or not self.closed(op, units):
            return False
        previous = self.read("blocked.json")["previous"]
        if self.read(self.evidence.name(op, "restoring")) != {
            "operation_id": op, "previous": previous
        }:
            return False
        if not all(self.systemd.stopped(unit) for unit in units):
            return False
        # No controlled startup mechanism has been accepted yet. Refuse
        # live restoration rather than opening admission prematurely.
        if not self.restoration_allowed(op, units):
            return False
        # Keep general admission closed during controlled startup.
        self.state.transition(op, "restoring")
        try:
            active = tuple(unit for unit in units if previous[unit] == "active")
            if self.startup is None or self.startup.start(op, active) is not True:
                raise RuntimeError("Controlled startup unavailable")
            if not self.matches(previous) or self.startup.closed(op) is not True:
                raise RuntimeError("Restoration not verified")
            return True
        except Exception:
            pass
        # Best effort containment, never a successful release. The durable
        # controller journal remains releasing even if containment fails.
        try:
            self.mark_review(op)
        except Exception:
            pass
        try:
            self.systemd.call("stop", "--", *units)
        except Exception:
            pass
        return False

    def finalize(self, op, units, *, resume=False):
        if tuple(units) != self.units:
            return False
        if self.state.read() != {"state": "restoring", "operation_id": op}:
            return False
        if not self.evidence.confirmed(op, units):
            return False
        previous = self.read(self.evidence.name(op, "restored"))["previous"]
        if not self.matches(previous):
            return False
        if not self.startup.closed(op):
            return False
        blocked = self.directory / "blocked.json"
        owned = self.closed(op, units)
        remaining()
        if owned:
            blocked.unlink()
        elif resume:
            # Interruption after removing the barrier file but before the
            # durable admission state reached ready.
            try:
                blocked.lstat()
                return False
            except FileNotFoundError:
                pass
        else:
            return False
        self.sync()
        self.state.transition(op, "ready")
        return self.restored(op, units)

    def matches(self, previous):
        return all(
            self.systemd.properties(unit).get("ActiveState") == state
            for unit, state in previous.items()
        )

    def restored(self, op, units):
        try:
            if tuple(units) != self.units:
                return False
            if self.state.read() != {"state": "ready", "operation_id": op}:
                return False
            try:
                (self.directory / "blocked.json").lstat()
                return False
            except FileNotFoundError:
                pass
            intent = self.read(self.evidence.name(op, "restoring"))
            return (intent["operation_id"] == op
                    and set(intent["previous"]) == set(units)
                    and all(s in ("active", "inactive") for s in intent["previous"].values())
                    and self.matches(intent["previous"]))
        except Exception:
            return False
