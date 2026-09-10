#!/usr/bin/env python3
"""Read existing OS/backup signals; invoke Laravel mail independently of generation workers."""
import datetime
import fcntl
import json
import os
from pathlib import Path
import subprocess
import tempfile
import time
import sys
import signal

ROOT = Path('/home/shrang/laravel-app')
BACKUP = Path('/home/shrang/backups/current/backup.log')
STATUS = Path('/run/shrang-owner-alerts')


def backup_status(path, now):
    try:
        with path.open('rb') as source:
            source.seek(0, 2)
            source.seek(max(0, source.tell() - 65536))
            lines = source.read(65536).decode('utf-8', errors='replace').splitlines()
        for line in reversed(lines):
            if ' [HIGH PRIORITY FAIL] ' in line:
                return 'failed'
            if ' [PASS] ' in line:
                stamp = datetime.datetime.strptime(line[:20], '%Y-%m-%dT%H:%M:%SZ').replace(tzinfo=datetime.timezone.utc).timestamp()
                # Existing six-hour schedule plus one full scheduled interval for missed completion.
                return 'ok' if 0 <= now - stamp <= 12 * 3600 else 'unknown'
    except (OSError, ValueError):
        pass
    return 'unknown'


def succeeds(command):
    try:
        return subprocess.run(command, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=20).returncode == 0
    except (OSError, subprocess.TimeoutExpired):
        return False


def main():
    os.umask(0o077)
    with open('/run/lock/shrang-owner-alerts.lock', 'w') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            return 0
        now = int(time.time())
        state = {'checked_at': now,
                 'worker': succeeds(['/usr/bin/systemctl', 'is-active', '--quiet', 'shrang-worker']),
                 'redis': succeeds(['/usr/bin/systemctl', 'is-active', '--quiet', 'redis']),
                 'backup': backup_status(BACKUP, now),
                 'site': succeeds(['/usr/bin/curl', '-q', '-fsS', '--max-time', '15', '--output', '/dev/null', 'https://shrang.com/login'])}
        STATUS.mkdir(mode=0o750, exist_ok=True)
        import grp
        group = grp.getgrnam('shrang').gr_gid
        os.chown(STATUS, 0, group)
        os.chmod(STATUS, 0o750)
        handle, temporary = tempfile.mkstemp(dir=STATUS)
        try:
            with os.fdopen(handle, 'w') as target:
                json.dump(state, target)
            os.chown(temporary, 0, group)
            os.chmod(temporary, 0o640)
            os.replace(temporary, STATUS / 'status.json')
        finally:
            if os.path.exists(temporary):
                os.unlink(temporary)
        process = subprocess.Popen(['/usr/sbin/runuser', '-u', 'shrang', '--', '/opt/cpanel/ea-php85/root/usr/bin/php',
                                    'artisan', 'owner:monitor'] + (['--report-only'] if '--report-only' in sys.argv else []), cwd=ROOT, start_new_session=True)
        try:
            return process.wait(timeout=120)
        except subprocess.TimeoutExpired:
            os.killpg(process.pid, signal.SIGTERM)
            try:
                process.wait(timeout=5)
            except subprocess.TimeoutExpired:
                os.killpg(process.pid, signal.SIGKILL)
                process.wait()
            print('Owner monitoring exceeded its runtime limit.')
            return 1


if __name__ == '__main__':
    raise SystemExit(main())
