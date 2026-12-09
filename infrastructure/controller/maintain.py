"""Refresh controller runtime files or archive a settled dedicated installation."""
import argparse
import grp
import json
import os
from pathlib import Path
import pwd
import re
import shutil
import stat
import subprocess
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
from daemon import configured_backend
from journal import Journal
from lifecycle import controller_lock, settled_host

CONTROLLER = "security-auditor-controller.service"
REMEDIATION = "security-auditor-remediation.service"
TIMER = "security-auditor-remediation.timer"
RUNTIME = Path("/usr/local/libexec/security-auditor")
UNITS = Path("/etc/systemd/system")
ADMISSION = Path("/var/lib/security-auditor-admission")
JOURNAL = Path("/var/lib/security-auditor-controller")
ARCHIVES = Path("/var/backups")


def trusted(path, leaf_type):
    """Refuse symlinks, untrusted ownership and writable provenance."""
    if not path.is_absolute() or ".." in path.parts:
        raise RuntimeError("An absolute trusted path is required")
    for item in (path, *path.parents):
        info = item.lstat()
        expected = leaf_type if item == path else stat.S_ISDIR
        if not expected(info.st_mode) or info.st_uid != 0 or info.st_mode & 0o022:
            raise RuntimeError("Unsafe infrastructure path")


def check_application(systemd):
    props = systemd.properties(REMEDIATION)
    app = Path(props["WorkingDirectory"])
    if not app.is_absolute() or app == Path("/") or app.resolve(strict=True) != app:
        raise RuntimeError("Canonical application directory required")
    user = pwd.getpwnam(props["User"])
    if user.pw_uid <= 0 or props["DynamicUser"] != "no":
        raise RuntimeError("Dedicated non-root remediation account required")
    group = props["Group"]
    gid = int(group) if group.isdecimal() else grp.getgrnam(group).gr_gid if group else user.pw_gid
    groups = set(os.getgrouplist(user.pw_name, gid))
    for group in props["SupplementaryGroups"].split():
        groups.add(int(group) if group.isdecimal() else grp.getgrnam(group).gr_gid)

    result = subprocess.run(
        ["/usr/bin/php", str(app / "artisan"), "security:orchestration-lifecycle-check", "--no-interaction"],
        cwd=app, user=user.pw_uid, group=gid, extra_groups=tuple(sorted(groups)),
        env={"PATH": "/usr/local/bin:/usr/bin:/bin", "LANG": "C", "HOME": user.pw_dir},
        stdin=subprocess.DEVNULL, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=30,
    )
    if result.returncode != 0:
        raise RuntimeError("Application lifecycle check refused")


def retirement_sources(backend):
    selected = []
    for unit in (TIMER, REMEDIATION, CONTROLLER, *backend.units):
        properties = backend.systemd.properties(unit)
        path = UNITS / unit
        if (properties.get("FragmentPath") != str(path)
                or properties.get("UnitFileState") not in ("disabled", "static")):
            raise RuntimeError("Only disabled or static local unit files can be archived")
        trusted(path, stat.S_ISREG)
        selected.append((path, Path("units") / unit))
        dropin = UNITS / (unit + ".d")
        for entry in properties.get("DropInPaths", "").split():
            path = Path(entry)
            if path.parent != dropin:
                raise RuntimeError("External unit drop-in requires independent review")
            trusted(path, stat.S_ISREG)
        if os.path.lexists(dropin):
            trusted(dropin, stat.S_ISDIR)
            selected.append((dropin, Path("units") / dropin.name))
    for path in (RUNTIME, ADMISSION, JOURNAL):
        trusted(path, stat.S_ISDIR)
        selected.append((path, Path("infrastructure") / path.name))
    return selected


def sync_directory(path):
    fd = os.open(path, os.O_RDONLY | os.O_DIRECTORY)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def make_archive(action, moves):
    trusted(ARCHIVES, stat.S_ISDIR)
    device = ARCHIVES.stat().st_dev
    if any(path.lstat().st_dev != device for path, _ in moves):
        raise RuntimeError("Archive and original infrastructure must share a filesystem")
    archive = Path(tempfile.mkdtemp(prefix=f"security-auditor-{action}.", dir=ARCHIVES))
    for _, relative in moves:
        (archive / relative).parent.mkdir(mode=0o700, parents=True, exist_ok=True)
    with (archive / "inventory.json").open("x") as stream:
        json.dump({"action": action, "paths": {str(src): str(target) for src, target in moves}}, stream)
        stream.write("\n")
        stream.flush()
        os.fsync(stream.fileno())
    for directory in {(archive / relative).parent for _, relative in moves}:
        sync_directory(directory)
    sync_directory(archive)
    sync_directory(ARCHIVES)
    return archive


def move_all(moves, complete, restore=None):
    moved = []
    try:
        for source, target in moves:
            source.rename(target)
            moved.append((source, target))
            sync_directory(source.parent)
            sync_directory(target.parent)
        complete()
    except Exception:
        try:
            for source, target in reversed(moved):
                target.rename(source)
                sync_directory(target.parent)
                sync_directory(source.parent)
            if restore is not None:
                restore()
        except Exception as error:
            raise RuntimeError("Automatic reversal failed; consult the archive inventory") from error
        raise


def staged_runtime(source, binary, target):
    manifest = source / "runtime-files"
    trusted(manifest, stat.S_ISREG)
    trusted(binary, stat.S_ISREG)
    names = manifest.read_text().splitlines()
    if (len(names) != len(set(names)) or any(not re.fullmatch(r"[a-z][a-z0-9_-]*\.py", name) for name in names)
            or not {"controller-launch.py", "deadline.py", "dependency-access.py", "workload-guard.py",
                    "admission-check.py", "recover-release.py", "maintain.py"}.issubset(names)):
        raise RuntimeError("Invalid controller runtime inventory")
    for name in names:
        file = source / name
        trusted(file, stat.S_ISREG)
        shutil.copyfile(file, target / name)
        (target / name).chmod(0o644)
    shutil.copyfile(manifest, target / manifest.name)
    (target / manifest.name).chmod(0o644)
    shutil.copyfile(binary, target / "host-transport")
    (target / "host-transport").chmod(0o755)
    target.chmod(0o755)
    for file in target.iterdir():
        with file.open("rb") as stream:
            os.fsync(stream.fileno())
    sync_directory(target)


def refresh(source, binary):
    trusted(RUNTIME, stat.S_ISDIR)
    # Stage beside the live directory so publishing the replacement is a rename.
    with tempfile.TemporaryDirectory(prefix=".security-auditor-stage.", dir=RUNTIME.parent) as scratch:
        candidate = Path(scratch) / RUNTIME.name
        candidate.mkdir(mode=0o700)
        staged_runtime(source, binary, candidate)
        moves = [(RUNTIME, Path("runtime"))]
        archive = make_archive("refresh", moves)
        print(f"Maintenance archive: {archive}", flush=True)
        move_all([(RUNTIME, archive / "runtime"), (candidate, RUNTIME)], lambda: None)


def retire(backend):
    moves = retirement_sources(backend)
    archive = make_archive("retirement", moves)
    print(f"Maintenance archive: {archive}", flush=True)
    reload_units = lambda: backend.systemd.call("daemon-reload")
    move_all([(source, archive / target) for source, target in moves], reload_units, reload_units)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    action = parser.add_subparsers(dest="action", required=True)
    install = action.add_parser("refresh")
    install.add_argument("source", type=Path, help="Trusted candidate controller source directory")
    install.add_argument("binary", type=Path, help="Trusted candidate native transport")
    action.add_parser("retire")
    args = parser.parse_args()
    if os.geteuid() != 0:
        raise RuntimeError("Administrator maintenance required")
    os.umask(0o077)

    backend = configured_backend()
    journal = Journal(JOURNAL)
    with controller_lock(journal), settled_host(backend, journal):
        check_application(backend.systemd)
        if args.action == "refresh":
            refresh(args.source, args.binary)
        else:
            retire(backend)
    print("Offline infrastructure maintenance completed. No services started or enabled.")


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        print("Infrastructure maintenance stopped:", type(error).__name__, file=sys.stderr)
        if isinstance(error, RuntimeError):
            print(str(error), file=sys.stderr)
        raise SystemExit(2)
