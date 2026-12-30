#!/usr/bin/env python3
"""TMP-FULL-02 safety helper for the existing media:cleanup-temp command.

Dry-run by default. Metadata only; no symlinks, other filesystems, sessions,
database files, protected worktrees or files used by a process are removed.
The systemd service installs a root-owned copy for the /tmp pass.
"""
import argparse
import fcntl
import fnmatch
import json
import os
from pathlib import Path
import stat
import subprocess
import sys
import time

ROOT = Path('/home/shrang/laravel-app')


def protected(path, root, exclusions):
    relative = path.relative_to(root)
    for part in relative.parts:
        lower = part.lower()
        if (lower.startswith(('sess_', 'php', 'mysql', 'maria', '#sql', 'ibtmp', 'ib_logfile', 'aria_log', 'systemd-private-', '.env'))
                or lower.endswith(('.myd', '.myi', '.ibd', '.frm', '.mad', '.mai'))
                or lower in ('.git', 'lost+found', '.active.lock', '.cleanup.lock', '.cleanup-request')
                or any(word in lower for word in ('credential', 'secret', 'password', 'token', 'api_key', 'private_key', 'id_rsa', 'id_ed25519'))):
            return True
    return any(fnmatch.fnmatch(str(parent), pattern) for parent in [path, *path.parents] for pattern in exclusions)


def exclusions_from_tmpfiles():
    result = ['/tmp/adb.*.log']
    # Keep the OS 10-day rule and all existing worktree exclusions unchanged.
    for file in Path('/etc/tmpfiles.d').glob('*.conf'):
        for line in file.read_text().splitlines():
            fields = line.split()
            if len(fields) > 1 and fields[0] in ('x', 'X'):
                result.append(fields[1])
    return result


def busy_paths(root):
    args = ['/usr/bin/lsof', '-nP', '-Fn', '+D', str(root)]
    # Unprivileged dry runs cannot stat the kernel's debug tracefs alias.
    # Exempt only that verified, unrelated mount from stat, never a deletion scan.
    trace = '/sys/kernel/debug/tracing'
    if os.geteuid() != 0 and root.parts[1:2] == ('home',):
        device = root.stat().st_dev
        root_device = f'{os.major(device)}:{os.minor(device)}'
        for line in Path('/proc/self/mountinfo').read_text().splitlines():
            fields = line.split()
            if fields[4] == trace and fields[2] != root_device and ' - tracefs ' in line:
                args[1:1] = ['-e', trace]
                break
    process = subprocess.run(args, capture_output=True, text=True, timeout=45)
    if process.returncode not in (0, 1) or process.stderr.strip():
        raise RuntimeError('open_file_check_unavailable')
    return {line[1:].removesuffix(' (deleted)') for line in process.stdout.splitlines() if line.startswith('n/')}


def leased(path, root):
    for parent in [path.parent, *path.parent.parents]:
        if parent == root.parent:
            break
        lock = parent / '.active.lock'
        try:
            fd = os.open(lock, os.O_RDONLY | os.O_NOFOLLOW)
        except FileNotFoundError:
            continue
        except OSError:
            return True
        try:
            try:
                fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except OSError:
                return True
        finally:
            os.close(fd)
    return False


def unlink_checked(path, root, original):
    """Walk from an open root fd without following any ancestor symlink."""
    if leased(path, root):
        return False
    fd = os.open(root, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        parts = path.relative_to(root).parts
        for component in parts[:-1]:
            child = os.open(component, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=fd)
            os.close(fd)
            fd = child
        fresh = os.stat(parts[-1], dir_fd=fd, follow_symlinks=False)
        if ((fresh.st_dev, fresh.st_ino, fresh.st_mtime_ns, fresh.st_ctime_ns, fresh.st_size, fresh.st_nlink)
                != (original.st_dev, original.st_ino, original.st_mtime_ns, original.st_ctime_ns, original.st_size, original.st_nlink)):
            return False
        os.unlink(parts[-1], dir_fd=fd)
        return True
    finally:
        os.close(fd)


def cleanup(root, hours, apply=False, candidates=None, now=None, exclusions=()):
    if apply and os.geteuid() != 0:
        raise RuntimeError('deletion_requires_full_process_visibility')
    root = Path(root).absolute()
    if root.is_symlink() or not root.is_dir() or root.resolve() != root:
        raise RuntimeError('unsafe_cleanup_root')
    busy = busy_paths(root)
    cutoff = (time.time() if now is None else now) - hours * 3600
    device = root.stat().st_dev
    paths = []
    if candidates is None:
        for base, directories, files in os.walk(root, followlinks=False):
            base = Path(base)
            if (base / '.git').exists():
                directories[:] = []
                continue
            directories[:] = [name for name in directories if not (base/name).is_symlink()
                              and (base/name).stat().st_dev == device
                              and not protected(base/name, root, exclusions)]
            paths.extend(base/name for name in files)
    else:
        paths = [root / key for key in candidates if not Path(key).is_absolute() and '..' not in Path(key).parts]
    result = {'eligible': 0, 'deleted': 0, 'freed_bytes': 0, 'skipped': 0, 'deleted_keys': []}
    for path in paths:
        try:
            info = path.lstat()
            # mtime is the existing cleanup contract; open files and live leases
            # protect long-running work even when its last write is old.
            if (not stat.S_ISREG(info.st_mode) or info.st_dev != device or info.st_mtime >= cutoff
                    or protected(path, root, exclusions) or path.resolve() != path
                    or any((parent/'.git').exists() for parent in path.parents if parent == root or root in parent.parents)
                    or any(str(path) == entry or str(path).startswith(entry + '/') for entry in busy)
                    or leased(path, root)):
                result['skipped'] += 1
                continue
            check = subprocess.run(['/usr/sbin/fuser', '-s', str(path)],
                                   stdout=subprocess.DEVNULL, stderr=subprocess.PIPE, timeout=5)
            if check.returncode != 1 or check.stderr.strip():
                result['skipped'] += 1
                continue
            result['eligible'] += 1
            if apply and unlink_checked(path, root, info):
                result['deleted'] += 1
                result['freed_bytes'] += info.st_blocks * 512 if info.st_nlink == 1 else 0
                result['deleted_keys'].append(str(path.relative_to(root)))
        except (OSError, subprocess.TimeoutExpired):
            result['skipped'] += 1
    return result


def application_cleanup(apply, scratch=False):
    """Keep SQL/metadata under shrang; deletion gets full root visibility.

    The plan cannot select arbitrary privileged paths: exact scratch roots
    are allowlisted, and all unlink operations still walk no-follow dir fds.
    """
    command = ['/usr/sbin/runuser', '-u', 'shrang', '--', '/opt/cpanel/ea-php83/root/usr/bin/php',
               'artisan', 'media:cleanup-temp']
    process = subprocess.run(command + ['--plan'], cwd=ROOT, capture_output=True, text=True, timeout=180)
    if process.returncode:
        raise RuntimeError('application_cleanup_plan_unavailable')
    plan = json.loads(process.stdout)
    media_root = '/home/shrang/laravel-app/storage/app/media/temp'
    runtime_roots = ['/home/shrang/.tmp/runtime', '/home/shrang/laravel-app/storage/app/runtime-temp']
    if plan.get('root') != media_root or plan.get('runtime_root') not in runtime_roots:
        raise RuntimeError('unexpected_application_cleanup_root')
    if not isinstance(plan.get('keys'), list) or len(plan['keys']) > 100000 or not all(isinstance(key, str) for key in plan['keys']):
        raise RuntimeError('invalid_application_cleanup_plan')
    result = {'eligible': 0, 'deleted': 0, 'freed_bytes': 0, 'skipped': 0}
    if scratch:
        # Do not select uploads, persistent media, or paths outside the application's scratch prefixes.
        plan['keys'] = [key for key in plan['keys'] if key.startswith(('reels/', 'overlays/', 'diagnostics/'))]
    if Path(media_root).is_dir():
        media = cleanup(media_root, max(6, int(plan['hours'])), apply, plan['keys'])
        if apply and media['deleted_keys']:
            reconcile = subprocess.run(command + ['--reconcile'], cwd=ROOT, input=json.dumps(media['deleted_keys']),
                                       capture_output=True, text=True, timeout=180)
            if reconcile.returncode:
                # Files are gone; retain metadata for investigation, never replay
                # generation or hide the number of bytes already freed.
                result['metadata_reconciliation_deferred'] = True
        for key in ['eligible', 'deleted', 'freed_bytes', 'skipped']:
            result[key] += media[key]
    roots = [plan['runtime_root']] if scratch else runtime_roots + ['/home/shrang/.tmp/experiments', '/home/shrang/.cache/pip']
    for root in roots:
        if not Path(root).is_dir():
            continue
        candidates = None
        if scratch:
            candidates = [str(path.relative_to(root)) for path in Path(root).glob('attempt-*/**/*') if path.is_file()]
        part = cleanup(root, 6, apply, candidates)
        for key in ['eligible', 'deleted', 'freed_bytes', 'skipped']:
            result[key] += part[key]
    result.update({'mode': 'APPLY' if apply else 'DRY-RUN', 'scope': 'application'})
    return result


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--root')
    parser.add_argument('--system-tmp', action='store_true')
    parser.add_argument('--application-scratch', action='store_true')
    parser.add_argument('--application', action='store_true')
    parser.add_argument('--files-from-stdin', action='store_true')
    parser.add_argument('--age-hours', type=int, default=6)
    parser.add_argument('--apply', action='store_true')
    args = parser.parse_args()
    if args.application or args.application_scratch:
        if os.geteuid() != 0:
            raise RuntimeError('application_cleanup_requires_full_process_visibility')
        with open('/run/lock/shrang-temp-application-cleanup.lock', 'a') as lock:
            try:
                fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except BlockingIOError:
                if args.application_scratch:
                    raise RuntimeError('scratch_cleanup_busy')
                print(json.dumps({'deleted': 0, 'freed_bytes': 0, 'busy': True}))
                return
            result = application_cleanup(args.apply, args.application_scratch)
            print(json.dumps(result))
            if args.application_scratch and result.get('metadata_reconciliation_deferred'):
                raise RuntimeError('scratch_reconciliation_failed')
        return
    if args.system_tmp:
        if os.geteuid() != 0:
            raise RuntimeError('system_cleanup_requires_root')
        root, hours, exclusions = '/tmp', 24, exclusions_from_tmpfiles()
    else:
        root, hours, exclusions = args.root, max(6, args.age_hours), []
        if not root:
            parser.error('--root is required')
        if not str(Path(root).absolute()).startswith('/home/'):
            raise RuntimeError('application_cleanup_must_be_under_home')
        if Path(root).resolve() != Path(root).absolute():
            raise RuntimeError('application_cleanup_root_must_not_follow_links')
    # /run is root-owned for the system pass. Runtime/media passes lock their
    # own root, and all job workspaces additionally hold .active.lock leases.
    lock_path = '/run/lock/shrang-temp-cleanup.lock' if args.system_tmp else str(Path(root)/'.cleanup.lock')
    with open(lock_path, 'a') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            print(json.dumps({'eligible': 0, 'deleted': 0, 'freed_bytes': 0, 'busy': True}))
            return
        candidates = json.load(sys.stdin) if args.files_from_stdin else None
        result = cleanup(root, hours, args.apply, candidates, exclusions=exclusions)
        if not args.files_from_stdin:
            result.pop('deleted_keys', None)
        result.update({'mode': 'APPLY' if args.apply else 'DRY-RUN', 'scope': 'system-tmp' if args.system_tmp else 'application'})
        print(json.dumps(result))


if __name__ == '__main__':
    try:
        main()
    except (RuntimeError, OSError, ValueError, KeyError, subprocess.TimeoutExpired):
        print(json.dumps({'error': 'cleanup_safety_check_failed', 'deleted': 0}), file=sys.stderr)
        sys.exit(1)
