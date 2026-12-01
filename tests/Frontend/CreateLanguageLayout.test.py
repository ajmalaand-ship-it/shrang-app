"""All requests intercepted; use actual PHP Create HTML, published CSS and existing wizard JS."""
import json
import mimetypes
import os
import re
import sys
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect

try:
    html = Path(sys.argv[1]).read_text()
    public = Path('public').resolve()
    output = Path(sys.argv[2])
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=os.environ.get('SHRANG_BROWSER_EXECUTABLE', '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell'), headless=True, args=['--no-sandbox', '--disable-gpu'])
        for width in [390, 1440]:
            for direction in ['ltr', 'rtl']:
                context = browser.new_context(viewport={'width': width, 'height': 1000})
                page = context.new_page()
                errors = []
                page.on('pageerror', lambda e: errors.append(type(e).__name__))
                def route(r):
                    path = urlsplit(r.request.url).path
                    if r.request.method == 'POST':
                        r.fulfill(status=200, content_type='application/json', body='{}'); return
                    if path == '/create':
                        body = html
                        for origin in ['https://shrang.com', 'http://shrang.com', 'http://localhost', 'https://localhost']:
                            body = body.replace(origin, 'https://language.test')
                        body = re.sub(r'(<html\b[^>]*\bdir=")[^"]*(")', lambda m: m[1]+direction+m[2], body, count=1)
                        r.fulfill(status=200, content_type='text/html', body=body); return
                    asset = (public / path.lstrip('/')).resolve()
                    if asset.is_relative_to(public) and asset.is_file():
                        r.fulfill(status=200, content_type=mimetypes.guess_type(str(asset))[0] or 'application/octet-stream', body=asset.read_bytes())
                    else:
                        r.fulfill(status=200, content_type='text/css' if 'fonts' in r.request.url or '.css' in path else 'text/plain', body='')
                context.route('**/*', route)
                page.goto('https://language.test/create')
                expect(page.locator('#create-v2')).to_be_visible()
                page.wait_for_function('document.querySelector("#create-v2").dataset.initialized === "1" || document.querySelector("#create-v2-step-count").textContent.includes("Step 1")')
                measurements = page.evaluate('''() => [...document.querySelectorAll('.create-v2__language-row')].map(row => {
                    const hidden = row.hidden; row.dataset.layoutWasHidden = String(hidden); row.hidden = false;
                    const native = row.querySelector('.create-v2__language-native');
                    const english = row.querySelector('.create-v2__language-english');
                    const textRect = node => { const range = document.createRange(); range.selectNodeContents(node); return range.getBoundingClientRect(); };
                    const n = textRect(native), e = textRect(english), c = row.querySelector('.create-v2__check').getBoundingClientRect(), r = row.getBoundingClientRect();
                    return {code:row.querySelector('input').value, rowDir:getComputedStyle(row).direction, nameDir:getComputedStyle(native).direction, auto:native.getAttribute('dir'), left:n.left-r.left, padding:parseFloat(getComputedStyle(row).paddingLeft), nativeRight:n.right, englishLeft:e.left, englishRight:e.right, checkLeft:c.left, checkGap:r.right-c.right};
                })''')
                assert len(measurements) == 13
                for item in measurements:
                    assert item['rowDir'] == 'ltr' and item['auto'] == 'auto', item['code']
                    assert abs(item['left']-item['padding']) < 2, item['code']
                    assert item['nativeRight'] < item['englishLeft'] < item['englishRight'] < item['checkLeft'], item['code']
                    assert abs(item['checkGap']-item['padding']) < 2, item['code']
                    assert item['nameDir'] == ('rtl' if item['code'] in ['ar','fa_af','fa_ir','ur','ps'] else 'ltr'), item['code']
                page.evaluate("document.querySelectorAll('.create-v2__language-row').forEach(row => row.hidden = row.dataset.layoutWasHidden === 'true')")
                assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
                page.screenshot(path=str(output / f'create-language-{width}-{direction}.png'), full_page=True)
                languages = json.loads(page.locator('#create-v2').get_attribute('data-languages'))
                for code in ['ar', 'fa_af', 'fa_ir', 'ur', 'ps']:
                    page.locator('#create-v2-language-search').fill(languages[code]['english'])
                    row = page.locator(f'.create-v2__language-row:has(input[value="{code}"])')
                    if row.locator('input').is_checked(): page.locator('#create-v2-next').click()
                    else: row.click()
                    expect(page.locator('#create-v2-wizard > [data-step="2"]')).to_be_visible()
                    expect(page.locator('#create-v2-selected-language')).to_have_attribute('data-language', code)
                    page.locator('[data-step-target="1"]').click()
                    page.locator('#create-v2-language-search').fill('')
                assert not errors
                print(f'PASS {width}/{direction}: all 13 language rows native-left/English/check-right; native RTL retained; Arabic/Dari/Farsi/Urdu/Pashto search and selection; no overflow/JS exceptions')
                context.close()
        browser.close()
except Exception as e:
    print('FAIL Create language layout: '+type(e).__name__+((': '+str(e)) if isinstance(e, AssertionError) else ''))
    raise SystemExit(1)
