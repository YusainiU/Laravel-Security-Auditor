"""Check dependency access after the controller has dropped to a workload identity."""
import os
import stat
import sys
from pathlib import Path


def readable_tree(root):
    vendor = root / "vendor"
    if vendor.resolve(strict=True) != vendor:
        return False
    for name in ("composer.json", "composer.lock", "vendor/autoload.php"):
        path = root / name
        if path.resolve(strict=True) != path or not path.is_file() or not os.access(path, os.R_OK):
            return False

    pending = [vendor]
    seen = set()
    while pending:
        path = pending.pop()
        if path.is_symlink():
            path = path.resolve(strict=True)
            if not (path.is_relative_to(vendor) or path.is_relative_to(root / "packages")):
                return False
        info = path.stat()
        if stat.S_ISDIR(info.st_mode):
            if not os.access(path, os.R_OK | os.X_OK):
                return False
            identity = (info.st_dev, info.st_ino)
            if identity not in seen:
                seen.add(identity)
                pending.extend(path.iterdir())
        elif not stat.S_ISREG(info.st_mode) or not os.access(path, os.R_OK):
            return False
    return True


if __name__ == "__main__":
    try:
        if len(sys.argv) == 2 and os.getuid() == os.geteuid() and os.geteuid() > 0:
            raise SystemExit(0 if readable_tree(Path(sys.argv[1])) else 2)
    except (OSError, RuntimeError, ValueError):
        pass
    raise SystemExit(2)
