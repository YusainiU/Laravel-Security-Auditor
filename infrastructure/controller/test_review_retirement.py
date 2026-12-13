import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch, Mock

import review_retirement as review

OP = "12345678-1234-1234-1234-123456789abc"
UNITS = ["web.service", "queue.service"]


class ReviewTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        base = Path(tmp.name)
        self.archive = base / "security-auditor-retired.example"
        self.live = base / "current"
        self.admission = self.archive / "state/security-auditor-admission"
        self.journal = self.archive / "state/security-auditor-controller/operation.json"
        self.intent = self.admission / (OP + ".restoring.json")
        self.save(self.journal, {"operation_id": OP, "state": "releasing"})
        self.save(self.admission / "state.json", {"operation_id": OP, "state": "review_required"})
        for path in (self.intent, self.admission / "blocked.json"):
            self.save(path, {"operation_id": OP, "previous": dict.fromkeys(UNITS, "active")})
        # Simulate root ownership only for this unprivileged fixture.
        import os
        real = os.fstat
        for p in (patch.object(review, "ARCHIVES", base), patch.object(review, "LIVE", self.live),
                  patch.object(review, "trusted"), patch.object(review, "absent", return_value=True),
                  patch.object(review.os, "fstat", side_effect=lambda fd: Mock(
                      st_uid=0, st_mode=real(fd).st_mode, st_nlink=real(fd).st_nlink))):
            p.start()
            self.addCleanup(p.stop)

    def save(self, path, data):
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(json.dumps(data, separators=(",", ":")))
        path.chmod(0o600)

    def collect(self, units=UNITS):
        return review.collect(self.archive, OP, "a"*64, units)

    def test_exact_archive(self):
        self.save(self.live / "security-auditor-controller/operation.json",
                  {"operation_id": "22345678-1234-1234-1234-123456789abc", "state": "held"})
        record = self.collect()
        self.assertEqual(record["units"], sorted(UNITS))
        self.assertEqual(record["archive"]["blocked"], record["archive"]["restoring"])

    def test_active_identity(self):
        self.save(self.live / "security-auditor-admission/blocked.json", {"operation_id": OP})
        self.assertRaises(ValueError, self.collect)

    def test_still_installed_or_incomplete_inventory(self):
        self.assertRaises(ValueError, self.collect, UNITS[:1])
        review.absent.return_value = False
        self.assertRaises(ValueError, self.collect)

    def test_live_operation_artifacts(self):
        for name in ("startup.json", "release-approved.json", OP + ".restoring.json", OP + ".restored.json"):
            with self.subTest(name=name):
                path = self.live / "security-auditor-admission" / name
                self.save(path, {"operation_id": OP})
                self.assertRaises(ValueError, self.collect)
                path.unlink()

    def test_wrong_phase(self):
        self.save(self.journal, {"operation_id": OP, "state": "released"})
        self.assertRaises(ValueError, self.collect)

    def test_changed_intent(self):
        self.save(self.intent, {"operation_id": OP, "previous": dict.fromkeys(UNITS, "inactive")})
        self.assertRaises(ValueError, self.collect)

    def test_result_present_even_if_broken_link(self):
        (self.admission / (OP + ".restored.json")).symlink_to("missing")
        self.assertRaises(ValueError, self.collect)

    def test_untrusted_file(self):
        self.intent.chmod(0o666)
        self.assertRaises(ValueError, self.collect)


class UnitInspectionTest(unittest.TestCase):
    @patch.object(review.subprocess, "run")
    def test_only_absent_inactive_units_pass(self, run):
        reply = run.return_value
        reply.returncode, reply.stderr = 0, b""
        reply.stdout = b"LoadState=not-found\nMainPID=0\nActiveState=inactive\n"
        self.assertTrue(review.absent("old.service"))
        reply.stderr = b"bus unavailable"
        self.assertFalse(review.absent("old.service"))
        reply.stderr = b""
        reply.stdout = b"LoadState=loaded\nMainPID=0\nActiveState=inactive\n"
        self.assertFalse(review.absent("old.service"))
        reply.stdout = b"LoadState=not-found\nMainPID=12\nActiveState=inactive\n"
        self.assertFalse(review.absent("old.service"))

    def test_untrusted_directory(self):
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp)
            path.chmod(0o750)
            with self.assertRaises(ValueError):
                review.trusted(path)
