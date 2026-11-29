"""Synthetic six-step Create v2 browser checks; every network request is intercepted."""
import argparse
import json
import mimetypes
import os
from pathlib import Path
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright, expect

parser = argparse.ArgumentParser()
parser.add_argument('fixture', type=Path)
parser.add_argument('--js', type=Path)
args = parser.parse_args()
root = Path(__file__).resolve().parents[2]
evidence = args.fixture.parent
errors, events, submissions, results, previews = [], [], [], [], []
cases = json.loads((root / 'tests/Fixtures/lyrics-script-cases.json').read_text())
with sync_playwright() as p:
    executable = os.environ.get('SHRANG_BROWSER_EXECUTABLE', '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell')
    for width in [390, 1440]:
        browser = p.chromium.launch(executable_path=executable, headless=True, args=['--no-sandbox', '--no-zygote', '--single-process', '--disable-gpu'])
        context = browser.new_context(viewport={'width': width, 'height': 940})
        page = context.new_page()
        page.on('pageerror', lambda error: errors.append(str(error)))
        def route(r):
            path = urlsplit(r.request.url).path
            if r.request.method == 'POST':
                if path == '/create/product-event': events.append(json.loads(r.request.post_data or '{}'))
                elif path in ['/create/song', '/create/bed']:
                    submissions.append({'path': path, 'fields': parse_qs(r.request.post_data or '', keep_blank_values=True)})
                elif path == '/create/pronunciation-preview':
                    data = json.loads(r.request.post_data or '{}'); previews.append(data['language'])
                    r.fulfill(status=200, content_type='application/json', body=json.dumps({'singing_version': data['lyrics']}))
                    return
                elif 'generateContent' in path: raise AssertionError('Unexpected provider request')
                else:
                    r.fulfill(status=200, content_type='application/json', body='{}')
                    return
                r.fulfill(status=200, content_type='text/html', body='<html><body>Controlled test accepted</body></html>')
                return
            fixture = None
            if path == '/create': fixture = evidence / 'wizard.html'
            elif path == '/poor': fixture = evidence / 'poor.html'
            elif path == '/pronunciation-on': fixture = evidence / 'pronunciation-on.html'
            elif path.startswith('/error/'): fixture = evidence / ('error-' + path.rsplit('/', 1)[1] + '.html')
            if fixture:
                r.fulfill(status=200, content_type='text/html', body=fixture.read_text().replace('https://shrang.com', 'https://wizard.test'))
                return
            asset = root / 'public' / path.lstrip('/')
            if path == '/js/create-language-detector.js' and args.js: asset = args.js
            if asset.is_file():
                r.fulfill(status=200, content_type=mimetypes.guess_type(str(asset))[0] or 'application/octet-stream', body=asset.read_bytes())
            else: r.fulfill(status=200, content_type='text/css' if '.css' in path or 'fonts' in r.request.url else 'text/plain', body='')
        page.route('**/*', route)
        def step(number):
            expect(page.locator(f'#create-v2-wizard > [data-step="{number}"]')).to_be_visible()
            assert page.locator('#create-v2-wizard > [data-step]:visible').count() == 1
        def language(code):
            if page.locator(f'.create-v2__language-row [value="{code}"]').is_checked():
                page.locator('#create-v2-next').click()
            else:
                page.locator(f'.create-v2__language-row:has([value="{code}"])').click()
            step(2)
            expect(page.locator('#create-v2-selected-language')).to_have_attribute('data-language', code)
            assert page.locator(f'.create-v2__language-row:has([value="{code}"])').evaluate('(row)=>row.hidden')
        def go(number):
            page.locator(f'[data-step-target="{number}"]').click()
            step(number)
            assert page.locator('.create-v2__header').bounding_box()['y'] >= 55
        def reset(path='/create'):
            page.goto('https://wizard.test/create')
            page.evaluate('sessionStorage.clear()')
            page.goto('https://wizard.test' + path)
        def review(length=180):
            step(1)
            page.locator('#create-v2-next').click(); step(2)
            page.locator('#create-v2-lyrics').fill('Synthetic words for this browser song\nA second synthetic line')
            page.locator('#create-v2-next').click(); step(3)
            page.locator('[data-style-choice=""]').click(); step(3)
            page.locator('#create-v2-next').click(); step(4)
            page.locator('.create-v2__voice-card:has([value="no_preference"])').click(); step(5)
            page.locator(f'.create-v2__option-card:has([value="{length}"])').click()
            page.locator('#create-v2-next').click(); step(6)
        page.goto('https://wizard.test/create'); step(1)
        expect(page.locator('#create-v2 form')).to_have_count(1)
        expect(page.locator('[data-language-choice]')).to_have_count(0)
        expect(page.locator('#create-v2-selected-language')).to_have_count(1)
        expect(page.locator('#create-v2-selected-language')).to_have_attribute('data-language', 'en')
        expect(page.locator('#create-v2-selected-english')).to_have_text('English')
        expect(page.locator('.create-v2__language-row:visible')).to_have_count(12)
        expect(page.locator('.create-v2__language-row:has([value="en"])')).to_be_hidden()
        # Searching for the selected language does not hide its card or duplicate it in the list.
        page.locator('#create-v2-language-search').fill('English')
        expect(page.locator('#create-v2-selected-language')).to_be_visible()
        expect(page.locator('#create-v2-language-empty')).to_be_visible()
        page.locator('#create-v2-language-search').fill('')
        expect(page.locator('[data-step-target="2"]')).to_be_disabled()
        expect(page.locator('#create-v2-prev')).to_be_hidden()
        for query, expected in [('Deutsch', 'de'), ('日本語', 'ja'), ('Spanish', 'es')]:
            page.locator('#create-v2-language-search').fill(query)
            expect(page.locator('.create-v2__language-row:visible')).to_have_count(1)
            expect(page.locator('.create-v2__language-row:visible input')).to_have_value(expected)
        page.locator('#create-v2-language-search').fill('NoSuchLanguage')
        expect(page.locator('#create-v2-language-empty')).to_be_visible()
        page.locator('#create-v2-language-search').fill('Deutsch')
        page.locator('#create-v2-language-search').press('Enter'); step(2)
        expect(page.locator('[name="language"][value="de"]')).to_be_checked()
        page.locator('#create-v2-top-back').click(); step(1)
        page.locator('#create-v2-language-search').fill('')
        expect(page.locator('.create-v2__language-row:visible')).to_have_count(12)
        expect(page.locator('#create-v2-selected-english')).to_have_text('German')
        expect(page.locator('.create-v2__language-row:has([value="de"])')).to_be_hidden()
        expect(page.locator('.create-v2__language-row:has([value="en"])')).to_be_visible()
        language('ps')
        page.locator('#create-v2-lyrics').fill('زما د زړه سندره ده د مینې ښکلی ژوند')
        expect(page.locator('#create-v2-lyrics')).to_have_attribute('dir', 'auto')
        assert page.locator('#create-v2-lyrics').evaluate('(n)=>getComputedStyle(n).direction') == 'rtl'
        assert 'Vazirmatn' in page.locator('#create-v2-lyrics').evaluate('(n)=>getComputedStyle(n).fontFamily')
        page.locator('#create-v2-next').click(); step(3)
        page.locator('[data-style-choice="pashto_folk"]').click(); step(3)
        expect(page.locator('[data-sound-chip]')).to_have_count(6)
        page.locator('#create-v2-direction').fill('Warm acoustic arrangement')
        page.locator('[data-sound-chip="Rubab"]').click(); page.locator('[data-sound-chip="Rubab"]').click()
        expect(page.locator('#create-v2-direction')).to_have_value('Warm acoustic arrangement, Rubab')
        page.locator('[data-sound-chip="Tabla"]').click()
        expect(page.locator('#create-v2-direction')).to_have_value('Warm acoustic arrangement, Rubab, Tabla')
        page.locator('#create-v2-direction').fill('rubab, TABLA')
        page.locator('[data-sound-chip="Rubab"]').click(); page.locator('[data-sound-chip="Tabla"]').click()
        expect(page.locator('#create-v2-direction')).to_have_value('rubab, TABLA')
        page.locator('#create-v2-direction').fill('x' * 499); page.locator('[data-sound-chip="Rubab"]').click()
        expect(page.locator('#create-v2-direction')).to_have_value('x' * 499)
        expect(page.locator('#create-v2-direction-status')).to_be_visible()
        page.locator('#create-v2-direction').fill('Warm acoustic arrangement, Rubab, Tabla')
        page.reload(); step(3)
        expect(page.locator('#create-v2-direction')).to_have_value('Warm acoustic arrangement, Rubab, Tabla')
        expect(page.locator('[data-sound-chip="Rubab"]')).to_have_attribute('aria-pressed', 'true')
        page.locator('#create-v2-next').click(); step(4)
        page.locator('.create-v2__voice-card:has([value="female"])').click(); step(5)
        expect(page.locator('[name="song_length"][value="30"]')).to_be_checked()
        page.locator('.create-v2__option-card:has([value="180"])').click()
        expect(page.locator('[data-length-tag="180"]')).to_have_text('Experimental')
        expect(page.locator('[data-length-description="180"]')).to_have_text('Pronunciation and accent may vary more.')
        page.locator('#create-v2-next').click(); step(6)
        page.locator('#create-v2-more-options summary').click()
        page.locator('#create-v2-title').fill('A synthetic title')
        expect(page.locator('#create-v2-more-options [name="creative_direction"]')).to_have_count(0)
        expect(page.locator('[data-review-value="style"]')).to_have_text('Pashto folk · Warm acoustic arrangement, Rubab, Tabla')
        page.reload(); step(6)
        expect(page.locator('[name="language"][value="ps"]')).to_be_checked()
        expect(page.locator('[name="voice"][value="female"]')).to_be_checked()
        expect(page.locator('[name="song_length"][value="180"]')).to_be_checked()
        expect(page.locator('#create-v2-style')).to_have_value('pashto_folk')
        expect(page.locator('#create-v2-selected-language')).to_have_attribute('data-language', 'ps')
        assert page.locator('.create-v2__language-row:has([value="ps"])').evaluate('(row)=>row.hidden')
        expect(page.locator('#create-v2-title')).to_have_value('A synthetic title')
        expect(page.locator('#create-v2-direction')).to_have_value('Warm acoustic arrangement, Rubab, Tabla')
        expect(page.locator('[data-review-value="style"]')).to_have_text('Pashto folk · Warm acoustic arrangement, Rubab, Tabla')
        expect(page.locator('[data-review-value="lyrics"]')).to_have_text('زما د زړه سندره ده د مینې ښکلی ژوند')
        for number in range(1, 7):
            go(number)
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            page.screenshot(path=str(evidence / f'wizard-{width}-step-{number}.png'), full_page=True)
        for number in range(1, 6):
            go(6)
            page.locator(f'[data-edit-step="{number}"]').click(); step(number)
        go(6)
        page.locator('#create-v2-top-back').click(); step(5)
        page.locator('#create-v2-prev').click(); step(4)
        page.locator('#create-v2-next').click(); step(5)
        # All shared script cases remain advisory through the actual step UI.
        count = 0
        for case in cases:
            if not page.locator(f'.create-v2__language-row [value="{case["selected"]}"]').count(): continue
            go(1); language(case['selected'])
            page.locator('#create-v2-lyrics').fill(case['text'])
            warning = page.locator('#create-v2-mismatch')
            if case['warn']:
                expect(warning).to_be_visible()
                labels = {'latin':'Latin','arabic':'Arabic-script','devanagari':'Devanagari','japanese':'Japanese','hangul':'Hangul'}
                selected = page.locator('[name="language"]:checked').evaluate('(n)=>n.closest("label").querySelector(".create-v2__language-english").textContent.trim()')
                expect(page.locator('#create-v2-mismatch-text')).to_have_text(f'Your lyrics are written in {labels[case["script"]]} letters, but you selected {selected}.')
            else: expect(warning).to_be_hidden()
            count += 1
        go(1); language('en')
        page.locator('#create-v2-lyrics').fill('ټ ' * 12)
        page.locator('#create-v2-next').click(); step(2)
        page.locator('#create-v2-switch').click(); step(1)
        expect(page.locator('[name="language"][value="en"]')).to_be_checked()
        language('en'); page.locator('#create-v2-continue').click()
        page.locator('#create-v2-next').click(); step(3)
        # The length price and labels are driven by the same server values for all 13 cards.
        go(5)
        codes = page.locator('.create-v2__language-row input').evaluate_all('(nodes)=>nodes.map(n=>n.value)')
        for code in codes:
            go(1); language(code); go(3)
            expected_chips = (['Rubab','Tabla','Harmonium','Slow & emotional','Wedding','Upbeat'] if code in ['ps','fa_af','fa_ir']
                else ['Tabla','Harmonium','Sitar','Slow & emotional','Wedding','Upbeat'] if code in ['ur','hi']
                else ['Oud','Qanun','Darbuka','Slow & emotional','Wedding','Upbeat'] if code == 'ar'
                else ['Piano','Acoustic guitar','Strings','Drums','Slow & emotional','Upbeat'])
            assert page.locator('[data-sound-chip]').evaluate_all('(nodes)=>nodes.map(n=>n.dataset.soundChip)') == expected_chips
            expect(page.locator('#create-v2-direction')).to_have_value('Warm acoustic arrangement, Rubab, Tabla')
            go(5)
            for seconds, cost, other_tag in [(30,17,'Short'), (60,17,'Recommended'), (180,34,'Full song')]:
                page.locator(f'.create-v2__option-card:has([value="{seconds}"])').click()
                tag = ('Recommended' if seconds == 30 else 'Experimental') if code == 'ps' else other_tag
                expect(page.locator(f'[data-length-tag="{seconds}"]')).to_have_text(tag)
                expect(page.locator(f'.create-v2__option-card:has([value="{seconds}"])')).to_contain_text(f'{cost} credits')
                expect(page.locator('#create-v2-uses-balance')).to_have_text(f'Uses {cost} credits · Balance after: {200-cost} credits')
                expect(page.locator('#create-v2-pashto-notice')).to_be_visible() if code == 'ps' else expect(page.locator('#create-v2-pashto-notice')).to_be_hidden()
        # Real native form payload to an intercepted endpoint, with no paid provider calls.
        reset(); review(180)
        go(3); page.locator('[data-sound-chip="Piano"]').click(); page.locator('[data-sound-chip="Upbeat"]').click(); go(6)
        page.locator('#create-v2-song-submit').click()
        page.wait_for_url('**/create/song')
        sent = submissions[-1]['fields']
        assert submissions[-1]['path'] == '/create/song'
        assert sent['song_length'] == ['180'] and sent['language'] == ['en']
        assert sent['creative_direction'] == ['Piano, Upbeat']
        assert 'legal' not in sent and 'visibility' not in sent and 'purpose' not in sent
        # Spinner/double-submission guard, kept on-page using a test-only late listener.
        reset(); review(60)
        page.evaluate('''() => { window.testSubmitCount = 0; document.querySelector('#create-v2-song-form').addEventListener('submit', e => { e.preventDefault(); window.testSubmitCount++; }); }''')
        page.locator('#create-v2-song-submit').click()
        expect(page.locator('#create-v2-song-submit')).to_be_disabled()
        expect(page.locator('[data-submit-text]')).to_have_text('Creating…')
        expect(page.locator('[data-spinner]')).to_be_visible()
        page.evaluate("document.querySelector('#create-v2-song-form').dispatchEvent(new Event('submit', {bubbles:true, cancelable:true}))")
        assert page.evaluate('window.testSubmitCount') == 1
        # Server errors beat draft step/values and restore the relevant step.
        for field, number in [('language',1),('lyrics',2),('style',3),('creative_direction',3),('voice',4),('song_length',5),('title',6),('singing_version',6)]:
            page.goto('https://wizard.test/error/' + field); step(number)
            expect(page.locator('.create-v2__server-error')).to_be_visible()
        # A genuine low-balance rendered fixture exercises every cost in the bottom sheet.
        reset('/poor'); review(30)
        for seconds, cost in [(30,17),(60,17),(180,34)]:
            go(5); page.locator(f'.create-v2__option-card:has([value="{seconds}"])').click(); page.locator('#create-v2-next').click(); step(6)
            before = len(submissions); page.locator('#create-v2-song-submit').click()
            expect(page.locator('#create-v2-credit-backdrop')).to_be_visible()
            expect(page.locator('#create-v2-credit-required')).to_have_text(f'{cost} credits')
            assert len(submissions) == before
            if seconds == 180: page.screenshot(path=str(evidence / f'wizard-{width}-insufficient.png'), full_page=True)
            page.keyboard.press('Escape'); expect(page.locator('#create-v2-credit-backdrop')).to_be_hidden()
        # Existing Bed route uses the same form, with song controls disabled.
        reset(); page.locator('#create-v2-open-bed').click()
        expect(page.locator('#create-v2-bed')).to_be_visible(); page.reload()
        expect(page.locator('#create-v2-bed')).to_be_visible()
        page.locator('#create-v2-bed-description').fill('Synthetic instrumental description')
        values = page.locator('form#create-v2-song-form').evaluate('(form)=>Array.from(new FormData(form).keys())')
        assert 'lyrics' not in values and 'song_length' not in values and values.count('language') == 1
        page.locator('#create-v2-bed-submit').click(); page.wait_for_url('**/create/bed')
        assert submissions[-1]['fields']['description'] == ['Synthetic instrumental description']
        assert submissions[-1]['path'] == '/create/bed'
        # Existing pronunciation preparation stays explicit and cannot run for Bed mode.
        before_preview = len(previews)
        reset('/pronunciation-on'); language('ps')
        page.locator('#create-v2-lyrics').fill('زما د زړه سندره ده د مینې ښکلی ژوند')
        page.locator('#create-v2-next').click(); page.locator('[data-style-choice=""]').click()
        page.locator('#create-v2-next').click(); step(4)
        page.locator('.create-v2__voice-card:has([value="no_preference"])').click()
        page.locator('#create-v2-next').click(); step(6)
        assert len(previews) == before_preview
        page.locator('#create-v2-song-submit').click(); page.wait_for_url('**/create/song')
        assert len(previews) == before_preview + 1
        assert submissions[-1]['fields']['pronunciation_mode'] == ['automatic']
        assert 'singing_version' in submissions[-1]['fields']
        reset('/pronunciation-on'); language('ps')
        page.locator('#create-v2-top-back').click(); page.locator('#create-v2-open-bed').click()
        page.locator('#create-v2-bed-description').fill('Synthetic background with preparation enabled')
        before_preview = len(previews)
        page.locator('#create-v2-bed-submit').click(); page.wait_for_url('**/create/bed')
        assert len(previews) == before_preview
        # Manual pronunciation survives a reload and is submitted without preparation.
        reset('/pronunciation-on'); language('ps')
        page.locator('#create-v2-lyrics').fill('زما د زړه سندره ده د مینې ښکلی ژوند')
        page.locator('#create-v2-next').click(); page.locator('[data-style-choice=""]').click()
        page.locator('#create-v2-next').click(); step(4)
        page.locator('.create-v2__voice-card:has([value="no_preference"])').click(); page.locator('#create-v2-next').click(); step(6)
        page.locator('#create-v2-more-options summary').first.click()
        page.locator('[data-review] summary').click()
        page.locator('#create-v2-singing-version').fill('Synthetic manual singing version')
        page.reload(); step(6)
        expect(page.locator('#create-v2-pronunciation-mode')).to_have_value('manual')
        expect(page.locator('#create-v2-pronunciation-mode')).to_be_enabled()
        expect(page.locator('#create-v2-singing-version')).to_be_enabled()
        before_preview = len(previews)
        page.locator('#create-v2-song-submit').click(); page.wait_for_url('**/create/song')
        assert len(previews) == before_preview
        assert submissions[-1]['fields']['pronunciation_mode'] == ['manual']
        assert submissions[-1]['fields']['singing_version'] == ['Synthetic manual singing version']
        results.append({'width': width, 'steps': 6, 'script_cases': count, 'language_length_cases': 39, 'errors_restore_steps': 8, 'session_restore': 'PASS', 'bed_mode': 'PASS', 'pronunciation_on_manual_and_bed': 'PASS', 'direction_chips_languages': 13, 'one_selected_card_and_twelve_other_languages': 'PASS', 'style_waits_for_next': 'PASS'})
        context.close(); browser.close()
assert not errors, errors
assert {'language_mismatch_warning_shown','mismatch_switched','mismatch_continued','song_language_selected','pashto_option_selected'} <= {event['event'] for event in events}
assert all('lyrics' not in event and 'detected_language' not in event for event in events)
print(json.dumps({'result':'PASS','cases':results,'js_errors':len(errors),'real_provider_requests':0}))
