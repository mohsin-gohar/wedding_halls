"""Private ClamAV scanner WSGI application; never expose the daemon itself."""

import hashlib
import hmac
import json
import os
import re
import socket
import struct
import time

MAX_BYTES = 24 * 1024 * 1024
MAX_REPLY = 1024
CHUNK_BYTES = 8192


def scan(input_stream, length, socket_path):
    """Stream the complete body to a local Unix socket without writing files."""
    digest = hashlib.sha256()
    deadline = time.monotonic() + 18.0

    def remaining():
        seconds = deadline - time.monotonic()
        if seconds <= 0:
            raise TimeoutError("scanner deadline")
        return seconds

    with socket.socket(socket.AF_UNIX, socket.SOCK_STREAM) as daemon:
        daemon.settimeout(remaining())
        daemon.connect(socket_path)
        daemon.settimeout(remaining())
        daemon.sendall(b"nINSTREAM\n")
        while length:
            remaining()
            chunk = input_stream.read(min(length, CHUNK_BYTES))
            if not chunk or len(chunk) > min(length, CHUNK_BYTES):
                raise ValueError("incomplete upload")
            digest.update(chunk)
            daemon.settimeout(remaining())
            daemon.sendall(struct.pack("!I", len(chunk)) + chunk)
            length -= len(chunk)
        daemon.settimeout(remaining())
        daemon.sendall(struct.pack("!I", 0))

        reply = b""
        while not reply.endswith(b"\n"):
            if len(reply) >= MAX_REPLY:
                raise ValueError("oversized verdict")
            daemon.settimeout(remaining())
            part = daemon.recv(MAX_REPLY - len(reply))
            if not part:
                raise ValueError("incomplete verdict")
            reply += part

    if reply == b"stream: OK\n":
        status = "CLEAN"
    else:
        match = re.fullmatch(rb"stream: ([^\r\n]+) FOUND\n", reply)
        if not match:
            raise ValueError("invalid verdict")
        name = match.group(1)
        status = (
            "SCAN_INCOMPLETE"
            if name == b"Heuristics.Limits.Exceeded"
            or name.startswith(b"Heuristics.Limits.Exceeded.")
            else "INFECTED"
        )
    return {"status": status, "sha256": digest.hexdigest()}


def application(environ, start_response):
    """Expose only authenticated POST /scan behind a TLS reverse proxy."""
    def respond(status, payload):
        body = json.dumps(payload, separators=(",", ":")).encode("ascii")
        start_response(status, [
            ("Content-Type", "application/json"),
            ("Content-Length", str(len(body))),
            ("Cache-Control", "no-store"),
        ])
        return [body]

    if environ.get("PATH_INFO") != "/scan" or environ.get("QUERY_STRING"):
        return respond("404 Not Found", {"error": "not found"})
    if environ.get("REQUEST_METHOD") != "POST":
        return respond("405 Method Not Allowed", {"error": "method not allowed"})

    token = os.environ.get("RIWAJ_SCANNER_TOKEN", "")
    socket_path = os.environ.get("RIWAJ_CLAMD_SOCKET", "")
    if not re.fullmatch(r"[A-Za-z0-9_-]{43,128}", token) or not socket_path.startswith("/"):
        return respond("503 Service Unavailable", {"error": "scanner unavailable"})

    authorization = environ.get("HTTP_AUTHORIZATION", "")
    if not isinstance(authorization, str) or not authorization.isascii() or not hmac.compare_digest(authorization, "Bearer " + token):
        return respond("401 Unauthorized", {"error": "unauthorized"})
    if environ.get("CONTENT_TYPE") != "application/octet-stream" or environ.get("HTTP_CONTENT_ENCODING", "").lower() not in ("", "identity"):
        return respond("415 Unsupported Media Type", {"error": "unsupported media type"})

    length_text = environ.get("CONTENT_LENGTH", "")
    if not isinstance(length_text, str) or not re.fullmatch(r"[0-9]{1,9}", length_text):
        return respond("411 Length Required", {"error": "length required"})
    length = int(length_text)
    if not 0 < length <= MAX_BYTES:
        return respond("413 Payload Too Large", {"error": "invalid size"})

    try:
        result = scan(environ["wsgi.input"], length, socket_path)
    except (OSError, ValueError, KeyError, EOFError):
        return respond("503 Service Unavailable", {"error": "scanner unavailable"})
    return respond("200 OK", result)
