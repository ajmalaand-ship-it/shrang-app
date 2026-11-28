"""Mock-only browser check. First render fixtures with SHRANG_BROWSER_EVIDENCE_DIR set."""
import json, mimetypes, os
from pathlib import Path
from urllib.parse import urlparse
from playwright.sync_api import sync_playwright, expect

ROOT = Path(__file__).resolve().parents[2]
EVIDENCE = Path(os.environ['SHRANG_BROWSER_EVIDENCE_DIR'])
BROWSER = os.environ.get('SHRANG_BROWSER_EXECUTABLE') or '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell'
results = []
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=BROWSER, headless=True,
        args=['--no-sandbox', '--no-zygote', '--single-process', '--disable-gpu'])
    page = browser.new_page()
    errors = []
    page.on('pageerror', lambda e: errors.append(str(e)))
    for name in ['create-en', 'studio-synthetic']:
        fixture = (EVIDENCE / (name + '.html')).read_text()
        for width in [1440, 390, 320]:
            page.set_viewport_size({'width':width,'height':1000})
            errors.clear()
            page.unroute('**/*')
            def route(r):
                path = urlparse(r.request.url).path
                if r.request.is_navigation_request():
                    r.fulfill(body=fixture, content_type='text/html'); return
                asset = ROOT / 'public' / path.lstrip('/')
                if path.startswith(('/css/', '/js/')) and asset.is_file():
                    r.fulfill(body=asset.read_bytes(), content_type=mimetypes.guess_type(asset.name)[0] or 'application/octet-stream'); return
                r.fulfill(status=204, body='')
            page.route('**/*', route)
            page.goto('https://pashto.test/' + name)
            page.wait_for_load_state('load')
            if name == 'create-en':
                page.locator('[data-mode="song"]').click()
                select=page.locator('#song-language')
                trigger=page.locator('#'+select.get_attribute('data-shrang-trigger'))
                trigger.click()
                index=select.evaluate("el=>Array.from(el.options).findIndex(o=>o.value==='ps')")
                page.locator('#'+trigger.get_attribute('aria-controls')).get_by_role('option').nth(index).click()
            if name == 'studio-synthetic':
                page.locator('#studio-audio-regenerate .sh-card__header').click()
            panel = page.locator('[data-pashto-preparation]')
            original = panel.locator('xpath=ancestor::form').locator('[name="lyrics"]')
            singing = panel.locator('[name="singing_version"]')
            mode = panel.locator('[name="pronunciation_mode"]')
            status = panel.locator('[data-preparation-status]')
            button = panel.locator('[data-prepare]')
            replace = panel.locator('[data-replace-draft]')
            source = 'مينه\nزړه'
            draft = 'مِينه\nزړه'
            original.fill(source)
            # Every transport is mocked locally. No provider, app or database request occurs.
            page.evaluate("""() => { window.prepCalls=0; window.fetch=async()=>{prepCalls++;return {ok:true,json:async()=>({singing_version:'مِينه\\nزړه'})}}; }""")
            if singing.input_value():
                replace.check()
            button.click()
            expect(status).to_contain_text('Prepared.')
            assert singing.input_value() == draft and original.input_value() == source
            assert mode.input_value() == 'automatic' and page.evaluate('prepCalls') == 1
            manual = 'مَينه\nزړه'
            singing.fill(manual)
            assert mode.input_value() == 'manual'
            button.click()
            assert page.evaluate('prepCalls') == 1 and singing.input_value() == manual
            expect(status).to_contain_text('enable Replace')
            replace.check()
            page.evaluate("""() => { window.fetch=()=>{prepCalls++;return new Promise(resolve=>window.resolvePrep=resolve)}; }""")
            button.click()
            expect(button).to_be_disabled()
            singing.fill('مينه\nزَړه')
            page.evaluate("resolvePrep({ok:true,json:async()=>({singing_version:'مِينه\\nزړه'})})")
            expect(button).to_be_enabled()
            assert singing.input_value() == 'مينه\nزَړه' and mode.input_value() == 'manual'
            expect(status).to_contain_text('Your edits were kept')
            replace.check()
            page.evaluate("window.fetch=async()=>({ok:false})")
            button.click()
            expect(status).to_contain_text('Preparation unavailable')
            assert singing.input_value() == 'مينه\nزَړه'
            page.evaluate("window.fetch=async()=>({ok:true,json:async()=>({singing_version:'مِينه\\nزړه'})})")
            button.click()
            expect(status).to_contain_text('Prepared.')
            original.fill('مينه\nزړه بل')
            prevented = panel.evaluate("""el => {const f=el.closest('form');const e=new Event('submit',{bubbles:true,cancelable:true});f.dispatchEvent(e);return e.defaultPrevented;}""")
            assert prevented
            expect(status).to_contain_text('Prepare and review')
            assert panel.locator('textarea').get_attribute('dir') == 'rtl'
            box = panel.bounding_box()
            assert box['x'] >= -1 and box['x'] + box['width'] <= width + 1
            assert not errors, errors
            for control in [singing, button, panel.locator('[data-replace-label]')]:
                rect = control.bounding_box()
                assert rect and rect['x'] >= -1 and rect['x']+rect['width'] <= width+1
            page.screenshot(path=str(EVIDENCE / f'{name}-{width}.png'), full_page=True)
            candidate_width=page.evaluate('document.documentElement.scrollWidth')
            baseline_width=width
            if candidate_width > width+1:
                assert name=='studio-synthetic'
                fixture=(EVIDENCE/'studio-baseline.html').read_text()
                page.goto('https://pashto.test/studio-baseline')
                baseline_width=page.evaluate('document.documentElement.scrollWidth')
                assert candidate_width <= baseline_width, 'New horizontal overflow regression'
                fixture=(EVIDENCE/(name+'.html')).read_text()
            results.append({'page': name, 'width': width, 'passed': True,
                'checks': ['review', 'manual preservation', 'explicit replacement', 'busy duplicate prevention', 'inflight edits', 'failure', 'stale submit', 'RTL', 'new controls fit viewport', 'no JS errors'], 'page_scroll_width': candidate_width, 'baseline_scroll_width': baseline_width})
    browser.close()
(EVIDENCE / 'browser-results.json').write_text(json.dumps(results, indent=2))
print(json.dumps({'layouts': len(results), 'result': 'PASS', 'provider_calls': 0}))
