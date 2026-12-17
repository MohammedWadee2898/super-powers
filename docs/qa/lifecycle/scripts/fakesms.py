from http.server import BaseHTTPRequestHandler, HTTPServer
import urllib.parse
class H(BaseHTTPRequestHandler):
    def _do(self):
        n=int(self.headers.get('Content-Length') or 0); body=self.rfile.read(n).decode('utf8','replace') if n else ''
        open('sms_received.log','a').write(self.command+' '+self.path+' '+urllib.parse.unquote(body)+'\n')
        self.send_response(200); self.end_headers(); self.wfile.write(b'OK')
    do_POST=_do; do_GET=_do
    def log_message(self,*a): pass
HTTPServer(('127.0.0.1',9100),H).serve_forever()
