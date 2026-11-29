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
submissions, errors, events, submitted_languages = [], [], [], []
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
                    values = parse_qs(r.request.post_data or '')
                    submissions.append(values.get('song_length'))
                    submitted_languages.append(values.get('language'))
                if u.path == '/create/product-event':
                    events.append(json.loads(r.request.post_data or '{}'))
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
        script_cases = 0
        # Exercise the shared script cases through the visible language cards.
        for case in json.loads((root / 'tests/Fixtures/lyrics-script-cases.json').read_text()):
            choice = page.locator(f'[name="language"][value="{case["selected"]}"]')
            if not choice.count():
                continue
            script_cases += 1
            choice.check()
            if case['selected'] in ['de', 'es', 'fr', 'pt', 'ja', 'ko']:
                assert page.locator('#create-v2-style option').evaluate_all('(nodes)=>nodes.map(n=>n.value)') == ['pop', 'ballad', 'acoustic', 'rnb', 'rock']
                expect(page.locator('#create-v2-lyrics')).to_have_attribute('dir', 'ltr')
            page.locator('#create-v2-lyrics').fill(case['text'])
            warning = page.locator('#create-v2-mismatch')
            if case['warn']:
                expect(warning).to_be_visible()
                labels = {'latin': 'Latin', 'arabic': 'Arabic-script', 'devanagari': 'Devanagari', 'japanese': 'Japanese', 'hangul': 'Hangul'}
                selected = page.locator('[name="language"]:checked').evaluate('(n)=>n.closest("label").querySelector(".create-v2__language-english").textContent.trim()')
                expect(page.locator('#create-v2-mismatch-text')).to_have_text(f'Your lyrics are written in {labels[case["script"]]} letters, but you selected {selected}.')
                expect(page.locator('#create-v2-switch')).to_have_text('Change language')
                expect(page.locator('#create-v2-continue')).to_have_text('Continue anyway')
            else:
                expect(warning).to_be_hidden()
        page.locator('[name="language"][value="ps"]').check()
        short = page.locator('[name="song_length"][value="30"]')
        long = page.locator('[name="song_length"][value="60"]')
        expect(page.locator('#create-v2-pashto')).to_have_count(1)
        expect(page.locator('[name="song_length"]')).to_have_count(3)
        expect(short).to_be_checked()
        long.check()
        assert page.locator('#create-v2-song-form').evaluate('(f)=>new FormData(f).getAll("song_length")') == ['60']
        # Language/mismatch actions preserve the choice without changing their policy.
        page.locator('#create-v2-lyrics').fill('ټ ' * 12)
        page.locator('[name="language"][value="en"]').check()
        page.locator('#create-v2-switch').click()
        # Change language returns focus without guessing a replacement language.
        expect(page.locator('[name="language"][value="en"]')).to_be_focused()
        expect(page.locator('[name="language"][value="en"]')).to_be_checked()
        page.locator('[name="language"][value="ps"]').check()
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
        page.locator('#create-v2-lyrics').fill('ټ ' * 12)
        page.locator('[name="language"][value="en"]').check()
        before = len(submissions)
        page.locator('#create-v2-song-form button[type="submit"]').click()
        assert len(submissions) == before
        page.reload()
        expect(long).to_be_checked()
        page.locator('#create-v2-lyrics').fill('ټ ' * 12)
        page.locator('#create-v2-song-form button[type="submit"]').click()
        page.wait_for_url('**/create/song')
        assert submissions[-1] == ['60']
        page.goto('http://duration.test/create')
        expect(short).to_be_checked()  # A new song retains the protected 30s default.
        # Continue anyway preserves the selected language and permits native submission.
        page.locator('[name="language"][value="en"]').check()
        page.locator('#create-v2-lyrics').fill('ټ ' * 12)
        page.locator('#create-v2-continue').click()
        expect(page.locator('[name="language"][value="en"]')).to_be_checked()
        page.locator('#create-v2-song-form button[type="submit"]').click()
        page.wait_for_url('**/create/song')
        assert submitted_languages[-1] == ['en']
        assert submissions[-1] == ['60']
        page.goto('http://duration.test/create')
        # Every visible language exposes all three lengths with live server-provided prices.
        language_codes = page.locator('[name="language"]').evaluate_all('(nodes)=>nodes.map(n=>n.value)')
        for language in language_codes:
            page.locator(f'[name="language"][value="{language}"]').check()
            for seconds, cost, suffix in [(30, 17, 'Short'), (60, 17, 'Recommended'), (180, 34, 'Full song')]:
                option = page.locator(f'[name="song_length"][value="{seconds}"]')
                option.check()
                label = option.locator('..')
                length_text = '3 minutes' if seconds == 180 else f'{seconds} seconds'
                expected_suffix = ('Recommended' if seconds == 30 else 'Experimental') if language == 'ps' else suffix
                expect(label.locator('[data-length-label]')).to_have_text(f'{length_text} — {expected_suffix}')
                expect(label).to_contain_text(f'{cost} credits')
                expect(page.locator('#create-v2-song-submit')).to_contain_text(f'{cost} credits')
                expect(page.locator('#create-v2-uses-balance')).to_have_text(f'Uses {cost} credits · Balance after: {200-cost} credits')
                expect(page.locator('#create-v2-pashto-notice')).to_be_visible() if language == 'ps' else expect(page.locator('#create-v2-pashto-notice')).to_be_hidden()
                if seconds > 30:
                    expect(label.locator('[data-length-warning]')).to_be_visible() if language == 'ps' else expect(label.locator('[data-length-warning]')).to_be_hidden()
        # Insufficient-credit dialog follows the selected length, including 180s.
        page.locator('[name="language"][value="en"]').check()
        page.locator('#create-v2-lyrics').fill('Synthetic browser lyrics')
        for seconds, cost in [(30, 17), (60, 17), (180, 34)]:
            page.locator(f'[name="song_length"][value="{seconds}"]').check()
            page.locator('#create-v2-song-form').evaluate('(form)=>form.dataset.spendableBalance="0"')
            page.locator('#create-v2-song-submit').click()
            expect(page.locator('#create-v2-credit-backdrop')).to_be_visible()
            expect(page.locator('#create-v2-credit-required')).to_have_text(f'{cost} credits')
            page.locator('#create-v2-credit-cancel').click()
        page.locator('#create-v2-song-form').evaluate('(form)=>form.dataset.spendableBalance="200"')
        page.locator('#create-v2-song-submit').click()
        page.wait_for_url('**/create/song')
        assert submissions[-1] == ['180']
        context.close()
        browser.close()
assert not errors, 'Unexpected browser JavaScript error'
assert {'language_mismatch_warning_shown', 'mismatch_switched', 'mismatch_continued'} <= {e['event'] for e in events}
assert all('detected_language' not in e and 'lyrics' not in e for e in events)
print(json.dumps({'result': 'PASS', 'widths': [1440, 390], 'submitted_modes': [m for m in submissions if m is not None], 'js_errors': len(errors), 'real_provider_requests': 0, 'script_cases_per_width': script_cases, 'warning_analytics_preserved': True, 'mismatch_continue_submission_allowed': True}))
