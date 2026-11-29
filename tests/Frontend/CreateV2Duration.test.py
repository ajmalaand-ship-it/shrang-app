"""Run against the synthetic HTML exported by CreateV2Test, never against LIVE.

SHRANG_DURATION_BROWSER_FIXTURE=/private/path/create-v2.html php vendor/bin/phpunit ...
python3 tests/Frontend/CreateV2Duration.test.py /private/path/create-v2.html
"""
import argparse
import json
import mimetypes
import os
from pathlib import Path
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright, expect

parser = argparse.ArgumentParser()
parser.add_argument('fixture', type=Path)
parser.add_argument('--js', type=Path, help='Optional previous module for regression reproduction')
args = parser.parse_args()
root = Path(__file__).resolve().parents[2]
submissions, errors = [], []
with sync_playwright() as p:
    executable = os.environ.get('SHRANG_BROWSER_EXECUTABLE', '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell')
    for width in [1440, 390]:
        browser = p.chromium.launch(executable_path=executable, headless=True, args=['--no-sandbox', '--no-zygote', '--single-process', '--disable-gpu'])
        context = browser.new_context(viewport={'width': width, 'height': 1000})
        page = context.new_page()
        page.on('pageerror', lambda e: errors.append(str(e)))
        def route(r):
            u = urlsplit(r.request.url)
            if r.request.method == 'POST':
                if u.path == '/create/song':
                    submissions.append(parse_qs(r.request.post_data or '').get('pashto_mode'))
                r.fulfill(status=200, content_type='application/json', body='{}')
                return
            if u.path in ['/create', '/create-old-30']:
                fixture = args.fixture if u.path == '/create' else Path(str(args.fixture)+'.old-30.html')
                r.fulfill(status=200, content_type='text/html', body=fixture.read_bytes())
                return
            asset = root / 'public' / u.path.lstrip('/')
            if u.path == '/js/create-language-detector.js' and args.js:
                asset = args.js
            if u.path.startswith(('/css/', '/js/', '/build/')) and asset.is_file():
                r.fulfill(status=200, content_type=mimetypes.guess_type(str(asset))[0] or 'application/octet-stream', body=asset.read_bytes())
                return
            r.fulfill(status=200, content_type='text/css' if 'fonts' in (u.hostname or '') else 'text/plain', body='')
        page.route('**/*', route)
        page.goto('http://duration.test/create')
        short = page.locator('[name="pashto_mode"][value="dev_clip_30"]')
        long = page.locator('[name="pashto_mode"][value="dev_pro_60"]')
        expect(page.locator('#create-v2-pashto')).to_have_count(1)
        expect(page.locator('[name="pashto_mode"]')).to_have_count(2)
        expect(short).to_be_checked()
        long.check()
        assert page.locator('#create-v2-song-form').evaluate('(f)=>new FormData(f).getAll("pashto_mode")') == ['dev_pro_60']
        # Language/mismatch actions preserve the choice without changing their policy.
        page.locator('#create-v2-lyrics').fill('ټ ټ ټ')
        page.locator('[name="language"][value="en"]').check()
        page.locator('#create-v2-switch').click()
        expect(long).to_be_checked()
        page.locator('[name="language"][value="en"]').check()
        page.locator('#create-v2-continue').click()
        page.locator('[name="language"][value="ps"]').check()
        expect(long).to_be_checked()
        page.reload()
        expect(long).to_be_checked()  # Regression: previously reverted to 30 on a fresh render.
        # Flashed input from validation takes precedence over tab memory.
        page.goto('http://duration.test/create-old-30')
        expect(short).to_be_checked()
        page.goto('http://duration.test/create')
        expect(long).to_be_checked()
        # A mismatch-blocked submission must retain the duration for another attempt.
        page.locator('#create-v2-lyrics').fill('ټ ټ ټ')
        page.locator('[name="language"][value="en"]').check()
        page.locator('[name="legal"]').check()
        before = len(submissions)
        page.locator('#create-v2-song-form button[type="submit"]').click()
        assert len(submissions) == before
        page.reload()
        expect(long).to_be_checked()
        page.locator('#create-v2-lyrics').fill('ټ ټ ټ')
        page.locator('[name="legal"]').check()
        page.locator('#create-v2-song-form button[type="submit"]').click()
        page.wait_for_url('**/create/song')
        assert submissions[-1] == ['dev_pro_60']
        page.goto('http://duration.test/create')
        expect(short).to_be_checked()  # A new song retains the protected 30s default.
        context.close()
        browser.close()
assert not errors, 'Unexpected browser JavaScript error'
print(json.dumps({'result': 'PASS', 'widths': [1440, 390], 'submitted_modes': submissions, 'js_errors': len(errors), 'real_provider_requests': 0}))
