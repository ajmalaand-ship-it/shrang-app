#!/usr/bin/python3 -I
"""Publish a verified monthly DB-IP Lite Country/City pair via a single symlink."""
import datetime as dt
import fcntl
import gzip
import hashlib
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile

ROOT = Path('/var/lib/shrang-dbip')
MONTH = dt.datetime.now(dt.timezone.utc).strftime('%Y-%m')
EDITIONS = ('country', 'city')


def log(message):
    print(dt.datetime.now(dt.timezone.utc).isoformat(timespec='seconds'), message, flush=True)


def download(url, target, limit):
    subprocess.run(['/usr/bin/curl', '-q', '--fail', '--silent', '--proto', '=https',
                    '--retry', '3', '--max-time', '300', '--max-filesize', str(limit),
                    '--output', str(target), url], check=True, timeout=1250)


def validate(path, edition, checksum):
    # DB-IP publishes the SHA-1 of the uncompressed MMDB on its HTTPS page.
    digest = hashlib.sha1(usedforsecurity=False)
    with path.open('rb') as data:
        for chunk in iter(lambda: data.read(1024 * 1024), b''):
            digest.update(chunk)
    if digest.hexdigest() != checksum:
        raise ValueError('checksum mismatch')
    result = subprocess.run(['/usr/bin/mmdblookup', '-v', '--file', str(path),
                             '--ip', '8.8.8.8', 'country', 'iso_code'],
                            capture_output=True, text=True, check=True, timeout=15)
    text = result.stdout + result.stderr
    if re.search(r'Type:\s+(\S+)', text)[1] != 'DBIP-' + edition.title() + '-Lite' or '"US" <utf8_string>' not in text:
        raise ValueError('wrong database type or invalid country data')
    build = dt.datetime.fromtimestamp(int(re.search(r'Build epoch:\s+(\d+)', text)[1]), dt.timezone.utc)
    if build.strftime('%Y-%m') != MONTH:
        raise ValueError('unexpected release date')
    log(f'PASS {edition} checksum, lookup and build {build.isoformat()}')


def fetch(work, release, edition):
    page = work / 'download.html'
    download(f'https://db-ip.com/db/download/ip-to-{edition}-lite', page, 2000000)
    url = f'https://download.db-ip.com/free/dbip-{edition}-lite-{MONTH}.mmdb.gz'
    prefix, found, _ = page.read_text().partition(url)
    if not found:
        raise ValueError('monthly release unavailable')
    checksum = re.search(r'SHA1SUM</dt>\s*<dd[^>]*>([a-f0-9]{40})</dd>', prefix[-700:])
    if not checksum:
        raise ValueError('missing published checksum')
    archive = work / 'database.gz'
    download(url, archive, 250000000)
    path = release / (edition + '.mmdb')
    with gzip.open(archive, 'rb') as source, path.open('wb') as output:
        for chunk in iter(lambda: source.read(1024 * 1024), b''):
            if output.tell() + len(chunk) > 500000000:
                raise ValueError('database exceeds size limit')
            output.write(chunk)
    validate(path, edition, checksum[1])
    path.chmod(0o644)


def refresh():
    ROOT.mkdir(mode=0o755, exist_ok=True)
    current = ROOT / 'current'
    previous = current.resolve() if current.is_symlink() else None
    with tempfile.TemporaryDirectory(dir=ROOT, prefix='.stage-') as directory:
        work = Path(directory)
        release = work / 'release'
        release.mkdir()
        for edition in EDITIONS:
            fetch(work, release, edition)
        release.chmod(0o755)
        target = ROOT / (MONTH + '-' + work.name.removeprefix('.stage-'))
        release.rename(target)
        next_link = work / 'next'
        next_link.symlink_to(target.name)
        os.replace(next_link, current)
        log('Published ' + MONTH)
    # Retain the previous pair, and retire only directories created by this updater.
    for item in ROOT.iterdir():
        if item not in (target, previous) and not item.is_symlink() and re.fullmatch(r'\d{4}-\d\d-[a-z0-9_]{8}', item.name):
            if item.is_dir() and {p.name for p in item.iterdir()} == {'country.mmdb', 'city.mmdb'}:
                shutil.rmtree(item)


if __name__ == '__main__':
    os.umask(0o022)
    try:
        with open('/run/shrang-dbip.lock', 'a') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            refresh()
    except Exception as error:
        log('FAILED ' + (str(error) if isinstance(error, ValueError) else type(error).__name__))
        sys.exit(1)
