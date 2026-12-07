"""Run only inside the disposable test image."""
import json
import os
import pathlib
import subprocess
import sys
import time

directory = pathlib.Path("/run/security-auditor")
sock = directory / "controller.sock"
helper = "/usr/local/libexec/security-auditor/host-transport"
directory.mkdir(mode=0o755)
os.chown(directory, 0, 0)
nonce = "a" * 64
count = 0

def identity(uid):
    def switch():
        os.setgroups([])
        os.setgid(10001)
        os.setuid(uid)
    return switch

def exchange(uid=10001, action="capability", data=None):
    if data is None:
        data = (json.dumps(dict(version=1, action=action, operation_id=None if action=="capability" else "12345678-1234-1234-1234-123456789abc", nonce=nonce), separators=(",", ":"))+"\n").encode()
    return subprocess.run([helper, "exchange"], input=data, capture_output=True,
                          env={"PATH":"/usr/bin:/bin","LANG":"C"}, timeout=8,
                          preexec_fn=identity(uid))

def check(condition, label):
    global count
    if not condition:
        raise RuntimeError(label)
    count += 1
    print("PASS:", label, flush=True)

def refused(result):
    return result.returncode == 2 and not result.stdout and not result.stderr

def scenario(mode, server_uid=0, client_uid=10001, action="capability", php_mode=None, unsafe=None):
    if server_uid:
        os.chown(directory, server_uid, 10001)
    server = subprocess.Popen([sys.executable, "/fixtures/native-controller.py", mode],
                              preexec_fn=identity(server_uid))
    try:
        deadline=time.monotonic()+5
        while not sock.exists():
            if server.poll() is not None or time.monotonic()>deadline:
                raise RuntimeError("controller failed to start")
            time.sleep(.02)
        # Restore protected metadata even for the non-root listening peer.
        os.chown(directory,0,0)
        os.chown(sock,0,10001)
        os.chmod(sock,0o660)
        if unsafe=="socket":
            os.chmod(sock,0o666)
        if unsafe=="executable":
            os.chmod(helper,0o775)
        if unsafe=="symlink":
            sock.rename(directory/"real.sock")
            sock.symlink_to(directory/"real.sock")
        if php_mode is not None:
            result = subprocess.run(["/usr/bin/php","/fixtures/native-php-integration.php",php_mode],capture_output=True,timeout=45,preexec_fn=identity(client_uid))
            if result.returncode or result.stderr:
                print("PHP fixture diagnostic:", result.returncode, repr(result.stderr[:2048]), flush=True)
            return result
        return exchange(client_uid,action)
    finally:
        if server.poll() is None:
            server.terminate()
        server.wait(timeout=5)
        sock.unlink(missing_ok=True)
        (directory/"real.sock").unlink(missing_ok=True)
        os.chmod(helper,0o755)
        os.chown(directory,0,0)

for action,state in [("capability","supported"),("acquire","held"),("inspect","held"),("release","released")]:
    result=scenario("normal",action=action)
    check(result.returncode==0 and not result.stderr and json.loads(result.stdout)["state"]==state and json.loads(result.stdout)["nonce"]==nonce, "authenticated "+action)
check(refused(scenario("normal",server_uid=10002)), "non-root controller refused despite root-owned socket")
check(refused(scenario("normal",client_uid=10002)), "unauthorized client refused by fixture")
check(refused(scenario("disconnect")), "controller disconnect refused")
check(refused(exchange(0)), "root helper invocation refused")
check(refused(exchange(data=b"x"*4097)), "installed helper oversized request refused")
check(refused(exchange(data=b"invalid\n")), "installed helper malformed request refused")
check(refused(exchange()), "missing controller refused")
print(f"PASS: {count} installed native transport assertions")

for mode in ["capability","acquire","inspect","release"]:
    result=scenario("normal",php_mode=mode)
    check(result.returncode==0 and result.stdout==b"yes" and not result.stderr,"PHP adapter "+mode)
for mode,server_mode,uid,unsafe in [
    ("capability","nonce",10001,None),
    ("capability","disconnect",10001,None),
    ("capability","normal",10002,None),
    ("production","normal",10001,None),
    ("disabled","normal",10001,None),
    ("capability","normal",10001,"socket"),
    ("capability","normal",10001,"executable"),
    ("capability","normal",10001,"symlink"),
]:
    result=scenario(server_mode,client_uid=uid,php_mode=mode,unsafe=unsafe)
    check(result.returncode==0 and result.stdout==b"no" and not result.stderr,"PHP refusal "+str((mode,server_mode,uid,unsafe)))
print(f"PASS: {count} combined native and PHP integration assertions")
