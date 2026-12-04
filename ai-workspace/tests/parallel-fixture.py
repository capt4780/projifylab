#!/usr/bin/env python3
"""Disposable loopback HTTPS fixture: both requests must arrive before either can succeed."""
import http.server
import json
import ssl
import sys
import threading
from pathlib import Path

barrier = threading.Barrier(2, timeout=5)
class Handler(http.server.BaseHTTPRequestHandler):
    def do_POST(self):
        try:
            length = int(self.headers["Content-Length"])
            assert 0 < length <= 200000
            payload = json.loads(self.rfile.read(length))
            assert self.path == "/review" and self.headers["Authorization"] == "Bearer fixture-only"
            # A sequential client cannot pass this barrier.
            barrier.wait()
            model = payload["model"]
            content = json.dumps({"model":model,"id":"fixture-"+model,"usage":{"total_tokens":2},
                                  "choices":[{"finish_reason":"stop","message":{"content":"{\"pass\":true}"}}]}).encode()
            self.send_response(200)
            self.send_header("Content-Type","application/json")
            self.send_header("Content-Length",str(len(content)))
            self.end_headers()
            self.wfile.write(content)
        except Exception:
            self.send_error(500)
    def log_message(self, *_):
        pass

cert, key, port_file = sys.argv[1:]
server = http.server.ThreadingHTTPServer(("127.0.0.1",0),Handler)
ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
ctx.load_cert_chain(cert,key)
server.socket = ctx.wrap_socket(server.socket,server_side=True)
Path(port_file).write_text(str(server.server_port))
server.serve_forever()
