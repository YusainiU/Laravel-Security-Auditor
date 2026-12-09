import unittest
from unittest.mock import patch

from daemon import can_switch_workload_identity, main


class ControllerIdentityTests(unittest.TestCase):
    def test_requires_both_effective_capabilities(self):
        for effective, expected in (("c0", True), ("80", False), ("40", False), ("0", False)):
            with self.subTest(effective=effective), patch("daemon.Path.read_text", return_value=(
                    f"CapPrm:\t00000000000000c0\nCapEff:\t{effective}\n")):
                self.assertIs(can_switch_workload_identity(), expected)

    def test_missing_or_unreadable_status_refuses(self):
        for status in ("Uid:\t0\n", "CapEff:\tinvalid\n"):
            with self.subTest(status=status), patch("daemon.Path.read_text", return_value=status):
                self.assertFalse(can_switch_workload_identity())
        with patch("daemon.Path.read_text", side_effect=PermissionError):
            self.assertFalse(can_switch_workload_identity())

    def test_refuses_before_creating_a_journal_or_socket(self):
        with patch("daemon.os.geteuid", return_value=0), patch(
                "daemon.sys.argv", ["controller-launch.py", "997", "989"]), patch(
                "daemon.can_switch_workload_identity", return_value=False), patch(
                "daemon.Journal") as journal, patch("daemon.socket.socket") as socket:
            with self.assertRaisesRegex(RuntimeError, "effective CAP_SETUID and CAP_SETGID"):
                main()
            journal.assert_not_called()
            socket.assert_not_called()


if __name__ == "__main__":
    unittest.main()
