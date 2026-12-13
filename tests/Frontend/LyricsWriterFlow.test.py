"""Synthetic Pashto writer -> wizard -> native form submission; all transport intercepted."""
import argparse
import json
import mimetypes
import os
from pathlib import Path
from urllib.parse import parse_qs, urlsplit
import unicodedata
from playwright.sync_api import sync_playwright, expect

parser = argparse.ArgumentParser()
parser.add_argument('fixture', type=Path)
parser.add_argument('--js', type=Path)
parser.add_argument('--expect-stale-failure', action='store_true')
args = parser.parse_args()
root = Path(__file__).resolve().parents[2]
base_line = 'د ژمي په واوره کې زما د زړه هیلې تل پاتې دي'

def section(label, prefix, count):
    return '[' + label + ']\n' + '\n'.join(prefix + base_line for _ in range(count))

base = '\n'.join([
    section('Verse 1', '', 8), section('Chorus', '', 6),
    section('Verse 2', 'بله هیله ', 8), section('Chorus', '', 6),
    section('Bridge', 'نوې رڼا ', 4), section('Chorus', '', 6),
])
# Add two pronunciation marks to Arabic-script letters; the expected count remains len(base).
song = ''.join(char + 'َّ' if ord(char) > 127 and unicodedata.category(char).startswith('L') else char for char in base)
assert 300 < len(base) < 2900 < len(song)
errors, results = [], []
with sync_playwright() as p:
    executable = os.environ.get('SHRANG_BROWSER_EXECUTABLE', '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell')
    for width in [390, 1440]:
        for kind, reload, edited in [('typed', False, False), ('written', False, False), ('written', True, False), ('written', False, True), ('written', True, True), ('stale', False, False), ('stale', True, True)]:
            browser = p.chromium.launch(executable_path=executable, headless=True, args=['--no-sandbox', '--no-zygote', '--single-process', '--disable-gpu'])
            context = browser.new_context(viewport={'width': width, 'height': 940})
            page = context.new_page()
            page.on('pageerror', lambda error: errors.append(str(error)))
            writes, submissions = [], []
            def route(r):
                path = urlsplit(r.request.url).path
                if r.request.method == 'POST':
                    if path == '/create/lyrics':
                        data = json.loads(r.request.post_data or '{}')
                        assert data['language'] == 'ps' and data['song_length'] == 180
                        writes.append(True)
                        r.fulfill(status=200, content_type='application/json', body=json.dumps({'lyrics': song, 'lyrics_max_chars': 3000}))
                        return
                    if path == '/create/song':
                        submissions.append(parse_qs(r.request.post_data or '', keep_blank_values=True))
                        r.fulfill(status=204, body='')
                        return
                    if path == '/create/product-event':
                        data = json.loads(r.request.post_data or '{}')
                        assert 'lyrics' not in data and 'topic' not in data
                        r.fulfill(status=200, content_type='application/json', body='{}')
                        return
                    if path.startswith('/create/') or 'generateContent' in path: raise AssertionError('Unexpected generation POST')
                    r.fulfill(status=200, content_type='application/json', body='{}')
                    return
                if path == '/create/pricing':
                    r.fulfill(json={'prices': {'credit_cost_song_30': 6, 'credit_cost_song_60': 8,
                                               'credit_cost_song_180': 10, 'credit_cost_bed': 5}, 'spendable': 200})
                    return
                if path == '/create':
                    r.fulfill(status=200, content_type='text/html', body=args.fixture.read_text().replace('https://shrang.com', 'https://writer-flow.test'))
                    return
                asset = root / 'public' / path.lstrip('/')
                if path == '/js/create-language-detector.js': asset = args.js or root / 'resources/js/create-language-detector.js'
                if path == '/css/shrang.css': asset = root / 'resources/css/shrang.css'
                r.fulfill(status=200, content_type=mimetypes.guess_type(str(asset))[0] or 'text/plain', body=asset.read_bytes() if asset.is_file() else b'')
            page.route('**/*', route)
            page.goto('https://writer-flow.test/create')
            if page.locator('[data-choice-screen]').is_visible():
                page.locator('[data-choice="have"]' if kind == 'typed' else '[data-choice="write"]').click()
            page.locator('.create-v2__language-row:has([value="ps"])').click()
            lyrics = page.locator('#create-v2-lyrics')
            assert page.locator('textarea[name="lyrics"]').count() == 1
            if kind == 'typed':
                page.locator('#create-v2-next').click()
                expect(page.locator('#create-v2-lyrics-error')).to_have_text('Please add your lyrics to continue.')
                if not args.expect_stale_failure:
                    lyrics.fill('بَ' * 3001)
                    page.locator('#create-v2-next').click()
                    expect(page.locator('#create-v2-lyrics-error')).to_contain_text('too long')
                    expect(page.locator('#create-v2-lyrics-error')).not_to_contain_text('Please add')
                lyrics.fill(song)
            else:
                if kind == 'stale':
                    # Reproduce a page rendered before Admin raised the limit from 300 to 3000.
                    lyrics.evaluate('(el) => { el.dataset.characterLimit = "300"; el.setAttribute("maxlength", "300"); }')
                    page.evaluate('const counter=document.querySelector("#create-v2-lyrics-count"); counter.parentElement.replaceChildren(counter, " / 300")')
                page.locator('#create-v2-tab-write').click()
                page.locator('#create-v2-topic').fill('A synthetic winter topic in English')
                page.locator('[data-writer-length="180"]').click()
                page.evaluate('window.writerInputEvents=0; document.querySelector("#create-v2-lyrics").addEventListener("input", () => window.writerInputEvents++)')
                page.locator('#create-v2-next').click()
                expect(page.locator('#create-v2-written')).to_be_visible()
                expect(page.locator('#create-v2-write')).to_be_enabled()
                assert lyrics.input_value() == song
                assert page.evaluate('window.writerInputEvents') >= 1
                assert len(writes) == 1
            expected, count = song, len(base)
            expect(lyrics).to_be_visible()
            expect(page.locator('#create-v2-lyrics-count')).to_have_text(str(count))
            assert lyrics.input_value() == expected
            expect(page.locator('#create-v2-mismatch')).to_be_hidden()
            if kind == 'stale' and args.expect_stale_failure:
                page.locator('#create-v2-next').click()
                expect(page.locator('#create-v2-heading-2')).to_be_visible()
                expect(page.locator('#create-v2-lyrics-error')).to_have_text('Please add your lyrics to continue.')
                assert lyrics.input_value() == song
                assert int(page.locator('#create-v2-lyrics-count').inner_text()) > 300
                results.append({'width': width, 'case': 'old_300_limit_reproduces_generic_error', 'nonempty': True, 'count': count, 'input_event_dispatched': True})
                context.close()
                browser.close()
                continue
            if kind == 'stale':
                expect(lyrics).to_have_attribute('data-character-limit', '3000')
                expect(page.locator('#create-v2-lyrics-count').locator('..')).to_have_text(str(count) + ' / 3000')
                assert lyrics.get_attribute('maxlength') is None
            if edited:
                if not reload and not args.expect_stale_failure:
                    lyrics.fill('These synthetic words use the Latin alphabet instead of the selected script')
                    # No script hint should appear. Next must keep working after an edit.
                    expect(page.locator('#create-v2-mismatch')).to_have_count(0)
                    page.locator('#create-v2-next').click()
                    expect(page.locator('#create-v2-heading-3')).to_be_visible()
                    page.locator('#create-v2-prev').click()
                    expect(page.locator('#create-v2-tab-write')).to_have_attribute('aria-selected', 'true')
                prefix = 'زما د ژمي بدله کرښه\n'
                expected, count = prefix + song, len(prefix) + len(base)
                lyrics.fill(expected)
                expect(page.locator('#create-v2-lyrics-count')).to_have_text(str(count))
            assert page.evaluate('JSON.parse(sessionStorage.getItem(document.querySelector("#create-v2").dataset.draftKey)).lyrics') == expected
            if reload:
                page.reload()
                if page.locator('[data-choice-screen]').is_visible():
                    page.locator('[data-choice="have"]' if kind == 'typed' else '[data-choice="write"]').click()
                expect(page.locator('#create-v2-heading-2')).to_be_visible()
                assert lyrics.input_value() == expected
                expect(page.locator('#create-v2-lyrics-count')).to_have_text(str(count))
                expect(page.locator('#create-v2-written')).to_be_visible()
            # No tab switching or extra typing is needed to continue.
            page.locator('#create-v2-next').click()
            expect(page.locator('#create-v2-heading-3')).to_be_visible()
            expect(page.locator('#create-v2-lyrics-error')).to_be_hidden()
            page.locator('#create-v2-next').click()
            page.locator('.create-v2__voice-card:has([value="no_preference"])').click()
            page.locator('.create-v2__option-card:has([value="180"])').click()
            page.locator('#create-v2-next').click()
            expect(page.locator('#create-v2-heading-6')).to_be_visible()
            expect(page.locator('[data-review-value="lyrics"]')).to_have_text(expected.split('\n')[0])
            assert page.locator('#create-v2-song-form').evaluate('(el) => new FormData(el).get("lyrics")') == expected
            if kind in ['written', 'stale']:
                page.screenshot(path=str(args.fixture.parent / f'writer-flow-{width}-{kind}-{reload}-{edited}.png'), full_page=True)
            assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth')
            page.locator('#create-v2-song-submit').click()
            expect(page.locator('#create-v2-song-submit')).to_be_disabled()
            page.wait_for_timeout(100)
            assert len(submissions) == 1
            submitted = submissions[0]
            assert len(submitted['lyrics']) == 1
            assert submitted['lyrics'][0].replace('\r\n', '\n') == expected
            assert submitted['language'] == ['ps']
            assert submitted['song_length'] == ['180']
            assert not writes if kind == 'typed' else len(writes) == 1
            results.append({'width': width, 'case': kind, 'reload': reload, 'edited': edited, 'count': count, 'style_review_submission': True})
            context.close()
            browser.close()
assert not errors, 'Browser JS errors'
out = {'results': results, 'js_errors': errors, 'real_provider_requests': 0, 'real_song_submissions': 0}
(args.fixture.parent / ('writer-flow-before.json' if args.expect_stale_failure else 'writer-flow-result.json')).write_text(json.dumps(out, indent=2))
print(json.dumps(out))
