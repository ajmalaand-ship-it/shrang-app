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
errors, events, submissions, results = [], [], [], []
cases = json.loads((root / 'tests/Fixtures/lyrics-script-cases.json').read_text())
with sync_playwright() as p:
    executable = os.environ.get('SHRANG_BROWSER_EXECUTABLE', '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell')
    for width in [390, 1440]:
        browser = p.chromium.launch(executable_path=executable, headless=True, args=['--no-sandbox', '--no-zygote', '--single-process', '--disable-gpu'])
        context = browser.new_context(viewport={'width': width, 'height': 940})
        page = context.new_page()
        page.add_init_script('''document.addEventListener('DOMContentLoaded', () => {
            const style = document.createElement('style');
            style.textContent = '* {scroll-behavior:auto!important;transition:none!important;animation:none!important}';
            document.head.append(style);
        })''')
        page.on('pageerror', lambda error: errors.append(str(error)))
        def route(r):
            path = urlsplit(r.request.url).path
            if r.request.method == 'POST':
                if path == '/create/product-event': events.append(json.loads(r.request.post_data or '{}'))
                elif path in ['/create/song', '/create/bed']:
                    submissions.append({'path': path, 'fields': parse_qs(r.request.post_data or '', keep_blank_values=True)})
                elif 'generateContent' in path: raise AssertionError('Unexpected provider request')
                else:
                    r.fulfill(status=200, content_type='application/json', body='{}')
                    return
                r.fulfill(status=200, content_type='text/html', body='<html><body>Controlled test accepted</body></html>')
                return
            fixture = None
            if path == '/create/pricing':
                r.fulfill(json={'prices': {'credit_cost_song_30': 6, 'credit_cost_song_60': 8,
                                           'credit_cost_song_180': 10, 'credit_cost_bed': 5},
                                'spendable': 5 if urlsplit(page.url).path == '/poor' else 200})
                return
            if path == '/create': fixture = evidence / 'wizard.html'
            elif path == '/poor': fixture = evidence / 'poor.html'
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
        def choose():
            if page.locator('[data-choice-screen]').is_visible():
                page.locator('[data-choice="have"]').click()
        def step(number):
            choose()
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
            page.wait_for_function("document.querySelector('.create-v2__header').getBoundingClientRect().y >= 55", timeout=3000)
        def reset(path='/create'):
            page.goto('https://wizard.test/create')
            page.evaluate('sessionStorage.clear()')
            page.goto('https://wizard.test' + path)
            choose()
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
            page.locator('input[name="visibility"][value="private"]').check()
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
        expect(page.locator('#create-v2-prev')).to_be_visible()
        for query, expected in [('Deutsch', 'de'), ('日本語', 'ja'), ('Spanish', 'es')]:
            page.locator('#create-v2-language-search').fill(query)
            expect(page.locator('.create-v2__language-row:visible')).to_have_count(1)
            expect(page.locator('.create-v2__language-row:visible input')).to_have_value(expected)
        page.locator('#create-v2-language-search').fill('NoSuchLanguage')
        expect(page.locator('#create-v2-language-empty')).to_be_visible()
        page.locator('#create-v2-language-search').fill('Deutsch')
        page.locator('#create-v2-language-search').press('Enter'); step(2)
        expect(page.locator('[name="language"][value="de"]')).to_be_checked()
        page.locator('#create-v2-top-back').click(); page.locator('#create-v2-top-back').click(); step(1)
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
        expect(page.locator('[data-length-tag="180"]')).to_have_text('Full song')
        expect(page.locator('[data-length-description="180"]')).to_have_text('A full song with room to unfold.')
        page.locator('#create-v2-next').click(); step(6)
        page.locator('#create-v2-more-options summary').click()
        page.locator('#create-v2-title').fill('A synthetic title')
        expect(page.locator('#create-v2-more-options [name="creative_direction"]')).to_have_count(0)
        expect(page.locator('[data-review-value="style"]')).to_have_text('Folk · Warm acoustic arrangement, Rubab, Tabla')
        page.reload(); step(6)
        expect(page.locator('[name="language"][value="ps"]')).to_be_checked()
        expect(page.locator('[name="voice"][value="female"]')).to_be_checked()
        expect(page.locator('[name="song_length"][value="180"]')).to_be_checked()
        expect(page.locator('#create-v2-style')).to_have_value('pashto_folk')
        expect(page.locator('#create-v2-selected-language')).to_have_attribute('data-language', 'ps')
        assert page.locator('.create-v2__language-row:has([value="ps"])').evaluate('(row)=>row.hidden')
        expect(page.locator('#create-v2-title')).to_have_value('A synthetic title')
        expect(page.locator('#create-v2-direction')).to_have_value('Warm acoustic arrangement, Rubab, Tabla')
        expect(page.locator('[data-review-value="style"]')).to_have_text('Folk · Warm acoustic arrangement, Rubab, Tabla')
        expect(page.locator('[data-review-value="lyrics"]')).to_have_text('زما د زړه سندره ده د مینې ښکلی ژوند')
        for number in range(1, 7):
            go(number)
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            page.screenshot(path=str(evidence / f'wizard-{width}-step-{number}.png'), full_page=True)
        for number in range(1, 6):
            go(6)
            page.locator(f'[data-step="6"] [data-edit-step="{number}"]').click(); step(number)
        go(6)
        page.locator('#create-v2-top-back').click(); step(5)
        page.locator('#create-v2-prev').click(); step(4)
        page.locator('#create-v2-next').click(); step(5)
        # No script case should warn or change the selected language.
        count = 0
        for case in cases:
            if not page.locator(f'.create-v2__language-row [value="{case["selected"]}"]').count(): continue
            go(1); language(case['selected'])
            page.locator('#create-v2-lyrics').fill(case['text'])
            expect(page.locator('#create-v2-mismatch')).to_have_count(0)
            expect(page.locator('[name="language"]:checked')).to_have_value(case['selected'])
            count += 1
        go(1); language('en')
        page.locator('#create-v2-lyrics').fill('ټ ' * 12)
        expect(page.locator('[name="language"][value="en"]')).to_be_checked()
        page.locator('#create-v2-next').click(); step(3)
        # The length price and labels are driven by the same server values for all 13 cards.
        go(5)
        codes = page.locator('.create-v2__language-row input').evaluate_all('(nodes)=>nodes.map(n=>n.value)')
        for code in codes:
            go(1); language(code); go(3)
            expected_chips = {
                'ps': ['Rubab','Tabla','Harmonium','Slow & emotional','Wedding','Upbeat'],
                'fa_af': ['Rubab','Tabla','Harmonium','Slow & emotional','Wedding','Upbeat'],
                'fa_ir': ['Santur','Piano','Strings','Percussion','Slow & emotional','Upbeat'],
                'ur': ['Tabla','Harmonium','Sitar','Slow & emotional','Wedding','Upbeat'],
                'hi': ['Dhol','Tabla','Sitar','Strings','Wedding','Upbeat'],
                'ar': ['Oud','Qanun','Darbuka','Slow & emotional','Wedding','Upbeat'],
                'es': ['Acoustic guitar','Percussion','Brass','Piano','Slow & emotional','Upbeat'],
                'pt': ['Acoustic guitar','Percussion','Piano','Strings','Slow & emotional','Upbeat'],
            }.get(code, ['Piano','Acoustic guitar','Strings','Drums','Slow & emotional','Upbeat'])
            examples = json.loads(page.locator('#create-v2').get_attribute('data-labels'))['sound_examples'][code]
            expect(page.locator('#create-v2-direction')).to_have_attribute('placeholder', examples[0])
            expect(page.locator('#create-v2-direction-example')).to_have_text(examples[1])
            assert ('rubab' in ' '.join(examples + expected_chips).lower()) == (code in ['ps','fa_af'])
            assert page.locator('[data-sound-chip]').evaluate_all('(nodes)=>nodes.map(n=>n.dataset.soundChip)') == expected_chips
            expect(page.locator('#create-v2-direction')).to_have_value('Warm acoustic arrangement, Rubab, Tabla')
            go(5)
            for seconds, cost, other_tag in [(30,6,'Short'), (60,8,'Recommended'), (180,10,'Full song')]:
                page.locator(f'.create-v2__option-card:has([value="{seconds}"])').click()
                tag = ('Short' if seconds == 30 else 'Short song' if seconds == 60 else other_tag) if code in ['ps', 'fa_af', 'fa_ir', 'ur', 'ar'] else other_tag
                expect(page.locator(f'[data-length-tag="{seconds}"]')).to_have_text(tag)
                expect(page.locator(f'.create-v2__option-card:has([value="{seconds}"])')).to_contain_text(f'{cost} credits')
                expect(page.locator('#create-v2-uses-balance')).to_have_text(f'Uses {cost} credits · Balance after: {200-cost} credits')
                expect(page.locator('#create-v2-pashto-notice')).to_have_count(0)
        # A poem moved out of the idea box, restored and switched between languages
        # must retain its original breaks. A joined word is never split by inference.
        reset()
        page.click('#create-v2-next')
        page.click('[data-choice="write"]')
        poem = 'First\u200cline\u2028Second\u200dline\nThird\u200bline\nFourth\ufeffline'
        page.fill('#create-v2-topic', poem)
        page.click('#create-v2-next')
        page.click('#create-v2-use-poem')
        editor = page.locator('#create-v2-lyrics')
        assert editor.input_value() == poem
        page.reload()
        step(2)
        assert editor.input_value() == poem
        go(1); language('ps')
        assert editor.input_value() == poem
        go(1); language('en')
        assert editor.input_value() == poem
        page.click('#create-v2-next'); step(3)
        page.click('#create-v2-next'); step(4)
        page.locator('.create-v2__voice-card:has([value="no_preference"])').click(); step(5)
        page.click('#create-v2-next'); step(6)
        cleaned = 'First\u200cline\nSecondline\nThirdline\nFourthline'
        previews = []
        for br in ['\r', '\r\n', '\n', '\u2028', '\u2029', '\u0085', '\v', '\f', '']:
            go(2)
            value = poem.replace('\u2028', br)
            editor.fill(value)
            go(6)
            native = page.locator('#create-v2 form').evaluate("f=>new FormData(f).get('lyrics')")
            assert native.replace('\r\n','\n').replace('\r','\n') == (cleaned if br else cleaned.replace('\n', '', 1))
            previews.append(page.locator('[data-review-value="lyrics"]').text_content())
        assert previews == ['First\u200cline'] * 8 + ['First\u200clineSecondline']
        go(2); editor.fill(poem); go(6)
        page.locator('input[name="visibility"][value="private"]').check()
        page.click('#create-v2-song-submit')
        page.wait_for_url('**/create/song')
        assert submissions[-1]['fields']['lyrics'] == [cleaned.replace('\n','\r\n')]
        # A real paste event, Undo, resume, grouped suggestions and manual follow-up.
        reset(); language('ps'); step(2)
        def paste(text):
            editor.evaluate("""(el, text) => {
                el.select();
                const data = new DataTransfer();
                data.setData('text/plain', text);
                el.dispatchEvent(new ClipboardEvent('paste', {clipboardData:data,bubbles:true,cancelable:true}));
            }""", text)
        raw = 'د سهار رڼا\nد ماښام ښکلا\n🍁\n#بیتونه\n؟'
        paste(raw)
        assert editor.input_value() == raw.split('\n🍁')[0]
        page.click('#create-v2-cleaned button')
        assert editor.input_value() == raw
        page.reload(); step(2)
        page.click('#create-v2-next'); step(3)
        assert editor.input_value() == raw
        go(2)
        first = 'د بام پر سر چا څراغ روښانه کړ؟ د سین پر غاړه چا څراغ روښانه کړ؟'
        other = 'د شنو پاڼو په منځ کې د مرغیو یوې وړې ډلې زموږ زوړ باغ بیا روښانه کړ؟'
        paste(first + '\n\n' + other)
        page.click('#create-v2-next')
        assert editor.input_value() == first + '\n\n' + other
        page.click('#create-v2-check [data-accept]')
        expect(page.locator('#create-v2-check mark')).to_have_text(other)
        assert editor.input_value() == first.replace('؟ ', '؟\n') + '\n\n' + other
        page.click('#create-v2-check [data-keep]'); step(3)
        go(2)
        paste(first + '\n' + first)
        page.click('#create-v2-next')
        assert page.inner_text('#create-v2-check mark').count('؟') == 4
        page.click('#create-v2-check [data-accept]'); step(3)
        assert editor.input_value() == '\n'.join([first.replace('؟ ', '؟\n')] * 2)
        # Lyrics preflight is opt-in for each change and keeps existing sound direction.
        reset(); language('ps'); step(2)
        sound = 'Pashto female singer, quiet folk music, a soft hand drum and a steady beat.'
        editor = page.locator('#create-v2-lyrics')
        direction = page.locator('#create-v2-direction')
        editor.fill('د سهار پر غرونو ځلېږي رڼا\nد کلي په سیند کې ځلېږي رڼا')
        page.click('#create-v2-next'); step(3)
        direction.fill('Piano')
        go(2)
        first, second = editor.input_value().split('\n')
        poem = (first + '\n' + second + '\n') * 5
        original = sound + poem.replace('\n', '', 1)
        editor.fill(original)
        page.click('#create-v2-next')
        panel = page.locator('#create-v2-check')
        assert panel.locator('mark').inner_text() == sound and editor.input_value() == original
        panel.locator('[data-accept]').click()
        assert panel.locator('mark').inner_text() == first + '\n' + second
        panel.locator('[data-accept]').click()
        step(3)
        assert editor.input_value() == poem and direction.input_value() == 'Piano ' + sound
        page.click('[data-style-choice="slow_ghazal"]')
        page.click('#create-v2-next'); step(4)
        page.locator('.create-v2__voice-card:has([value="no_preference"])').click(); step(5)
        page.click('.create-v2__option-card:has([value="180"])')
        page.click('#create-v2-next')
        expect(page.locator('#create-v2-couplets p')).to_have_text('This style sings 3 couplets in 3 minutes. 2 will be left out.')
        page.click('#create-v2-couplets [data-proceed]'); step(6)
        go(3); direction.fill('x' * 490)
        go(2); editor.fill(original)
        page.click('#create-v2-next')
        expect(panel.locator('[data-accept]')).to_be_disabled()
        panel.locator('[data-keep]').click(); step(3)
        assert editor.input_value() == original and direction.input_value() == 'x' * 490
        go(2)
        uncertain = 'abcdefghij\nabcdefghij\nzyxwvutsrqponmlkjihg\nabcdefghij'
        editor.fill(uncertain)
        page.click('#create-v2-next')
        expect(panel.locator('p')).to_have_text('Please put each line on its own line.')
        panel.locator('[data-accept]').click(); step(2)
        assert editor.input_value() == uncertain
        page.click('#create-v2-next')
        panel.locator('[data-keep]').click(); step(3)
        assert editor.input_value() == uncertain
        # Real native form payload to an intercepted endpoint, with no paid provider calls.
        reset(); review(180)
        go(3); page.locator('[data-sound-chip="Piano"]').click(); page.locator('[data-sound-chip="Upbeat"]').click(); go(6)
        page.locator('#create-v2-song-submit').click()
        page.wait_for_url('**/create/song')
        sent = submissions[-1]['fields']
        assert submissions[-1]['path'] == '/create/song'
        assert sent['song_length'] == ['180'] and sent['language'] == ['en']
        assert sent['creative_direction'] == ['Piano, Upbeat']
        assert 'legal' not in sent and sent['visibility'] == ['private'] and 'purpose' not in sent
        # Spinner/double-submission guard, kept on-page using a test-only late listener.
        reset(); review(60)
        page.evaluate('''() => { window.testSubmitCount = 0; document.querySelector('#create-v2-song-form').addEventListener('submit', e => { e.preventDefault(); window.testSubmitCount++; }); }''')
        page.locator('#create-v2-song-submit').click()
        expect(page.locator('#create-v2-song-submit')).to_be_disabled()
        expect(page.locator('#create-v2-song-submit [data-submit-text]')).to_have_text('Creating…')
        expect(page.locator('#create-v2-song-submit [data-spinner]')).to_be_visible()
        page.evaluate("document.querySelector('#create-v2-song-form').dispatchEvent(new Event('submit', {bubbles:true, cancelable:true}))")
        assert page.evaluate('window.testSubmitCount') == 1
        # Server errors beat draft step/values and restore the relevant step.
        for field, number in [('language',1),('lyrics',2),('style',3),('creative_direction',3),('voice',4),('song_length',5),('title',6)]:
            page.goto('https://wizard.test/error/' + field); step(number)
            expect(page.locator('.create-v2__server-error')).to_be_visible()
        # A member below every length sees no wizard or submission controls.
        before = len(submissions)
        page.goto('https://wizard.test/poor')
        expect(page.locator('section#song-offer')).to_be_visible()
        expect(page.locator('#create-v2-wizard')).to_have_count(0)
        assert len(submissions) == before
        page.screenshot(path=str(evidence / f'wizard-{width}-insufficient.png'), full_page=True)
        # Existing Bed route uses the same form, with song controls disabled.
        reset(); page.locator('[data-start-bed]').click()
        expect(page.locator('#create-v2-bed')).to_be_visible(); page.reload()
        expect(page.locator('#create-v2-bed')).to_be_visible()
        page.locator('#create-v2-bed-description').fill('Synthetic instrumental description')
        values = page.locator('form#create-v2-song-form').evaluate('(form)=>Array.from(new FormData(form).keys())')
        assert 'lyrics' not in values and 'song_length' not in values and values.count('language') == 1
        page.locator('#create-v2-bed-submit').click(); page.wait_for_url('**/create/bed')
        assert submissions[-1]['fields']['description'] == ['Synthetic instrumental description']
        assert submissions[-1]['path'] == '/create/bed'
        assert page.locator('[data-pashto-preparation]').count() == 0
        results.append({'width': width, 'steps': 7, 'script_cases': count, 'language_length_cases': 39, 'errors_restore_steps': 7, 'session_restore': 'PASS', 'bed_mode': 'PASS', 'direction_chips_languages': 13, 'one_selected_card_and_twelve_other_languages': 'PASS', 'style_waits_for_next': 'PASS'})
        context.close(); browser.close()
assert not errors, errors
assert not {'language_mismatch_warning_shown','mismatch_switched','mismatch_continued'} & {event['event'] for event in events}
assert events == [], 'Create must not submit retired product events'
assert all('lyrics' not in event and 'detected_language' not in event for event in events)
print(json.dumps({'result':'PASS','cases':results,'js_errors':len(errors),'real_provider_requests':0}))
