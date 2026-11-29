"""Browser check using synthetic Studio HTML exported by ClipSharingPrivacyTest.
All requests are intercepted; no production request or share token is created.
"""
import argparse
import json
import mimetypes
import os
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect

parser = argparse.ArgumentParser()
parser.add_argument('fixture', type=Path)
args = parser.parse_args()
root = Path(__file__).resolve().parents[2]
results = []
with sync_playwright() as p:
    for width in [1440, 390]:
        browser = p.chromium.launch(executable_path=os.environ.get('SHRANG_BROWSER_EXECUTABLE', '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell'), headless=True, args=['--no-sandbox', '--no-zygote', '--single-process', '--disable-gpu'])
        context = browser.new_context(viewport={'width': width, 'height': 1000})
        context.add_init_script('window.copiedLinks=[]; Object.defineProperty(navigator,"clipboard",{value:{writeText:async value=>window.copiedLinks.push(value)}});')
        page = context.new_page()
        errors, posts = [], []
        page.on('pageerror', lambda e: errors.append(str(e)))
        share = 'https://privacy.test/s/'+'a'*24
        def route(r):
            request = r.request
            u = urlsplit(request.url)
            if request.method == 'POST':
                assert u.path.endswith('/share-link'), 'Unexpected POST'
                posts.append(request.method)
                if 'application/json' in request.headers.get('accept', ''):
                    r.fulfill(status=200, content_type='application/json', body=json.dumps({'url': share}))
                else:
                    # PHP integration tests verify the redirect; this browser stub checks native POST/open.
                    r.fulfill(status=200, content_type='text/html', body='<main>Player opened</main>')
                return
            if u.path == '/studio-fixture':
                r.fulfill(status=200, content_type='text/html', body=args.fixture.read_text().replace('https://shrang.com', 'https://privacy.test'))
                return
            if u.path.startswith('/s/'):
                r.fulfill(status=200, content_type='text/html', body='<html><head><meta name="robots" content="noindex"></head><body>Shared player</body></html>')
                return
            asset = root/'public'/u.path.lstrip('/')
            if u.path.startswith(('/js/', '/css/')) and asset.is_file():
                r.fulfill(status=200, content_type=mimetypes.guess_type(str(asset))[0], body=asset.read_bytes())
                return
            r.fulfill(status=200, content_type='text/css' if 'fonts' in (u.hostname or '') else 'application/json', body='{}')
        context.route('**/*', route)
        page.goto('https://privacy.test/studio-fixture')
        assert not posts, 'Studio GET must not issue a token request'
        assert page.locator('[name="legal"], [name="visibility"]').count() == 0
        page.get_by_role('button', name='Copy Link', exact=True).click()
        expect(page.get_by_role('button', name='Copied!', exact=True)).to_be_visible()
        assert page.evaluate('window.copiedLinks.length') == 1
        assert page.evaluate('window.copiedLinks[0]') == share
        with page.expect_popup() as popup:
            page.get_by_role('button', name='Open Player', exact=True).click()
        popup.value.wait_for_url('**/share-link', timeout=8000)
        expect(popup.value.locator('main')).to_have_text('Player opened')
        assert len(posts) == 2
        assert not errors, 'Unexpected Studio JavaScript error'
        results.append({'width': width, 'copy_and_open': 'PASS', 'lazy_posts': len(posts), 'js_errors': len(errors)})
        browser.close()
print(json.dumps({'result': 'PASS', 'cases': results, 'real_requests': 0}))
