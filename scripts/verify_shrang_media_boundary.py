#!/usr/bin/env python3
"""Isolated Apache boundary checks; inert text only, never PHP/script payloads.
Run with unshare --net and the mandatory Shrang isolated test environment.
"""
import os
import pathlib
import subprocess
import tempfile
import time
import urllib.request
import urllib.error

assert os.environ.get("SHRANG_TEST_ENVIRONMENT") == "isolated"
assert os.environ.get("APP_ENV") == "testing"
assert os.environ.get("DB_CONNECTION") == "sqlite"
assert os.environ.get("DB_DATABASE") == ":memory:"
# The runner must isolate networking; bringing up loopback changes that namespace only.
assert pathlib.Path('/proc/self/ns/net').readlink() != pathlib.Path('/proc/1/ns/net').readlink()
subprocess.run(["ip", "link", "set", "lo", "up"], check=True)
repo = pathlib.Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory(prefix="shrang-media-boundary-") as scratch:
    root = pathlib.Path(scratch)
    root.chmod(0o755)
    public = root / "public"
    (public / "storage/covers").mkdir(parents=True)
    (public / "index.html").write_text("inert front page")
    for suffix in ["jpg", "jpeg", "png", "webp", "mp4", "mov", "webm", "php6", "php", "phtml"]:
        (public / ("storage/covers/harmless." + suffix)).write_text("inert media fixture")
    # Mirror the LIVE GET/HEAD front-controller rewrite: early denial must win.
    (public / ".htaccess").write_text("RewriteEngine On\nRewriteCond %{REQUEST_METHOD} ^(?:GET|HEAD)$\nRewriteRule ^storage/(audio|covers|reels|uploaded-videos)/.+$ /index.html [L]\n")
    modules = ["mpm_prefork", "authz_core", "authz_host", "unixd", "alias", "rewrite"]
    config = 'ServerRoot "/etc/apache2"\n'
    for module in modules:
        config += f'LoadModule {module}_module modules/mod_{module}.so\n'
    config += f"""Listen 127.0.0.1:18914
ServerName localhost
ErrorDocument 403 /cpanel-error-pages/403.shtml
PidFile "{root}/httpd.pid"
ErrorLog "{root}/error.log"
User nobody
Group nobody
DocumentRoot "{public}"
Alias /direct-media "{public}/storage"
<Directory "{public}">
Require all granted
AllowOverride FileInfo
</Directory>
"""
    config += (repo / "ops/apache/shrang-media-security.conf").read_text().replace("/home/shrang/laravel-app/storage/app/public", str(public / "storage"))
    path = root / "httpd.conf"
    path.write_text(config)
    subprocess.run(["httpd", "-t", "-f", str(path)], check=True, capture_output=True)
    server = subprocess.Popen(["httpd", "-f", str(path), "-DFOREGROUND"], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
    def status(url, method="GET"):
        try:
            with opener.open(urllib.request.Request("http://127.0.0.1:18914" + url, method=method), timeout=3) as response:
                return response.status
        except urllib.error.HTTPError as error:
            return error.code
    try:
        for _ in range(30):
            try:
                if status("/index.html") == 200:
                    break
            except OSError:
                time.sleep(0.1)
        checks = 0
        for suffix in ["jpg", "jpeg", "png", "webp", "mp4", "mov", "webm"]:
            for method in ["GET", "HEAD"]:
                assert status("/storage/covers/harmless." + suffix, method) == 200
                checks += 1
        for suffix in ["php", "phtml", "php3", "php4", "php5", "php6", "php7", "php8", "php99", "phar", "cgi"]:
            for method in ["GET", "HEAD", "POST", "PUT", "DELETE", "OPTIONS"]:
                assert status("/storage/covers/harmless." + suffix, method) == 403
                checks += 1
                assert status("/direct-media/covers/harmless." + suffix, method) == 403
                checks += 1
        for method in ["POST", "PUT", "DELETE", "OPTIONS"]:
            assert status("/storage/covers/harmless.jpg", method) == 403
            checks += 1
        assert status("/index.html") == 200
        checks += 1
        print(f"APACHE MEDIA BOUNDARY PASS: {checks} assertions; harmless files only; isolated network namespace.")
    finally:
        server.terminate()
        server.wait(timeout=10)
