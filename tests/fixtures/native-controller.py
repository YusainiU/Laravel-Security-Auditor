"""Disposable container fixture only. Never deploy as a host controller."""
import json
import os
import socket
import struct
import sys

path = "/run/security-auditor/controller.sock"
mode = sys.argv[1]
with socket.socket(socket.AF_UNIX, socket.SOCK_STREAM) as server:
    server.bind(path)
    os.chmod(path, 0o660)
    server.listen(1)
    server.settimeout(10)
    with server.accept()[0] as peer:
        peer.settimeout(5)
        pid, uid, gid = struct.unpack("3i", peer.getsockopt(socket.SOL_SOCKET, socket.SO_PEERCRED, 12))
        if uid != 10001:
            sys.exit(0)
        data = bytearray()
        while True:
            chunk = peer.recv(4097)
            if not chunk:
                break
            data.extend(chunk)
            if len(data) > 4096:
                sys.exit(2)
        if not data or mode == "disconnect":
            sys.exit(0)
        request = json.loads(data)
        request["state"] = {"capability": "supported", "acquire": "held", "inspect": "held", "release": "released"}[request["action"]]
        if mode == "nonce":
            request["nonce"] = "b" * 64
        peer.sendall(json.dumps(request, separators=(",", ":")).encode() + b"\n")
