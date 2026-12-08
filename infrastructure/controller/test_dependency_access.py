import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path


@unittest.skipIf(os.geteuid() == 0, "Permission checks require an unprivileged identity")
class DependencyAccessTests(unittest.TestCase):
    def setUp(self):
        fixture = tempfile.TemporaryDirectory()
        self.addCleanup(fixture.cleanup)
        self.root = Path(fixture.name).resolve()
        (self.root / "vendor").mkdir()
        for name in ("composer.json", "composer.lock", "vendor/autoload.php"):
            (self.root / name).touch()

    def probe(self):
        script = Path(__file__).with_name("dependency-access.py")
        return subprocess.run(
            [sys.executable, "-I", str(script), str(self.root)], check=False,
        ).returncode

    def test_refuses_unreadable_file_and_untraversable_directory(self):
        package = self.root / "vendor" / "package"
        package.mkdir()
        source = package / "source.php"
        source.touch()
        self.assertEqual(self.probe(), 0)
        source.chmod(0)
        self.assertEqual(self.probe(), 2)
        source.chmod(0o600)
        package.chmod(0o400)
        self.addCleanup(package.chmod, 0o700)
        self.assertEqual(self.probe(), 2)

    def test_checks_local_package_links_and_refuses_links_outside_dependencies(self):
        package = self.root / "packages" / "package"
        package.mkdir(parents=True)
        source = package / "source.php"
        source.touch()
        (self.root / "vendor" / "linked").symlink_to("../packages/package")
        self.assertEqual(self.probe(), 0)
        source.chmod(0)
        self.assertEqual(self.probe(), 2)
        source.chmod(0o600)
        (self.root / "vendor" / "unrelated").symlink_to("../composer.json")
        self.assertEqual(self.probe(), 2)
