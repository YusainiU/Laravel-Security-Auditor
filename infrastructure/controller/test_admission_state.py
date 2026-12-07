import json
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch
from admission_state import AdmissionState

OP = "12345678-1234-1234-1234-123456789abc"
OTHER = "22345678-1234-1234-1234-123456789abc"

class AdmissionStateTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.state = AdmissionState.__new__(AdmissionState)
        self.state.directory = Path(temp.name)
        self.state.path = self.state.directory / "state.json"

    def seed(self, state, op):
        self.state.path.write_text(json.dumps({"state": state, "operation_id": op}, separators=(",", ":")))

    def test_missing_denied(self):
        self.assertFalse(self.state.allowed())

    def test_malformed_denied(self):
        self.state.path.write_text("invalid")
        self.assertFalse(self.state.allowed())

    def test_transitions(self):
        # Mock only the root ownership read boundary; use real atomic writes.
        self.seed("ready", None)
        def read():
            return json.loads(self.state.path.read_text())
        with patch.object(self.state, "read", side_effect=read), patch("admission_state.os.geteuid", return_value=0):
            self.assertTrue(self.state.allowed())
            for phase in ("acquiring", "held", "restoring"):
                self.state.transition(OP, phase)
                self.assertFalse(self.state.allowed())
            with self.assertRaises(RuntimeError):
                self.state.transition(OTHER, "ready")
            self.state.transition(OP, "ready")
            self.assertTrue(self.state.allowed())
            with self.assertRaises(RuntimeError):
                self.state.transition(OP, "acquiring")

    def test_review_terminal(self):
        with patch.object(self.state, "read", return_value={"state": "review_required", "operation_id": OP}), patch("admission_state.os.geteuid", return_value=0):
            self.assertFalse(self.state.allowed())
            with self.assertRaises(RuntimeError):
                self.state.transition(OP, "ready")

if __name__ == "__main__":
    unittest.main()
