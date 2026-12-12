"""Run after the private HTTP suite. Read only synthetic outbox fixtures."""
import json
from pathlib import Path
import socket
import ssl
from concurrent.futures import ThreadPoolExecutor
import unittest

import local
from smtp_delivery import deliver


def receive(listener, context, response):
    with listener:
        listener.settimeout(6)
        conn, _ = listener.accept()
        conn.settimeout(5)
        with context.wrap_socket(conn, server_side=True) as tls, tls.makefile('rb') as source:
            tls.sendall(b'220 localhost\r\n')
            for verb in (b'ehlo ', b'mail from:', b'rcpt to:', b'data'):
                if not source.readline(1024).lower().startswith(verb):
                    raise ValueError('Invalid SMTP command')
                if verb == b'rcpt to:' and response != 250:
                    tls.sendall(str(response).encode() + b' refused\r\n')
                    return b''
                tls.sendall(b'354 begin\r\n' if verb == b'data' else b'250 ok\r\n')
            body = bytearray()
            while len(body) < 8192:
                line = source.readline(1024)
                if line == b'.\r\n':
                    tls.sendall(b'250 local only\r\n')
                    return bytes(body)
                if not line:
                    break
                body.extend(line)
            raise ValueError('Missing DATA terminator')


class DeliveryTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        result = local.docker(['exec','-i',local.PHP,'php','dev-only/runtime/support.php'],
                              input='{"op":"messages"}', capture_output=True, text=True)
        cls.letters = {v['type']:v for v in map(json.loads, json.loads(result.stdout))}

    def exchange(self, kind, code):
        context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        context.load_cert_chain(local.RUN/'tls.crt',local.RUN/'tls.key')
        letter = self.letters[kind]
        with socket.socket() as listener, ThreadPoolExecutor(1) as pool:
            listener.bind(('127.0.0.1',0))
            listener.listen(1)
            job = pool.submit(receive,listener,context,code)
            status = deliver(letter,listener.getsockname()[1],local.RUN/'tls.crt')
            self.assertEqual(job.result(), letter['message'].encode() if code == 250 else b'')
            return status

    def test_customer(self):
        self.assertEqual(self.exchange('customer_confirmation',250),'simulated')

    def test_staff(self):
        self.assertEqual(self.exchange('staff_alert',250),'simulated')

    def test_transient(self):
        self.assertEqual(self.exchange('staff_alert',451),'retry')

    def test_permanent(self):
        self.assertEqual(self.exchange('staff_alert',550),'rejected')

    def test_address_guard(self):
        with self.assertRaises(ValueError):
            deliver(dict(self.letters['staff_alert'],recipient='staff@example.com'),0,None)


if __name__ == '__main__':
    unittest.main()
