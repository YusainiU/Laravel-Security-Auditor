import unittest
from unittest.mock import patch, mock_open
from startup_identity import matches

class StartupIdentityTest(unittest.TestCase):
    def check(self, data, uid=1001, effective=1001, unit="app.service"):
        with patch("startup_identity.os.getuid", return_value=uid), patch("startup_identity.os.geteuid", return_value=effective), patch("startup_identity.Path.open", mock_open(read_data=data)):
            return matches(unit, 1001)

    def test_exact_identity(self):
        self.assertTrue(self.check(b"0::/system.slice/app.service\n"))

    def test_wrong_cgroup(self):
        for data in (b"0::/system.slice/other.service\n", b"0::/system.slice/app.service/child\n", b"0::/user.slice/app.service\n", b"x"*4097):
            self.assertFalse(self.check(data))

    def test_wrong_uid(self):
        self.assertFalse(self.check(b"0::/system.slice/app.service\n", uid=1002))
        self.assertFalse(self.check(b"0::/system.slice/app.service\n", effective=0))

    def test_invalid_unit(self):
        self.assertFalse(self.check(b"", unit="../app.service"))

if __name__ == "__main__":
    unittest.main()
