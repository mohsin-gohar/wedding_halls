"""Synthetic-only tests: no running ClamAV, network, real media or credentials."""

import hashlib
import io
import json
import os
import unittest
from unittest.mock import patch

import worker


class FakeDaemon:
    def __init__(self, reply):
        self.reply = reply
        self.sent = b""
        self.closed = False

    def __enter__(self):
        return self

    def __exit__(self, *args):
        self.closed = True

    def settimeout(self, _):
        pass

    def connect(self, path):
        if path != "/private/test-clamd.sock":
            raise OSError("wrong synthetic socket")

    def sendall(self, data):
        self.sent += data

    def recv(self, size):
        chunk, self.reply = self.reply[:size], self.reply[size:]
        return chunk


class ScannerTests(unittest.TestCase):
    TOKEN = "a" * 64
    DATA = b"synthetic harmless media"
    ENV = {"RIWAJ_SCANNER_TOKEN": TOKEN, "RIWAJ_CLAMD_SOCKET": "/private/test-clamd.sock"}

    def request(self, **updates):
        env = {
            "PATH_INFO": "/scan", "REQUEST_METHOD": "POST",
            "HTTP_AUTHORIZATION": "Bearer " + self.TOKEN,
            "CONTENT_TYPE": "application/octet-stream",
            "CONTENT_LENGTH": str(len(self.DATA)),
            "wsgi.input": io.BytesIO(self.DATA),
        }
        env.update(updates)
        statuses = []
        with patch.dict(os.environ, self.ENV, clear=True):
            body = worker.application(env, lambda status, headers: statuses.append((status, dict(headers))))
        self.assertEqual(statuses[0][1]["Cache-Control"], "no-store")
        return statuses[0][0], json.loads(b"".join(body))

    def test_clean_binds_digest_and_stream_protocol(self):
        daemon = FakeDaemon(b"stream: OK\n")
        with patch("worker.socket.socket", return_value=daemon):
            status, payload = self.request()
        self.assertEqual(status, "200 OK")
        self.assertEqual(payload, {"status": "CLEAN", "sha256": hashlib.sha256(self.DATA).hexdigest()})
        self.assertTrue(daemon.closed)
        self.assertEqual(daemon.sent, b"nINSTREAM\n" + len(self.DATA).to_bytes(4, "big") + self.DATA + b"\0\0\0\0")

    def test_detected_and_incomplete_are_distinct(self):
        for reply, expected in [
            (b"stream: Synthetic.Test FOUND\n", "INFECTED"),
            (b"stream: Heuristics.Limits.Exceeded.MaxFileSize FOUND\n", "SCAN_INCOMPLETE"),
        ]:
            with self.subTest(reply=reply), patch("worker.socket.socket", return_value=FakeDaemon(reply)):
                status, payload = self.request()
                self.assertEqual(status, "200 OK")
                self.assertEqual(payload, {"status": expected, "sha256": hashlib.sha256(self.DATA).hexdigest()})

    def test_invalid_daemon_responses_never_clean(self):
        for reply in [b"", b"stream: OK", b"other: OK\n", b"stream: OK\nunexpected\n", b"x" * worker.MAX_REPLY]:
            daemon = FakeDaemon(reply)
            with self.subTest(reply=reply[:30]), patch("worker.socket.socket", return_value=daemon):
                status, payload = self.request()
                self.assertEqual(status, "503 Service Unavailable")
                self.assertNotIn("sha256", payload)
                self.assertTrue(daemon.closed)

    def test_unauthorized_and_invalid_request_never_reaches_daemon(self):
        for updates, want in [
            ({"HTTP_AUTHORIZATION": "Bearer wrong"}, "401 Unauthorized"),
            ({"REQUEST_METHOD": "GET"}, "405 Method Not Allowed"),
            ({"PATH_INFO": "/other"}, "404 Not Found"),
            ({"QUERY_STRING": "unexpected"}, "404 Not Found"),
            ({"CONTENT_LENGTH": ""}, "411 Length Required"),
            ({"CONTENT_LENGTH": str(worker.MAX_BYTES + 1)}, "413 Payload Too Large"),
            ({"HTTP_CONTENT_ENCODING": "gzip"}, "415 Unsupported Media Type"),
        ]:
            with self.subTest(updates=updates), patch("worker.socket.socket") as connect:
                status, _ = self.request(**updates)
                self.assertEqual(status, want)
                connect.assert_not_called()

    def test_short_upload_and_offline_socket_fail_closed(self):
        daemon = FakeDaemon(b"stream: OK\n")
        with patch("worker.socket.socket", return_value=daemon):
            status, _ = self.request(CONTENT_LENGTH=str(len(self.DATA) + 1))
            self.assertEqual(status, "503 Service Unavailable")
            self.assertTrue(daemon.closed)
        with patch("worker.socket.socket", side_effect=OSError):
            status, _ = self.request()
            self.assertEqual(status, "503 Service Unavailable")


if __name__ == "__main__":
    unittest.main()
