import importlib.util
import unittest
from pathlib import Path
from unittest.mock import Mock, patch

from systemd_backend import Backend

spec = importlib.util.spec_from_file_location("lifecycle_check", Path(__file__).with_name("lifecycle-check.py"))
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)
OP = "12345678-1234-1234-1234-123456789abc"
TIMER = "security-auditor-remediation.timer"


class LifecycleCheckTests(unittest.TestCase):
    def setUp(self):
        self.backend = Mock(spec=Backend)
        self.backend.units = ("test-web.service", "test-queue.service")
        self.backend.admission = Mock()
        self.backend.systemd = Mock()
        self.backend.lease = Mock()
        self.backend.admission.state.read.return_value = {"state": "ready", "operation_id": OP}
        self.journal = Mock()
        self.journal.read.return_value = {"state": "released", "operation_id": OP}
        self.properties = {"Job": "", "NeedDaemonReload": "no", "UnitFileState": "disabled", "ActiveState": "inactive"}
        self.backend.systemd.properties.side_effect = lambda unit: dict(self.properties)
        absence = patch.object(module.os.path, "lexists", return_value=False)
        self.addCleanup(absence.stop)
        absence.start()

    def test_settled_host_with_no_active_workload(self):
        module.check(self.backend, self.journal)
        self.backend.admission.evidence.confirmed.assert_called_once_with(OP, self.backend.units)
        self.backend.lease.release.assert_called_once()

    def test_refuses_unresolved_or_mismatched_evidence(self):
        self.backend.admission.state.read.return_value = {"state": "held", "operation_id": OP}
        with self.assertRaisesRegex(RuntimeError, "Admission is not settled"):
            module.check(self.backend, self.journal)
        self.backend.admission.state.read.return_value = {"state": "ready", "operation_id": OP}
        self.journal.read.return_value = {"state": "releasing", "operation_id": OP}
        with self.assertRaisesRegex(RuntimeError, "journal does not match"):
            module.check(self.backend, self.journal)
        self.backend.lease.acquire.assert_not_called()

    def test_refuses_enabled_timer_or_pending_job(self):
        self.backend.systemd.properties.side_effect = lambda unit: (
            dict(self.properties, UnitFileState="enabled") if unit == TIMER else dict(self.properties))
        with self.assertRaisesRegex(RuntimeError, "timer is not disabled"):
            module.check(self.backend, self.journal)
        self.backend.systemd.properties.side_effect = lambda unit: dict(self.properties, Job="10")
        with self.assertRaisesRegex(RuntimeError, "workload is not stopped"):
            module.check(self.backend, self.journal)
        self.backend.lease.acquire.assert_not_called()

    def test_changed_evidence_releases_temporary_lease(self):
        self.journal.read.side_effect = [
            {"state": "released", "operation_id": OP},
            {"state": "held", "operation_id": OP},
        ]
        with self.assertRaisesRegex(RuntimeError, "evidence changed"):
            module.check(self.backend, self.journal)
        self.backend.lease.release.assert_called_once()


if __name__ == "__main__":
    unittest.main()
