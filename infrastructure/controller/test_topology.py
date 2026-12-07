import unittest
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

if __name__=="__main__": unittest.main()
