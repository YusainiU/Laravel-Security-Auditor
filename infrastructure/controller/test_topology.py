import json
import unittest
from provision import encode_profile
from topology import validate

class Tests(unittest.TestCase):
    def test_topology(self):
        unit="app-http.service"
        expected={"User":"app","FragmentPath":"/etc/systemd/system/app-http.service","ExecStart":"guard app","ExecCondition":"check"}
        actual=dict(expected,LoadState="loaded",NeedDaemonReload="no",KillMode="control-group",Delegate="no",TriggeredBy="",Triggers="")
        self.assertTrue(validate([unit],lambda _:actual,{unit:expected}))
        for key,value in actual.items():
            altered=dict(actual)
            altered[key]="unexpected"
            self.assertFalse(validate([unit],lambda _:altered,{unit:expected}),key)
        self.assertFalse(validate([unit,unit],lambda _:actual,{unit:expected}))
        self.assertFalse(validate([],lambda _:actual,{}))

    def test_runtime_metadata(self):
        unit = "app-http.service"
        def command(args, pid=0, time="n/a", code="(null)", status="0/0"):
            return ("{ path=/usr/bin/python3 ; argv[]=/usr/bin/python3 " + args
                    + " ; ignore_errors=no ; start_time=[" + time
                    + "] ; stop_time=[n/a] ; pid=" + str(pid)
                    + " ; code=" + code + " ; status=" + status + " }")
        expected = dict(User="app", FragmentPath="/etc/systemd/system/app-http.service",
                        ExecStart=command("guard app"), ExecCondition=command("check"))
        actual = dict(expected, LoadState="loaded", NeedDaemonReload="no",
                      KillMode="control-group", Delegate="no", TriggeredBy="", Triggers="")
        for pid in (123, 456, 0):
            actual["ExecStart"] = command("guard app", pid, "Tue 2026-12-08 13:18:48 GMT")
            actual["ExecCondition"] = command("check", 789, "Tue 2026-12-08 13:18:48 GMT", "exited", "0")
            self.assertTrue(validate([unit], lambda _: actual, {unit: expected}))
        for changed in (command("guard other"), command("guard app").replace("ignore_errors=no", "ignore_errors=yes"),
                        command("guard app") + command("extra"), command("guard app").replace("path=/usr/bin/python3", "path=/bin/sh")):
            actual["ExecStart"] = changed
            self.assertFalse(validate([unit], lambda _: actual, {unit: expected}))

    def test_eight_unit_profile_fits_without_transient_metadata(self):
        def command(guard):
            return (
                "{ path=/usr/bin/python3 ; argv[]=/usr/bin/python3 -E -s "
                "/usr/local/libexec/security-auditor/" + guard
                + " ; ignore_errors=no ; start_time=[n/a] ; stop_time=[n/a]"
                  " ; pid=0 ; code=(null) ; status=0/0 }"
            )

        units = [f"auditor-inventory-{index}.service" for index in range(1, 9)]
        properties = {
            unit: dict(
                User="auditor-web", FragmentPath=f"/etc/systemd/system/{unit}",
                ExecStart=command("workload-guard.py /usr/bin/sleep 600"),
                ExecCondition=command("admission-check.py"),
            )
            for unit in units
        }
        original = json.dumps(dict(version=1, units=properties), separators=(",", ":")).encode()
        self.assertGreater(len(original), 4096)
        profile = encode_profile(properties)
        self.assertLessEqual(len(profile), 4096)
        self.assertNotIn(b"start_time=", profile)

        def actual(unit):
            return dict(properties[unit], LoadState="loaded", NeedDaemonReload="no",
                        KillMode="control-group", Delegate="no", TriggeredBy="", Triggers="")

        parsed = json.loads(profile)["units"]
        self.assertTrue(validate(units, actual, parsed))
        self.assertTrue(validate(units, actual, properties))
        properties[units[-1]]["ExecStart"] = command("workload-guard.py /usr/bin/sleep 601")
        self.assertFalse(validate(units, actual, parsed))
        properties[units[-1]]["ExecStart"] += "x" * 4096
        with self.assertRaisesRegex(RuntimeError, "Profile too large"):
            encode_profile(properties)

if __name__=="__main__": unittest.main()
