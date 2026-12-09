from contextlib import ExitStack, contextmanager
import json
from pathlib import Path
import tempfile
from types import SimpleNamespace
import unittest
from unittest.mock import Mock, patch

import maintain


class OfflineMaintenanceTests(unittest.TestCase):
    def setUp(self):
        temporary = tempfile.TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        root = Path(temporary.name)
        stack = ExitStack()
        self.addCleanup(stack.close)
        for key, name in (("ARCHIVES", "archive"), ("RUNTIME", "runtime"), ("ADMISSION", "admission"),
                          ("JOURNAL", "journal"), ("UNITS", "units")):
            path = root / name
            path.mkdir()
            stack.enter_context(patch.object(maintain, key, path))
        stack.enter_context(patch.object(maintain, "trusted"))
        self.binary = root / "transport"
        self.binary.write_text("test binary")

    def test_refresh_archives_old_runtime_and_preserves_state_and_units(self):
        source = Path(__file__).parent
        (maintain.RUNTIME / "old.py").write_text("old")
        (maintain.ADMISSION / "state.json").write_text("admission")
        (maintain.JOURNAL / "operation.json").write_text("journal")
        (maintain.UNITS / maintain.CONTROLLER).write_text("unit")
        maintain.refresh(source, self.binary)
        archive, = maintain.ARCHIVES.iterdir()
        self.assertEqual((archive / "runtime/old.py").read_text(), "old")
        self.assertEqual((maintain.RUNTIME / "host-transport").read_text(), "test binary")
        self.assertTrue((maintain.RUNTIME / "maintain.py").is_file())
        self.assertEqual((maintain.ADMISSION / "state.json").read_text(), "admission")
        self.assertEqual((maintain.JOURNAL / "operation.json").read_text(), "journal")
        self.assertEqual((maintain.UNITS / maintain.CONTROLLER).read_text(), "unit")

    def retirement_fixture(self):
        backend = Mock()
        backend.units = ("test-web.service",)
        for unit in (maintain.TIMER, maintain.REMEDIATION, maintain.CONTROLLER, *backend.units):
            (maintain.UNITS / unit).write_text(unit)
        dropin = maintain.UNITS / "test-web.service.d"
        dropin.mkdir()
        (dropin / "fixture.conf").touch()
        backend.systemd.properties.side_effect = lambda unit: {
            "FragmentPath": str(maintain.UNITS / unit), "UnitFileState": "disabled",
            "DropInPaths": str(dropin / "fixture.conf") if unit == "test-web.service" else "",
        }
        return backend

    def test_retire_archives_workloads_and_evidence_and_only_reloads_units(self):
        backend = self.retirement_fixture()
        maintain.retire(backend)
        archive, = maintain.ARCHIVES.iterdir()
        inventory = json.loads((archive / "inventory.json").read_text())
        self.assertEqual(inventory["action"], "retirement")
        for source, target in inventory["paths"].items():
            self.assertFalse(Path(source).exists())
            self.assertTrue((archive / target).exists())
        self.assertTrue((archive / "units/test-web.service.d/fixture.conf").is_file())
        backend.systemd.call.assert_called_once_with("daemon-reload")

    def test_failed_reload_restores_the_original_paths(self):
        backend = self.retirement_fixture()
        backend.systemd.call.side_effect = [OSError("test reload failed"), None]
        with self.assertRaisesRegex(OSError, "test reload failed"):
            maintain.retire(backend)
        archive, = maintain.ARCHIVES.iterdir()
        for source in json.loads((archive / "inventory.json").read_text())["paths"]:
            self.assertTrue(Path(source).exists())
        self.assertEqual(backend.systemd.call.call_count, 2)

    def test_external_drop_in_is_refused_before_any_archive(self):
        backend = self.retirement_fixture()
        original = backend.systemd.properties.side_effect
        backend.systemd.properties.side_effect = lambda unit: (
            dict(original(unit), DropInPaths="/run/systemd/system/test-web.service.d/hook.conf")
            if unit == "test-web.service" else original(unit))
        with self.assertRaisesRegex(RuntimeError, "External unit drop-in"):
            maintain.retire(backend)
        self.assertEqual(list(maintain.ARCHIVES.iterdir()), [])
        backend.systemd.call.assert_not_called()

    def test_missing_application_eligibility_never_changes_runtime(self):
        events = []

        @contextmanager
        def lock(_journal):
            events.append("controller locked")
            yield
            events.append("controller unlocked")

        @contextmanager
        def host(_backend, _journal):
            events.append("workloads locked")
            try:
                yield
            finally:
                events.append("workloads unlocked")

        with patch("maintain.os.geteuid", return_value=0), patch(
                "maintain.os.umask"), patch("maintain.sys.argv", ["maintain.py", "retire"]), patch(
                "maintain.configured_backend"), patch("maintain.Journal"), patch(
                "maintain.controller_lock", lock), patch("maintain.settled_host", host), patch(
                "maintain.check_application", side_effect=RuntimeError("Application lifecycle check refused")), patch(
                "maintain.retire") as retire:
            with self.assertRaisesRegex(RuntimeError, "Application lifecycle check refused"):
                maintain.main()
        retire.assert_not_called()
        self.assertIn("workloads unlocked", events)

    def test_application_check_runs_php_as_remediation_user_with_clean_environment(self):
        systemd = Mock()
        systemd.properties.return_value = {"WorkingDirectory": str(maintain.RUNTIME),
                                           "User": "rem", "Group": "20", "DynamicUser": "no",
                                           "SupplementaryGroups": "30"}
        account = SimpleNamespace(pw_name="rem", pw_uid=100, pw_gid=10, pw_dir="/var/lib/rem")
        with patch("maintain.pwd.getpwnam", return_value=account), patch(
                "maintain.os.getgrouplist", return_value=[20]), patch(
                "maintain.subprocess.run", return_value=SimpleNamespace(returncode=0)) as run:
            maintain.check_application(systemd)
        self.assertEqual(run.call_args.args[0][-2:], ["security:orchestration-lifecycle-check", "--no-interaction"])
        self.assertEqual(run.call_args.kwargs["user"], 100)
        self.assertEqual(run.call_args.kwargs["group"], 20)
        self.assertEqual(run.call_args.kwargs["extra_groups"], (20, 30))
        self.assertEqual(set(run.call_args.kwargs["env"]), {"PATH", "LANG", "HOME"})


if __name__ == "__main__":
    unittest.main()
