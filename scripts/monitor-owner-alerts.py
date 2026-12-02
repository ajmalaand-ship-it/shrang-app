#!/usr/bin/env python3
"""Read existing OS/backup signals; invoke Laravel mail independently of generation workers."""
import datetime
import fcntl
import json
import os
from pathlib import Path
import pwd
import re
import stat
import subprocess
import tempfile
import time
import sys
import signal

ROOT = Path('/home/shrang/laravel-app')
BACKUP = Path('/home/shrang/backups/current/backup.log')
STATUS = Path('/run/shrang-owner-alerts')
DISKS = ('/tmp', '/', '/home/shrang/.tmp', '/home/shrang/.tmp/runtime',
         '/home/shrang/laravel-app/storage/app/runtime-temp', '/home/.agent-tmp',
         '/home/ajmalaand/.tmp', '/home/shelf/.tmp', '/home/personal/.tmp',
         '/home/shrang/.cache/pip', '/home/shrang/.tmp/experiments', '/home/.agent-cache/root/pip',
         '/home/ajmalaand/.cache/pip', '/home/shelf/.cache/pip', '/home/personal/.cache/pip')
WARNING = 80
SCAN_SECONDS = 40
REUSE_SECONDS = 3600
NAME_LIMIT = 120
EMAIL = re.compile(r'[^\s/@]+@[^\s/@]+\.[^\s/@]+')
TOKEN = re.compile(r'[A-Za-z0-9+=]{32,}')


def clean(name):
    """An item name safe to report: one line, bounded, nothing shaped like an address or a token."""
    name = ''.join(char if char.isprintable() else '?' for char in name)
    name = TOKEN.sub('[redacted]', EMAIL.sub('[redacted]', name))
    return name if len(name) <= NAME_LIMIT else name[:NAME_LIMIT - 1] + '…'


def owner(uid):
    try:
        return pwd.getpwuid(uid).pw_name
    except KeyError:
        return str(uid)


def tree_bytes(path, device, deadline, seen):
    """Disk usage below path from metadata only: no file is opened, no link followed, no other filesystem entered."""
    total = 0
    stack = [path]
    while stack:
        if time.monotonic() > deadline:
            return total, False
        try:
            with os.scandir(stack.pop()) as entries:
                for entry in entries:
                    try:
                        info = entry.stat(follow_symlinks=False)
                    except OSError:
                        continue
                    if info.st_dev != device:
                        continue
                    if stat.S_ISDIR(info.st_mode):
                        stack.append(entry.path)
                    elif info.st_nlink > 1:
                        if info.st_ino in seen:
                            continue
                        seen.add(info.st_ino)
                    total += info.st_blocks * 512
        except OSError:
            continue
    return total, True


def largest_items(mount, deadline):
    """The five largest top-level items (and accounts under /home for the main disk): name, size, owner."""
    device = os.lstat(mount).st_dev
    items, seen = [], set()
    for parent in [mount] + ([os.path.join(mount, 'home')] if mount == '/' else []):
        try:
            with os.scandir(parent) as entries:
                entries = sorted(entries, key=lambda entry: entry.name)
        except OSError:
            continue
        for entry in entries:
            try:
                info = entry.stat(follow_symlinks=False)
            except OSError:
                continue
            if info.st_dev != device or (mount == '/' and entry.path == '/home'):
                continue
            size, complete = info.st_blocks * 512, True
            if stat.S_ISDIR(info.st_mode):
                below, complete = tree_bytes(entry.path, device, deadline, seen)
                size += below
            items.append({'path': os.path.join(parent, clean(entry.name)), 'bytes': size, 'owner': owner(info.st_uid)})
            if not complete:
                return sorted(items, key=lambda item: -item['bytes'])[:5], False
    return sorted(items, key=lambda item: -item['bytes'])[:5], True


def disk_states(now, previous=()):
    """Fullness of each disk as df reports it; at the warning level, also its largest items."""
    deadline = time.monotonic() + SCAN_SECONDS
    states = []
    for mount in DISKS:
        try:
            info = os.statvfs(mount)
        except OSError:
            continue
        used = (info.f_blocks - info.f_bfree) * info.f_frsize
        usable = used + info.f_bavail * info.f_frsize
        if usable <= 0:
            continue
        state = {'mount': mount, 'percent': -(-used * 100 // usable), 'used': used, 'size': info.f_blocks * info.f_frsize}
        if state['percent'] >= WARNING:
            earlier = next((disk for disk in previous if isinstance(disk, dict) and disk.get('mount') == mount and 'items' in disk), None)
            if earlier and isinstance(earlier.get('scanned_at'), int) and 0 <= now - earlier['scanned_at'] < REUSE_SECONDS:
                # The main disk takes long to walk; one listing an hour is enough for a six-hour alert.
                state.update({key: earlier.get(key) for key in ('items', 'complete', 'scanned_at')})
            else:
                try:
                    state['items'], state['complete'] = largest_items(mount, deadline)
                    state['scanned_at'] = now
                except OSError:
                    pass
        states.append(state)
    return states


def previous_disks():
    try:
        disks = json.loads((STATUS / 'status.json').read_text()).get('disks', [])
        return disks if isinstance(disks, list) else []
    except (OSError, ValueError, AttributeError):
        return []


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
                 'site': succeeds(['/usr/bin/curl', '-q', '-fsS', '--max-time', '15', '--output', '/dev/null', 'https://shrang.com/login']),
                 'disks': disk_states(now, previous_disks())}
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
