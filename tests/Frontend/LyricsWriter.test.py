"""Free writer browser checks; all requests intercepted, no Gemini access."""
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
errors, results = [], []
text = 'The morning brings a gentle light\nOur hearts are singing through the night\nThe river carries dreams along\nAnd every breeze becomes our song'
with sync_playwright() as p:
    executable = os.environ.get('SHRANG_BROWSER_EXECUTABLE', '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell')
    for width in [390, 1440]:
        browser = p.chromium.launch(executable_path=executable, headless=True, args=['--no-sandbox', '--no-zygote', '--single-process', '--disable-gpu'])
        context = browser.new_context(viewport={'width': width, 'height': 940})
        page = context.new_page()
        page.on('pageerror', lambda error: errors.append(str(error)))
        pending, requests, submissions = [], [], []
        def route(r):
            path = urlsplit(r.request.url).path
            if r.request.method == 'POST':
                if path == '/create/lyrics':
                    requests.append(json.loads(r.request.post_data or '{}'))
                    assert 'X-CSRF-TOKEN'.lower() in r.request.headers
                    pending.append(r)
                    return
                if path == '/create/product-event':
                    data = json.loads(r.request.post_data or '{}')
                    assert 'topic' not in data and 'lyrics' not in data
                    r.fulfill(status=200, content_type='application/json', body='{}')
                    return
                if path in ['/create/song', '/create/bed'] or 'generateContent' in path:
                    submissions.append(path)
                    raise AssertionError('Unexpected submission or provider request: '+path)
                r.fulfill(status=200, content_type='application/json', body='{}')
                return
            if path == '/create':
                r.fulfill(status=200, content_type='text/html', body=args.fixture.read_text().replace('https://shrang.com', 'https://writer.test'))
                return
            asset = root / 'public' / path.lstrip('/')
            if path == '/js/create-language-detector.js': asset = root / 'resources/js/create-language-detector.js'
            if path == '/css/shrang.css': asset = root / 'resources/css/shrang.css'
            r.fulfill(status=200, content_type=mimetypes.guess_type(str(asset))[0] or 'text/plain', body=asset.read_bytes() if asset.is_file() else b'')
        page.route('**/*', route)
        page.goto('https://writer.test/create')
        page.locator('#create-v2-next').click()
        page.locator('[data-choice=have]').click()
        expect(page.locator('#create-v2-writer')).to_be_hidden()
        page.locator('[data-change-choice]').click()
        page.locator('[data-choice=write]').click()
        expect(page.locator('#create-v2-next')).to_have_accessible_name('Continue')
        expect(page.locator('[data-writer-length="60"]')).to_have_attribute('aria-pressed', 'true')
        page.locator('#create-v2-next').click()
        expect(page.locator('#create-v2-writer-error')).to_be_visible()
        assert not requests
        # Native maxlength must not consume pronunciation marks; both counters use server ranges.
        topic = page.locator('#create-v2-topic')
        assert topic.get_attribute('maxlength') is None
        topic.fill('بَ' * 1000)
        expect(page.locator('#create-v2-topic-count')).to_have_text('1000')
        page.reload()
        expect(page.locator('[data-step="2"]')).to_be_visible()
        expect(topic).to_have_value('بَ' * 1000)
        expect(page.locator('#create-v2-topic-count')).to_have_text('1000')
        topic.fill('بَ' * 1001)
        page.locator('#create-v2-next').click()
        expect(page.locator('#create-v2-writer-error')).to_be_visible()
        assert not requests
        page.locator('[data-change-choice]').click()
        page.locator('[data-choice=have]').click()
        lyrics = page.locator('#create-v2-lyrics')
        assert lyrics.get_attribute('maxlength') is None
        lyrics.fill('بَ' * 3000)
        expect(page.locator('#create-v2-lyrics-count')).to_have_text('3000')
        page.reload()
        expect(page.locator('[data-step="2"]')).to_be_visible()
        expect(lyrics).to_have_value('بَ' * 3000)
        expect(page.locator('#create-v2-lyrics-count')).to_have_text('3000')
        lyrics.fill('بَ' * 3001)
        page.locator('#create-v2-next').click()
        expect(page.locator('#create-v2-lyrics-error')).to_be_visible()
        expect(page.locator('#create-v2-lyrics-error')).to_contain_text('too long')
        lyrics.fill('')
        page.locator('[data-change-choice]').click()
        page.locator('[data-choice=write]').click()
        page.locator('#create-v2-topic').fill('A synthetic sunrise song')
        page.locator('[data-writer-length="180"]').click()
        assert page.locator('[name="song_length"]:checked').input_value() == '180'
        page.reload()
        expect(page.locator('[data-step="2"]')).to_be_visible()
        expect(page.locator('#create-v2-writer')).to_be_visible()
        expect(page.locator('#create-v2-topic')).to_have_value('A synthetic sunrise song')
        expect(page.locator('[data-writer-length="180"]')).to_have_attribute('aria-pressed', 'true')
        page.locator('#create-v2-next').click()
        expect(page.locator('#create-v2-next')).to_be_disabled()
        expect(page.locator('[data-writing-text]')).to_have_text('Writing your lyrics…')
        expect(page.locator('[data-writing-spinner]')).to_be_visible()
        assert len(requests) == 1 and requests[-1]['song_length'] == 180 and requests[-1]['language'] == 'en'
        assert page.locator('#create-v2').get_attribute('data-lyrics-timeouts') == '{"30":30,"60":45,"180":56}'
        # Virtual time proves the old 30-second client cutoff is gone.
        page.clock.install()
        page.clock.fast_forward(55000)
        expect(page.locator('#create-v2-next')).to_be_disabled()
        expect(page.locator('#create-v2-writer-error')).to_be_hidden()
        page.screenshot(path=str(args.fixture.parent / f'lyrics-writing-{width}.png'), full_page=True)
        assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth')
        assert not any('credit' in key for key in requests[-1])
        pending.pop(0).fulfill(status=200, content_type='application/json', body=json.dumps({'lyrics': text}))
        expect(page.locator('#create-v2-lyrics')).to_have_value(text)
        page.clock.resume()
        expect(page.locator('#create-v2-written')).to_be_visible()
        expect(page.locator('#create-v2-write')).to_have_text('Write again')
        page.locator('#create-v2-lyrics').fill(text + '\nA freely edited line')
        page.reload()
        expect(page.locator('[data-step="2"]')).to_be_visible()
        expect(page.locator('#create-v2-lyrics')).to_have_value(text + '\nA freely edited line')
        expect(page.locator('#create-v2-written')).to_be_visible()
        # Failure preserves editable lyrics; Change preserves both paths.
        page.locator('#create-v2-write').click()
        pending.pop(0).fulfill(status=429, content_type='application/json', body=json.dumps({'message': 'Private diagnostic must not be rendered'}))
        expect(page.locator('#create-v2-writer-error')).to_be_visible()
        expect(page.locator('#create-v2-writer-error')).not_to_contain_text('Private diagnostic')
        expect(page.locator('#create-v2-lyrics')).to_have_value(text + '\nA freely edited line')
        page.locator('[data-change-choice]').click()
        page.locator('[data-choice=have]').click()
        expect(page.locator('#create-v2-writer')).to_be_hidden()
        expect(page.locator('#create-v2-lyrics')).to_be_visible()
        page.locator('[data-change-choice]').click()
        page.locator('[data-choice=write]').click()
        expect(page.locator('#create-v2-writer')).to_be_visible()
        # A delayed response must not overwrite manual edits made while it was in flight.
        page.locator('#create-v2-write').click()
        expect(page.locator('#writer-progress')).to_be_visible()
        # Simulate an external edit while the dialog makes the background inert.
        page.locator('#create-v2-lyrics').evaluate('(el, text) => el.value = text', 'These are the words I am editing\nPlease keep my new words intact')
        pending.pop(0).fulfill(status=200, content_type='application/json', body=json.dumps({'lyrics': text}))
        expect(page.locator('#create-v2-writer-error')).to_be_visible()
        assert 'keep my new words' in page.locator('#create-v2-lyrics').input_value()
        page.locator('#create-v2-write').click()
        pending.pop(0).abort()
        expect(page.locator('#create-v2-writer-error')).to_be_visible()
        expect(page.locator('#create-v2-write')).to_be_enabled()
        # The browser permits the full 56-second server budget plus 20 seconds of margin.
        page.locator('#create-v2-write').click()
        page.clock.fast_forward(75000)
        expect(page.locator('#create-v2-write')).to_be_disabled()
        page.clock.fast_forward(2000)
        expect(page.locator('#create-v2-writer-error')).to_be_visible()
        expect(page.locator('#create-v2-write')).to_be_enabled()
        assert 'keep my new words' in page.locator('#create-v2-lyrics').input_value()
        expect(page.locator('#writer-progress')).to_be_hidden()
        expect(page.locator('#create-v2-writer-error button')).to_have_text('Try again')
        expect(page.locator('#create-v2-writer-error')).to_contain_text('longer than expected')
        pending.pop(0).abort()  # Release the interception after the browser's timed abort.
        page.clock.resume()
        # Length control and writer pills synchronize both ways.
        page.locator('#create-v2-next').click()
        page.locator('#create-v2-next').click()
        page.locator('.create-v2__voice-card:has([value="no_preference"])').click()
        page.locator('.create-v2__option-card:has([value="30"])').click()
        page.locator('[data-step-target="2"]').click()
        expect(page.locator('[data-writer-length="30"]')).to_have_attribute('aria-pressed', 'true')
        # Every canonical language uses its existing default on a fresh draft.
        for code in ['ps', 'en', 'fa_af', 'fa_ir', 'ur', 'ar', 'hi', 'de', 'es', 'fr', 'pt', 'ja', 'ko']:
            page.evaluate('sessionStorage.clear()')
            page.reload()
            row = page.locator(f'.create-v2__language-row:has([value="{code}"])')
            if code == 'en': page.locator('#create-v2-next').click()
            else: row.click()
            page.locator('[data-choice=write]').click()
            expect(page.locator(f'[data-writer-length="{30 if code == "ps" else 60}"]')).to_have_attribute('aria-pressed','true')
            if code == 'ps':
                page.locator('#create-v2-topic').fill('یوه ښکلې سندره د پسرلي په اړه')
                assert page.locator('#create-v2-topic').evaluate('(el)=>getComputedStyle(el).fontFamily').find('Vazirmatn') >= 0
        page.locator('#create-v2-topic').fill('A synthetic topic')
        expect(page.locator('#create-v2-writer')).to_be_visible()
        expect(page.locator('.create-v2__lyrics-tabs')).to_have_count(0)
        page.screenshot(path=str(args.fixture.parent / f'lyrics-writer-{width}.png'), full_page=True)
        assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth')
        assert not submissions
        results.append({'width': width, 'requests': len(requests), 'canonical_defaults': 13, 'passed': True})
        browser.close()
assert not errors, errors
(args.fixture.parent / 'lyrics-browser-result.json').write_text(json.dumps({'results': results, 'js_errors': errors}, indent=2))
print(json.dumps({'results': results, 'js_errors': errors}))
