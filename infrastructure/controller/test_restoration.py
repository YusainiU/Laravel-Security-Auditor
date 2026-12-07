import json
import tempfile
import unittest
from pathlib import Path
from restoration import Restoration

OP = "12345678-1234-1234-1234-123456789abc"
OTHER = "22345678-1234-1234-1234-123456789abc"
PREVIOUS = {"web.service": "active", "queue.service": "inactive"}

class Fixture:
    def __init__(self, directory):
        self.directory = Path(directory)
        (self.directory / "blocked.json").write_text(json.dumps(
            {"operation_id": OP, "previous": PREVIOUS}))
    def read(self, name):
        return json.loads((self.directory / name).read_text())
    def closed(self, op, units):
        return op == OP and set(units) == set(PREVIOUS)
    def sync(self):
        pass

class RestorationTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.admission = Fixture(self.temp.name)
        self.restore = Restoration(self.admission)

    def test_confirmed_release(self):
        previous = self.restore.begin(OP, PREVIOUS)
        self.assertEqual(previous, PREVIOUS)
        self.assertFalse(self.restore.confirmed(OP, PREVIOUS))
        self.restore.finish(OP, previous, lambda states: states == PREVIOUS)
        self.assertTrue(self.restore.confirmed(OP, PREVIOUS))
        self.assertFalse(self.restore.confirmed(OTHER, PREVIOUS))
        self.assertFalse(self.restore.confirmed(OP, ["web.service"]))

    def test_failed_verification_retains_intent(self):
        previous = self.restore.begin(OP, PREVIOUS)
        with self.assertRaises(RuntimeError):
            self.restore.finish(OP, previous, lambda states: False)
        self.assertTrue((self.admission.directory / f"{OP}.restoring.json").exists())
        self.assertFalse(self.restore.confirmed(OP, PREVIOUS))

    def test_wrong_owner_refused(self):
        with self.assertRaises(RuntimeError):
            self.restore.begin(OTHER, PREVIOUS)

    def test_duplicate_intent_refused(self):
        self.restore.begin(OP, PREVIOUS)
        with self.assertRaises(FileExistsError):
            self.restore.begin(OP, PREVIOUS)

    def test_changed_previous_state_refused(self):
        self.restore.begin(OP, PREVIOUS)
        with self.assertRaises(RuntimeError):
            self.restore.finish(OP, {"web.service": "inactive"}, lambda _: True)

    def test_distinct_operation_records(self):
        self.restore.begin(OP, PREVIOUS)
        self.restore.record(self.restore.name(OTHER, "restoring"), OTHER, PREVIOUS)
        self.assertEqual(self.admission.read(self.restore.name(OP, "restoring"))["operation_id"], OP)
        self.assertEqual(self.admission.read(self.restore.name(OTHER, "restoring"))["operation_id"], OTHER)

    def test_symlink_refused(self):
        (self.admission.directory / f"{OP}.restoring.json").symlink_to("blocked.json")
        with self.assertRaises(FileExistsError):
            self.restore.begin(OP, PREVIOUS)

if __name__ == "__main__":
    unittest.main()
