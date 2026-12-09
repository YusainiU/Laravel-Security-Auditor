import json
from pathlib import Path
import struct
import unittest
from unittest.mock import MagicMock, Mock, patch

from controller import Controller, EXCHANGE_BUDGET, exchange
from deadline import budget, remaining
from dedicated_admission import DedicatedAdmission
from startup import Startup
from systemd_backend import Systemd

OP = "12345678-1234-1234-1234-123456789abc"


class DeadlineTest(unittest.TestCase):
    def setUp(self):
        self.now = 100.0
        clock = patch("deadline.time.monotonic", side_effect=lambda: self.now)
        self.addCleanup(clock.stop)
        clock.start()

    def test_nested_budget_cannot_extend_the_exchange_and_does_not_leak(self):
        with budget(112):
            self.assertEqual(remaining(20), 12)
            with budget(130):
                self.assertEqual(remaining(20), 12)
            with budget(103):
                self.assertEqual(remaining(20), 3)
            self.now = 112
            with self.assertRaises(TimeoutError):
                remaining(20)
        self.assertEqual(remaining(20), 20)

    def test_systemd_calls_share_the_remaining_time(self):
        with budget(112), patch("systemd_backend.subprocess.run") as run:
            run.return_value.stdout = ""
            Systemd().call("show", "--", "test.service")
            self.assertEqual(run.call_args.kwargs["timeout"], 12)
            self.now = 111.5
            Systemd().call("show", "--", "other.service")
            self.assertEqual(run.call_args.kwargs["timeout"], 0.5)
            self.now = 112
            with self.assertRaises(TimeoutError):
                Systemd().call("stop", "--", "test.service")
            self.assertEqual(run.call_count, 2)

    def test_late_acquisition_keeps_the_acquiring_journal(self):
        journal = Mock()
        journal.read.return_value = None
        backend = Mock()
        backend.supported.return_value = True
        backend.held.return_value = True

        def late_acquire(_):
            self.now = 105
            return True

        backend.acquire.side_effect = late_acquire
        with budget(105), self.assertRaises(TimeoutError):
            Controller(journal, backend).execute("acquire", OP)
        journal.write.assert_called_once_with(OP, "acquiring")

    def test_late_release_keeps_the_releasing_journal(self):
        journal = Mock()
        journal.read.return_value = {"operation_id": OP, "state": "held"}
        backend = Mock()
        backend.held.return_value = True
        backend.may_release.return_value = True
        backend.released.return_value = True

        def late_release(_):
            self.now = 105
            return True

        backend.release.side_effect = late_release
        with budget(105), self.assertRaises(TimeoutError):
            Controller(journal, backend).execute("release", OP)
        journal.write.assert_called_once_with(OP, "releasing")

    def test_startup_does_not_accept_late_readiness(self):
        admission = Mock()
        admission.directory = Path("/unused")
        startup = Startup(admission, Mock(), ("test.service",))

        def late_readiness(_):
            self.now = 103
            return True

        startup.workload_ready = late_readiness
        with budget(103):
            self.assertFalse(startup.wait_ready(("test.service",)))

    def test_expired_budget_does_not_remove_admission_barrier(self):
        admission = DedicatedAdmission.__new__(DedicatedAdmission)
        admission.units = ("test.service",)
        admission.state = Mock()
        admission.state.read.return_value = {"state": "restoring", "operation_id": OP}
        admission.evidence = Mock()
        admission.read = Mock(return_value={"previous": {"test.service": "active"}})
        admission.matches = Mock(return_value=True)
        admission.startup = Mock()
        admission.closed = Mock(return_value=True)
        admission.directory = MagicMock()
        blocked = admission.directory.__truediv__.return_value
        with budget(100), self.assertRaises(TimeoutError):
            admission.finalize(OP, admission.units)
        blocked.unlink.assert_not_called()
        admission.state.transition.assert_not_called()

    def test_supported_capability_is_dispatched_through_the_wire(self):
        peer = Mock()
        peer.getsockopt.return_value = struct.pack("3i", 42, 1000, 1000)
        request = {"version": 1, "action": "capability", "operation_id": None, "nonce": "0"*64}
        peer.recv.side_effect = [json.dumps(request, separators=(",", ":")).encode()+b"\n", b""]
        controller = Mock()
        controller.execute.return_value = "supported"

        exchange(peer, 1000, controller)

        controller.execute.assert_called_once_with("capability", None, 42)
        response = json.loads(peer.sendall.call_args.args[0])
        self.assertEqual(response, dict(request, state="supported"))

    def test_late_probe_is_uncertain_on_the_wire(self):
        peer = Mock()
        peer.getsockopt.return_value = struct.pack("3i", 42, 1000, 1000)
        request = {"version": 1, "action": "verify_dependencies", "operation_id": OP, "nonce": "0"*64}
        peer.recv.side_effect = [json.dumps(request, separators=(",", ":")).encode()+b"\n", b""]
        controller = Mock()

        def late_probe(*_):
            self.now = 100 + EXCHANGE_BUDGET
            return "verified"

        controller.execute.side_effect = late_probe
        exchange(peer, 1000, controller)
        controller.execute.assert_called_once_with("verify_dependencies", OP, 42)
        response = json.loads(peer.sendall.call_args.args[0])
        self.assertEqual(response, dict(request, state="uncertain"))
        self.assertEqual(peer.settimeout.call_args.args, (1,))


if __name__ == "__main__":
    unittest.main()
