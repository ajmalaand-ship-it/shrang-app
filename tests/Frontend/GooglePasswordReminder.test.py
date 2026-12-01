"""Exercise the actual rendered reminder and published JS with all requests intercepted."""
import io
import os
import re
import sys
import wave
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect

try:
    html = Path(sys.argv[1]).read_text()
    match = re.search(r'(<section\b[^>]*data-google-password-reminder\b.*?</section>)', html, re.S)
    assert match, 'Missing rendered PHP reminder fixture'
    card = re.sub(r'action="[^"]+"', 'action="/studio/synthetic/password-reminder/dismiss"', match[1], count=1)
    js = Path('public/js/google-password-reminder.js').read_text()
    assert js == Path('resources/js/google-password-reminder.js').read_text()
    css = Path('public/css/shrang.css').read_text()
    wav = io.BytesIO()
    with wave.open(wav, 'wb') as audio:
        audio.setnchannels(1); audio.setsampwidth(2); audio.setframerate(8000)
        audio.writeframes(b'\0\0' * 8000 * 20)
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=os.environ.get('SHRANG_BROWSER_EXECUTABLE', '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell'), headless=True, args=['--no-sandbox', '--disable-gpu', '--autoplay-policy=no-user-gesture-required'])
        for width in [390, 1440]:
            context = browser.new_context(viewport={'width': width, 'height': 800})
            page = context.new_page()
            errors = []
            page.on('pageerror', lambda e: errors.append(type(e).__name__))
            state = {'attempts': 0, 'dismissed': False}
            def route(r):
                path = urlsplit(r.request.url).path
                if path == '/':
                    fragment = '' if state['dismissed'] else card
                    body = f'<!doctype html><html><head><style>{css}</style></head><body style="padding:16px"><main>{fragment}<audio controls src="/fixture.wav"></audio></main><script>{js}</script></body></html>'
                    r.fulfill(status=200, content_type='text/html', body=body)
                elif path == '/fixture.wav':
                    r.fulfill(status=200, content_type='audio/wav', body=wav.getvalue())
                elif path.endswith('/password-reminder/dismiss'):
                    state['attempts'] += 1
                    if state['attempts'] == 1:
                        r.fulfill(status=503, content_type='application/json', body='{}')
                    else:
                        state['dismissed'] = True
                        r.fulfill(status=200, content_type='application/json', body='{"dismissed":true}')
                else:
                    r.fulfill(status=200, body='')
            context.route('**/*', route)
            page.goto('https://reminder.test/')
            expect(page.locator('[data-google-password-reminder]')).to_have_count(1)
            assert page.locator('[data-google-password-reminder] a').get_attribute('href').endswith('/account#password-settings')
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            page.locator('audio').evaluate('(a) => a.play()')
            page.wait_for_function('document.querySelector("audio").currentTime > 0.1')
            page.screenshot(path=str(Path(sys.argv[2]) / f'password-reminder-{width}.png'))
            before = page.locator('audio').evaluate('(a) => a.currentTime')
            page.get_by_role('button', name='Dismiss', exact=True).click()
            expect(page.locator('[data-password-reminder-error]')).to_be_visible()
            expect(page.get_by_role('button', name='Dismiss', exact=True)).to_be_enabled()
            page.get_by_role('button', name='Dismiss', exact=True).click()
            expect(page.locator('[data-google-password-reminder]')).to_have_count(0)
            page.wait_for_function('(t) => !document.querySelector("audio").paused && document.querySelector("audio").currentTime > t', arg=before)
            page.reload()
            expect(page.locator('[data-google-password-reminder]')).to_have_count(0)
            assert not errors
            print(f'PASS {width}: optional password reminder; existing setup link; dismiss failure/retry; no playback interruption or reload recurrence; zero JS exceptions')
            context.close()
        browser.close()
except Exception as e:
    print('FAIL password reminder browser: ' + type(e).__name__)
    raise SystemExit(1)
