"""Read-only preflight for offline service upgrade or retirement."""
import os
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from daemon import configured_backend
from journal import Journal
from lifecycle import settled_host


def check(backend, journal):
    with settled_host(backend, journal):
        pass


if __name__ == "__main__":
    try:
        if len(sys.argv) != 1 or os.geteuid() != 0:
            raise RuntimeError("Administrator inspection required")
        check(configured_backend(), Journal("/var/lib/security-auditor-controller"))
        print("Host lifecycle evidence is settled.")
    except Exception:
        print("Host lifecycle check refused. Review units, admission and controller evidence.", file=sys.stderr)
        raise SystemExit(2)
