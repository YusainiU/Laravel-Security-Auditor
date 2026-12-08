import unittest
from unittest.mock import Mock
from pathlib import Path
from dedicated_admission import DedicatedAdmission

OP = "12345678-1234-1234-1234-123456789abc"
STATES = {"web.service": "active", "queue.service": "inactive"}

class DedicatedAdmissionTest(unittest.TestCase):
    def fixture(self):
        a = DedicatedAdmission.__new__(DedicatedAdmission)
        a.units = tuple(STATES)
        a.directory = __import__("unittest.mock", fromlist=["MagicMock"]).MagicMock(spec=Path)
        a.directory.__truediv__.return_value = Mock()
        a.systemd = Mock()
        a.systemd.stopped.return_value = True
        a.closed = Mock(return_value=True)
        a.read = Mock(return_value={"operation_id": OP, "previous": STATES})
        a.evidence = Mock()
        a.sync = Mock()
        a.close = Mock(return_value=True)
        a.state = Mock()
        a.mark_review = Mock()
        a.matches = Mock(return_value=True)
        a.supported = Mock(return_value=True)
        a.restoration_allowed = Mock(return_value=True)
        a.state = Mock()
        a.startup = Mock()
        a.startup.start.return_value = True
        a.startup.closed.return_value = True
        a.mark_review = Mock()
        return a

    def test_only_previously_active_service_started(self):
        a = self.fixture()
        self.assertTrue(a.restore(OP, a.units))
        a.startup.start.assert_called_once_with(OP, ("web.service",))
        a.state.transition.assert_called_once_with(OP, "restoring")
        a.directory.__truediv__.return_value.unlink.assert_not_called()

    def test_finalize_requires_evidence_before_opening(self):
        a = self.fixture()
        a.state.read.return_value = {"state": "restoring", "operation_id": OP}
        a.evidence.confirmed.return_value = False
        self.assertFalse(a.finalize(OP, a.units))
        a.directory.__truediv__.return_value.unlink.assert_not_called()
        a.state.transition.assert_not_called()
        a.evidence.confirmed.return_value = True
        a.restored = Mock(return_value=True)
        self.assertTrue(a.finalize(OP, a.units))
        a.directory.__truediv__.return_value.unlink.assert_called_once()
        a.state.transition.assert_called_once_with(OP, "ready")

    def test_resume_requires_missing_barrier_or_matching_ownership(self):
        a = self.fixture()
        a.state.read.return_value = {"state": "restoring", "operation_id": OP}
        a.evidence.confirmed.return_value = True
        a.restored = Mock(return_value=True)
        a.closed.return_value = False
        blocked = a.directory.__truediv__.return_value
        self.assertFalse(a.finalize(OP, a.units, resume=True))
        a.state.transition.assert_not_called()
        blocked.lstat.side_effect = FileNotFoundError
        self.assertFalse(a.finalize(OP, a.units))
        self.assertTrue(a.finalize(OP, a.units, resume=True))
        blocked.unlink.assert_not_called()
        a.state.transition.assert_called_once_with(OP, "ready")

    def test_failed_start_attempts_containment(self):
        a = self.fixture()
        a.startup.start.side_effect = RuntimeError("start failed")
        self.assertFalse(a.restore(OP, a.units))
        a.mark_review.assert_called_once_with(OP)
        self.assertEqual(a.systemd.call.call_count, 1)
        a.systemd.call.assert_called_with("stop", "--", *a.units)

    def test_startup_authorization_not_withdrawn(self):
        a = self.fixture()
        a.startup.closed.return_value = False
        self.assertFalse(a.restore(OP, a.units))
        a.mark_review.assert_called_once_with(OP)
        a.directory.__truediv__.return_value.unlink.assert_not_called()

    def test_wrong_intent_refused(self):
        a = self.fixture()
        a.read.side_effect = [{"previous": STATES}, {"operation_id": "wrong"}]
        self.assertFalse(a.restore(OP, a.units))
        a.systemd.call.assert_not_called()

    def test_unsupported_restore_refused(self):
        a = self.fixture()
        a.restoration_allowed.return_value = False
        self.assertFalse(a.restore(OP, a.units))
        a.systemd.call.assert_not_called()

    def test_release_requires_matching_ready_state(self):
        a = self.fixture()
        a.state = Mock()
        a.directory.__truediv__.return_value.lstat.side_effect = FileNotFoundError
        for state in ("held", "restoring", "review_required"):
            a.state.read.return_value = {"state": state, "operation_id": OP}
            self.assertFalse(a.restored(OP, a.units))
        a.state.read.return_value = {"state": "ready", "operation_id": "wrong"}
        self.assertFalse(a.restored(OP, a.units))
        a.state.read.return_value = {"state": "ready", "operation_id": OP}
        self.assertTrue(a.restored(OP, a.units))
        a.directory.__truediv__.return_value.lstat.side_effect = None
        self.assertFalse(a.restored(OP, a.units))

    def test_live_activation_disabled(self):
        a = self.fixture()
        self.assertFalse(DedicatedAdmission.supported(a, a.units))

if __name__ == "__main__":
    unittest.main()
