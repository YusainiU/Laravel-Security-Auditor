import importlib.util
import unittest
from pathlib import Path
from unittest.mock import Mock, MagicMock, call
from systemd_backend import Backend

spec = importlib.util.spec_from_file_location("recover_release", Path(__file__).with_name("recover-release.py"))
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)
OP = "12345678-1234-1234-1234-123456789abc"


class RecoverReleaseTest(unittest.TestCase):
    def fixture(self):
        journal = Mock()
        journal.read.return_value = {"operation_id": OP, "state": "releasing"}
        backend = Mock(spec=Backend)
        backend.units = ("web.service", "queue.service")
        backend.topology_valid.return_value = True
        backend.released.side_effect = [False, True]
        backend.systemd = Mock()
        backend.systemd.properties.return_value = {"ActiveState": "inactive"}
        backend.lease = Mock()
        a = backend.admission = Mock()
        a.state.read.return_value = {"state": "restoring", "operation_id": OP}
        previous = {"web.service": "active", "queue.service": "inactive"}
        a.read.side_effect = [{"previous": previous}, {"operation_id": OP, "previous": previous}]
        a.directory = MagicMock()
        result = a.directory.__truediv__.return_value
        result.exists.return_value = False
        result.is_symlink.return_value = False
        return journal, backend

    def test_confirmed_release(self):
        journal, backend = self.fixture()
        module.recover(journal, backend, OP)
        backend.admission.startup.start.assert_called_once_with(OP, ("web.service",))
        journal.write.assert_called_once_with(OP, "released")

    def test_rebooted_inactive_units_are_not_reset(self):
        journal, backend = self.fixture()

        def run(action, *args):
            if action == "reset-failed":
                raise AssertionError("Inactive units have no failure to reset")

        backend.systemd.call.side_effect = run
        module.recover(journal, backend, OP)
        backend.systemd.call.assert_called_once_with("stop", "--", *backend.units)
        journal.write.assert_called_once_with(OP, "released")

    def test_only_failed_workloads_are_reset(self):
        journal, backend = self.fixture()
        backend.systemd.properties.side_effect = [
            {"ActiveState": "failed"}, {"ActiveState": "inactive"},
        ]
        module.recover(journal, backend, OP)
        self.assertEqual(backend.systemd.call.call_args_list, [
            call("stop", "--", *backend.units),
            call("reset-failed", "--", "web.service"),
        ])
        journal.write.assert_called_once_with(OP, "released")

    def test_confirmed_admission_only_repairs_journal(self):
        journal, backend = self.fixture()
        backend.released.side_effect = None
        backend.released.return_value = True
        backend.admission.startup.closed.return_value = True
        module.recover(journal, backend, OP)
        backend.systemd.call.assert_not_called()
        journal.write.assert_called_once_with(OP, "released")

    def test_persisted_restoration_finishes_without_restarting_workloads(self):
        journal, backend = self.fixture()
        a = backend.admission
        a.directory.__truediv__.return_value.exists.return_value = True
        a.startup.closed.return_value = True
        backend.systemd.stopped.return_value = False
        module.recover(journal, backend, OP)
        a.startup.wait_ready.assert_called_once_with(("web.service",))
        a.finalize.assert_called_once_with(OP, backend.units, resume=True)
        backend.systemd.call.assert_not_called()
        journal.write.assert_called_once_with(OP, "released")

    def test_persisted_restoration_without_live_readiness_is_refused(self):
        journal, backend = self.fixture()
        a = backend.admission
        a.directory.__truediv__.return_value.exists.return_value = True
        backend.systemd.stopped.return_value = False
        a.startup.wait_ready.return_value = False
        with self.assertRaises(RuntimeError):
            module.recover(journal, backend, OP)
        a.finalize.assert_not_called()
        backend.systemd.call.assert_not_called()
        journal.write.assert_not_called()

    def test_persisted_result_after_reboot_reuses_guarded_startup(self):
        journal, backend = self.fixture()
        a = backend.admission
        previous = dict.fromkeys(backend.units, "active")
        record = {"operation_id": OP, "previous": previous}
        a.read.side_effect = [record, record, record]
        backend.systemd.stopped.return_value = True
        a.directory.__truediv__.return_value.exists.return_value = True
        module.recover(journal, backend, OP)
        backend.lease.acquire.assert_called_once()
        a.startup.start.assert_called_once_with(OP, backend.units)
        a.evidence.finish.assert_not_called()
        a.finalize.assert_called_once_with(OP, backend.units)
        journal.write.assert_called_once_with(OP, "released")

    def test_stopped_workloads_require_owned_barrier_for_restart(self):
        journal, backend = self.fixture()
        a = backend.admission
        backend.systemd.stopped.return_value = True
        a.directory.__truediv__.return_value.exists.return_value = True
        a.closed.return_value = False
        with self.assertRaises(RuntimeError):
            module.recover(journal, backend, OP)
        a.startup.start.assert_not_called()
        a.finalize.assert_not_called()
        journal.write.assert_not_called()

    def test_review_required_refuses_restart_despite_matching_release_intent(self):
        journal, backend = self.fixture()
        a = backend.admission
        a.state.read.return_value = {"state": "review_required", "operation_id": OP}
        record = {"operation_id": OP, "previous": dict.fromkeys(backend.units, "active")}
        a.read.side_effect = [record, record]
        with self.assertRaisesRegex(RuntimeError, "Unsupported admission recovery state"):
            module.recover(journal, backend, OP)
        backend.systemd.call.assert_not_called()
        backend.lease.acquire.assert_not_called()
        a.startup.start.assert_not_called()
        a.state.transition.assert_not_called()
        a.evidence.finish.assert_not_called()
        a.finalize.assert_not_called()
        journal.write.assert_not_called()

    def test_wrong_journal_refused(self):
        journal, backend = self.fixture()
        journal.read.return_value = None
        with self.assertRaises(RuntimeError):
            module.recover(journal, backend, OP)
        backend.systemd.call.assert_not_called()
        journal.write.assert_not_called()

    def test_lock_contention_refused(self):
        journal, backend = self.fixture()
        backend.lease.acquire.return_value = False
        with self.assertRaises(RuntimeError):
            module.recover(journal, backend, OP)
        backend.admission.startup.start.assert_not_called()
        journal.write.assert_not_called()

    def test_failed_start_retains_journal(self):
        journal, backend = self.fixture()
        backend.admission.startup.start.return_value = False
        with self.assertRaises(RuntimeError):
            module.recover(journal, backend, OP)
        journal.write.assert_not_called()
        backend.systemd.call.assert_called_with("stop", "--", *backend.units)


if __name__ == "__main__":
    unittest.main()
