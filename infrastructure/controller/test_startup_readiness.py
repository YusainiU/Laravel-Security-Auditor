import unittest
from unittest.mock import Mock, patch
from startup import Startup


class StartupReadinessTest(unittest.TestCase):
    def fixture(self):
        admission = Mock()
        admission.directory = __import__("pathlib").Path("/unused")
        return Startup(admission, Mock(), ("web.service",), {"web.service": 1000})

    def test_waits_for_guard(self):
        startup = self.fixture()
        startup.workload_ready = Mock(side_effect=[False, False, True])
        with patch("startup.time.sleep"):
            self.assertTrue(startup.wait_ready(("web.service",)))
        self.assertEqual(startup.workload_ready.call_count, 3)

    def test_timeout_fails_closed(self):
        startup = self.fixture()
        startup.workload_ready = Mock(return_value=False)
        self.assertFalse(startup.wait_ready(("web.service",), timeout=0))

    def test_active_state_alone_is_insufficient(self):
        startup = self.fixture()
        startup.systemd.properties.return_value = {
            "ActiveState": "active", "SubState": "running", "MainPID": "0"
        }
        self.assertFalse(startup.workload_ready("web.service"))


if __name__ == "__main__":
    unittest.main()
