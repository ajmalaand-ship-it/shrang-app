"""Check that the Studio native share adapter passes a File and no URL."""
import argparse
import mimetypes
import os
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect

parser = argparse.ArgumentParser()
parser.add_argument('fixture', type=Path)
args = parser.parse_args()
root = Path(__file__).resolve().parents[2]
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ['SHRANG_BROWSER_EXECUTABLE'],
                                headless=True, args=['--no-sandbox', '--disable-gpu'])
    for width in (390, 1440):
        for supported in (True, False):
            page = browser.new_page(viewport={'width': width, 'height': 1000})
            page.add_init_script(f"""
            window.sent = [];
            Object.defineProperty(navigator, 'canShare', {{value: () => {str(supported).lower()}}});
            Object.defineProperty(navigator, 'share', {{value: async data => {{
                const file = data.files[0];
                window.sent.push({{keys: Object.keys(data), type: file.type, size: file.size}});
            }}}});
            """)
            def respond(route):
                path = urlsplit(route.request.url).path
                asset = root / 'public' / path.lstrip('/')
                if path == '/studio-fixture':
                    route.fulfill(content_type='text/html', body=args.fixture.read_text())
                elif path.startswith(('/js/', '/css/')) and asset.is_file():
                    route.fulfill(content_type=mimetypes.guess_type(str(asset))[0], body=asset.read_bytes())
                elif path.startswith('/storage/'):
                    route.fulfill(content_type='audio/mpeg', body=b'fixture-media')
                else:
                    route.fulfill(body='')
            page.route('**/*', respond)
            page.goto('https://shrang.com/studio-fixture')
            send = page.locator('[data-send-file]')
            if supported:
                expect(send).to_be_visible()
                send.click()
                if page.get_by_role('button', name='File ready. Tap to send').count():
                    send.click()
                page.wait_for_function('window.sent.length === 1')
                assert page.evaluate('window.sent[0]') == {
                    'keys': ['files'], 'type': 'audio/mpeg', 'size': len(b'fixture-media'),
                }
            else:
                expect(send).to_be_hidden()
            page.close()
    browser.close()
print('PASS Studio native file sharing at 390 and 1440 px; unsupported mode hidden')
