"""Development daemon: refuses host mutation until a verified backend exists."""
import fcntl
import os
import socket
import stat
import sys
from pathlib import Path
from controller import Controller, exchange
from journal import Journal

class DisabledBackend:
    def supported(self): return False
    def held(self,op): return False
    def released(self,op): return False

def main():
    if os.geteuid()!=0 or len(sys.argv)!=3:
        raise RuntimeError("Invalid service identity")
    uid,gid=map(int,sys.argv[1:])
    if not 0<uid<4294967295 or not 0<gid<4294967295:
        raise RuntimeError("Invalid client identity")
    os.umask(0o077)
    journal=Journal("/var/lib/security-auditor-controller")
    lock=os.open(journal.directory/"daemon.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    try:
        info=os.fstat(lock)
        if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_nlink!=1 or info.st_mode&0o077:
            raise RuntimeError("Unsafe lock")
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        directory=Path("/run/security-auditor")
        info=directory.lstat()
        if not stat.S_ISDIR(info.st_mode) or info.st_uid!=0 or info.st_mode&0o022:
            raise RuntimeError("Unsafe runtime directory")
        path=directory/"controller.sock"
        if path.exists() or path.is_symlink():
            raise RuntimeError("Existing socket requires operator review")
        with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as listener:
            listener.bind(str(path))
            os.chown(path,0,gid)
            os.chmod(path,0o660)
            listener.listen(8)
            controller=Controller(journal,DisabledBackend())
            try:
                while True:
                    peer,_=listener.accept()
                    with peer:
                        try:
                            exchange(peer,uid,controller)
                        except (OSError,ValueError,TypeError):
                            pass
            finally:
                path.unlink(missing_ok=True)
    finally:
        os.close(lock)

if __name__=="__main__":
    main()
