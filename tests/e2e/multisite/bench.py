"""Local fixtures for a disposable Pollora project. No production settings."""
from pathlib import Path
import base64, http.client, http.server, json, os, secrets, socket, ssl, subprocess, threading, time

HERE = Path(__file__).resolve().parent
HOSTS = ('network.test', 'blue.network.test', 'orange.test')
def configure(root):
    app = root / 'clean'
    key = base64.b64encode(secrets.token_bytes(32)).decode()
    env = f"""APP_NAME=Sample
APP_ENV=testing
APP_KEY=base64:{key}
APP_DEBUG=false
APP_URL=https://network.test
LOG_CHANNEL=single
DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=
DB_SOCKET={root}/ms.sock
DB_DATABASE=pollora_bench
DB_USERNAME=root
DB_PASSWORD=
DATABASE_PREFIX=pf_
MAIL_MAILER=array
QUEUE_CONNECTION=sync
CACHE_STORE=array
SESSION_DRIVER=file
"""
    (app/'.env').write_text(env)
    config = app / 'config/wordpress.php'
    # Keep existing configuration and merge only this disposable lab's overrides.
    # The original stays beside the wrapper so __DIR__ is unchanged, but Laravel
    # does not discover it as a second PHP config file.
    original = config.with_name('wordpress.php.original')
    if original.exists():
        raise RuntimeError('Unexpected pre-existing lab config backup')
    config.rename(original)
    config.write_text("""<?php
declare(strict_types=1);

$config = require __DIR__.'/wordpress.php.original';
if (! is_array($config)) {
    throw new RuntimeException('Expected the skeleton WordPress configuration array');
}
$config['sessions'] = false;
$config['constants'] = array_replace((array) ($config['constants'] ?? []), [
        'MULTISITE' => true,
        'SUBDOMAIN_INSTALL' => true,
        'DOMAIN_CURRENT_SITE' => 'network.test',
        'PATH_CURRENT_SITE' => '/',
        'SITE_ID_CURRENT_SITE' => 1,
        'BLOG_ID_CURRENT_SITE' => 1,
        'WP_HTTP_BLOCK_EXTERNAL' => true,
        'AUTOMATIC_UPDATER_DISABLED' => true,
    ]);
unset($config['constants']['COOKIE_DOMAIN']);
if (getenv('BENCH_HOST_ONLY') === '1') {
    $config['constants']['COOKIE_DOMAIN'] = '';
}

return $config;
""")
    for host in HOSTS:
        slug = host.split('.')[0]
        theme = app/'themes'/slug
        views = theme/'resources/views'
        views.mkdir(parents=True)
        (theme/'style.css').write_text(f'/*\nTheme Name: {slug.title()}\n*/\n')
        (theme/'functions.php').write_text('<?php\npollora_register(\\Pollora\\Modules\\Domain\\Enums\\ModuleType::Theme);\n')
        (theme/'index.php').write_text('<?php\n')
        (views/'index.blade.php').write_text('<h1>'+slug+': {{ get_bloginfo("name") }}</h1>\n')
    subprocess.run(['openssl','req','-newkey','rsa:2048','-nodes','-x509','-days','1','-subj',
                    '/CN=network.test','-keyout','key.pem','-out','cert.pem'],cwd=root,check=True,stderr=subprocess.PIPE)

def launch(root, test, host_only, passwords):
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0))
        port = sock.getsockname()[1]
    class Proxy(http.server.BaseHTTPRequestHandler):
        def log_message(self, *args): pass
        def do_GET(self):
            if (self.headers.get('Host') not in HOSTS or not self.path.startswith('/')
                or (self.command == 'POST' and self.path.split('?', 1)[0] != '/cms/wp-login.php')):
                return self.send_error(400)
            try:
                size = int(self.headers.get('Content-Length', 0))
            except ValueError:
                return self.send_error(400)
            if not 0 <= size <= 500000:
                return self.send_error(400)
            backend = http.client.HTTPConnection('127.0.0.1', port,timeout=25)
            try:
                headers = {k:v for k,v in self.headers.items() if k.lower() not in
                           ('proxy-connection','connection','transfer-encoding')}
                backend.request(self.command,self.path,body=self.rfile.read(size) if size else None,headers=headers)
                response = backend.getresponse()
                data = response.read()
                self.send_response(response.status)
                for k,v in response.getheaders():
                    if k.lower() not in ('date','server','connection','content-length','transfer-encoding'):
                        self.send_header(k,v)
                self.send_header('Content-Length',str(len(data)))
                self.end_headers()
                self.wfile.write(data)
            except (BrokenPipeError, ConnectionResetError): pass
            finally: backend.close()
        do_POST = do_GET
    tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    tls.load_cert_chain(root/'cert.pem',root/'key.pem')
    class Server(http.server.ThreadingHTTPServer):
        request_queue_size = 100
        def get_request(self):
            conn, addr = super().get_request()
            conn.settimeout(15)
            return conn, addr
        def finish_request(self,req,addr):
            try:
                with tls.wrap_socket(req, server_side=True) as secure:
                    self.RequestHandlerClass(secure,addr,self)
            except (ssl.SSLError,TimeoutError,ConnectionResetError): pass
    env = {k:os.environ[k] for k in ('PATH','HOME','TMPDIR','NODE_PATH','CHROME_BIN','PLAYWRIGHT_BROWSERS_PATH') if k in os.environ}
    env['BENCH_HOST_ONLY'] = '1' if host_only else '0'
    php = ['php','-d','sendmail_path=/usr/bin/false','-d','display_errors=0','-d','log_errors=1',
           '-d',f'mysqli.default_socket={root}/ms.sock','-d',f'pdo_mysql.default_socket={root}/ms.sock',
           '-S',f'127.0.0.1:{port}','-t','public',str(HERE/'router.php')]
    with Server(('127.0.0.1',0),Proxy) as proxy, (root/'server.log').open('a') as log:
        server = subprocess.Popen(php,cwd=root/'clean',stdout=log,stderr=log,env=env)
        threading.Thread(target=proxy.serve_forever,daemon=True).start()
        try:
            time.sleep(.45)
            if server.poll() is not None: raise RuntimeError('Cannot start local server')
            subprocess.run(['node',str(test),str(proxy.server_port)],env=env,check=True,timeout=180,
                           input=passwords,text=True)
        finally:
            proxy.shutdown()
            server.terminate()
            server.wait(timeout=8)
