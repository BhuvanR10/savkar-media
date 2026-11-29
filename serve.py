import http.server
import os
import re
import socketserver
import sys
import webbrowser

PORT = 3000
DIRECTORY = os.path.join(os.path.dirname(__file__), 'website')

class RangeRequestHandler(http.server.SimpleHTTPRequestHandler):
    """HTTP Request Handler with full HTTP 206 Partial Content (Range) support and cleanUrls."""
    def __init__(self, *args, **kwargs):
        super().__init__(*args, directory=DIRECTORY, **kwargs)

    def translate_path(self, path):
        translated = super().translate_path(path)
        # Support clean URLs: e.g. /web-clients -> /web-clients.html
        if not os.path.exists(translated) and os.path.exists(translated + '.html'):
            return translated + '.html'
        return translated

    def do_GET(self):
        """Serve a GET request with optional Byte-Range support."""
        path = self.translate_path(self.path)
        if os.path.isdir(path):
            return super().do_GET()

        range_header = self.headers.get('Range')
        if not range_header or not os.path.exists(path):
            return super().do_GET()

        # Handle Range: bytes=start-end
        range_match = re.match(r'bytes=(\d+)-(\d*)', range_header)
        if not range_match:
            return super().do_GET()

        file_size = os.path.getsize(path)
        start = int(range_match.group(1))
        end = int(range_match.group(2)) if range_match.group(2) else file_size - 1

        if start >= file_size:
            self.send_error(416, "Requested Range Not Satisfiable")
            self.send_header('Content-Range', f'bytes */{file_size}')
            self.end_headers()
            return

        end = min(end, file_size - 1)
        length = end - start + 1

        try:
            with open(path, 'rb') as f:
                f.seek(start)
                self.send_response(206)
                self.send_header('Content-Type', self.guess_type(path))
                self.send_header('Content-Range', f'bytes {start}-{end}/{file_size}')
                self.send_header('Content-Length', str(length))
                self.send_header('Accept-Ranges', 'bytes')
                self.send_header('Cache-Control', 'no-cache')
                self.end_headers()

                # Stream requested byte chunk in 64KB blocks
                remaining = length
                chunk_size = 64 * 1024
                while remaining > 0:
                    read_bytes = min(remaining, chunk_size)
                    data = f.read(read_bytes)
                    if not data:
                        break
                    self.wfile.write(data)
                    remaining -= len(data)
        except (ConnectionResetError, BrokenPipeError):
            pass

    def end_headers(self):
        self.send_header('Access-Control-Allow-Origin', '*')
        super().end_headers()

    def log_message(self, format, *args):
        # Clean logging
        sys.stderr.write(f"[{self.log_date_time_string()}] {format % args}\n")

class ThreadedHTTPServer(socketserver.ThreadingMixIn, http.server.HTTPServer):
    daemon_threads = True

def run():
    os.chdir(os.path.dirname(__file__))
    server_address = ('', PORT)
    httpd = ThreadedHTTPServer(server_address, RangeRequestHandler)
    print(f"\n=======================================================")
    print(f"🚀 SAVKAR MEDIA Development Server Running!")
    print(f"🌐 Local URL:  http://localhost:{PORT}/")
    print(f"📁 Serving:    {DIRECTORY}")
    print(f"⚡ Features:   Multithreaded, HTTP Range, Clean URLs")
    print(f"=======================================================\n", flush=True)
    try:
        httpd.serve_forever()
    except KeyboardInterrupt:
        print("\nStopping server...")
        httpd.server_close()

if __name__ == '__main__':
    run()
