"""Controller core; deliberately no default host backend."""
import json
import re
import socket
import struct
import time
from deadline import budget, remaining
from journal import UUID

# Leave time for the response inside the native transport’s 30-second limit.
EXCHANGE_BUDGET = 27

def request(data):
    if len(data)>4096 or not data.endswith(b"\n"):
        raise ValueError("Invalid frame")
    obj=json.loads(data)
    if not isinstance(obj,dict) or list(obj)!=["version","action","operation_id","nonce"] or type(obj["version"]) is not int or obj["version"]!=1:
        raise ValueError("Invalid request")
    if json.dumps(obj,separators=(",",":")).encode()+b"\n"!=data:
        raise ValueError("Noncanonical request")
    action, op, nonce=obj["action"],obj["operation_id"],obj["nonce"]
    if not isinstance(nonce,str) or not re.fullmatch("[0-9a-f]{64}",nonce):
        raise ValueError("Invalid nonce")
    if action=="capability":
        if op is not None:
            raise ValueError("Invalid operation")
    elif action not in ("acquire","inspect","release","verify_dependencies") or not isinstance(op,str) or not UUID.fullmatch(op):
        raise ValueError("Invalid operation")
    return obj

class Controller:
    def __init__(self,journal,backend):
        self.journal=journal
        self.backend=backend

    def execute(self,action,op,peer_pid=None):
        current=self.journal.read()
        if action=="capability":
            return "supported" if self.backend.supported() is True and (current is None or current["state"]=="released") else "unsupported"
        if action=="inspect":
            if current and current["operation_id"]==op:
                if current["state"]=="held" and self.backend.held(op) is True:
                    return "held"
                if current["state"]=="released" and self.backend.released(op) is True:
                    return "released"
            return "uncertain"
        if action == "verify_dependencies":
            if (current == {"operation_id": op, "state": "held"} and self.backend.held(op)
                    and self.backend.dependencies_readable(peer_pid) and self.backend.held(op)):
                return "verified"
            return "uncertain"
        if action=="acquire":
            if self.backend.supported() is not True or (current and current["state"]!="released"):
                return "uncertain"
            remaining()
            self.journal.write(op,"acquiring")
            if self.backend.acquire(op) is True and self.backend.held(op) is True:
                remaining()
                self.journal.write(op,"held")
                return "held"
            return "uncertain"
        if action=="release":
            if not current or current!={"operation_id":op,"state":"held"} or self.backend.held(op) is not True or self.backend.may_release(op) is not True:
                return "uncertain"
            remaining()
            self.journal.write(op,"releasing")
            if self.backend.release(op) is True and self.backend.released(op) is True:
                remaining()
                self.journal.write(op,"released")
                return "released"
        return "uncertain"

def exchange(peer,uid,controller):
    if type(uid) is not int or uid<=0:
        return
    pid,actual,_=struct.unpack("3i",peer.getsockopt(socket.SOL_SOCKET,socket.SO_PEERCRED,12))
    if actual!=uid:
        return
    started=time.monotonic()
    deadline=started+5
    data=bytearray()
    while True:
        read_remaining=deadline-time.monotonic()
        if read_remaining<=0:
            return
        peer.settimeout(read_remaining)
        chunk=peer.recv(4097-len(data))
        if not chunk:
            break
        data.extend(chunk)
        if len(data)>4096:
            return
    obj=request(bytes(data))
    try:
        with budget(started+EXCHANGE_BUDGET):
            remaining()
            state=controller.execute(obj["action"],obj["operation_id"],pid)
            remaining()
    except Exception:
        state="unsupported" if obj["action"]=="capability" else "uncertain"
    obj["state"]=state
    peer.settimeout(1)
    peer.sendall(json.dumps(obj,separators=(",",":")).encode()+b"\n")
