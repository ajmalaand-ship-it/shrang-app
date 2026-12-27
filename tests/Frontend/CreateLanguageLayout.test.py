"""All requests intercepted; use actual PHP Create HTML, published CSS and existing wizard JS."""
import json
import mimetypes
import os
import re
import sys
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect

def check_song_details(page, languages, output, width, direction):
    lyrics_step = page.locator('[data-step="2"]')
    editor = page.locator('#create-v2-lyrics')
    change = lyrics_step.get_by_role('button', name='Change', exact=True)
    next_step = page.locator('#create-v2-next')
    samples = {'ps': 'زما د کلي ښکلی ماښام', 'ur': 'یہ ایک خوبصورت شام ہے', 'en': 'A quiet evening by the river'}
    standard_tags = ['Short', 'Recommended', 'Full song']
    standard_hints = ['A short, focused song.', 'A little more room for your words.', 'A full song with room to unfold.']
    for code in ['ps', 'ur', 'en']:
        if page.locator(f'input[name="language"][value="{code}"]').is_checked():
            next_step.click()
        else:
            page.locator(f'.create-v2__language-row:has(input[value="{code}"])').click()
        page.locator('[data-choice=have]').click()
        expect(lyrics_step).to_be_visible()
        expect(lyrics_step.locator('#create-v2-lyrics-language-native')).to_have_text(languages[code]['native'])
        expect(lyrics_step.locator('#create-v2-lyrics-language-english')).to_have_text(languages[code]['english'])
        expect(lyrics_step.locator('#create-v2-lyrics-language-help')).to_have_text('These exact words will be sung. Put each line on its own line.')
        editor.fill(samples[code])
        if code == 'ps':
            expect(lyrics_step.locator('.create-v2__lyrics-language-chip')).to_have_css('border-top-color', 'rgb(232, 115, 42)')
            assert 'Vazirmatn' in lyrics_step.locator('#create-v2-lyrics-language-native').evaluate('(node) => getComputedStyle(node).fontFamily')
            change.click()
            expect(page.locator('#create-v2-heading-1')).to_be_focused()
            # Choose Urdu, then Pashto again, and verify the same draft survives both changes.
            page.locator('.create-v2__language-row:has(input[value="ur"])').click()
            expect(lyrics_step.locator('#create-v2-lyrics-language-help')).to_have_text('These exact words will be sung. Put each line on its own line.')
            expect(editor).to_have_value(samples[code])
            change.click()
            page.locator('.create-v2__language-row:has(input[value="ps"])').click()
            expect(editor).to_have_value(samples[code])
            page.screenshot(path=str(output / f'create-lyrics-{width}-{direction}.png'), full_page=True)
        next_step.click()
        expect(page.locator('[data-step="3"]')).to_be_visible()
        next_step.click()
        next_step.click()
        expect(page.locator('[data-step="5"]')).to_be_visible()
        tags = page.locator('[data-length-tag]')
        hints = page.locator('[data-length-description]')
        if code == 'ps':
            expect(tags).to_have_text(['Short', 'Short song', 'Full song'])
            expect(hints).to_have_text(['Short and clear.', 'A little more room for your words.', 'A full song with room to unfold.'])
            expect(tags.nth(0)).to_have_css('color', 'rgb(147, 230, 176)')
            expect(tags.nth(1)).to_have_css('color', 'rgb(255, 207, 128)')
            expect(tags.nth(2)).to_have_css('color', 'rgb(255, 207, 128)')
            expect(page.locator('#create-v2-pashto-notice')).to_have_count(0)
            expect(page.locator('input[name="song_length"][value="30"]')).to_be_checked()
            page.screenshot(path=str(output / f'create-pashto-length-{width}-{direction}.png'), full_page=True)
        elif code == 'ur':
            expect(tags).to_have_text(['Short', 'Short song', 'Full song'])
            expect(hints).to_have_text(['Short and clear.', 'A little more room for your words.', 'A full song with room to unfold.'])
            expect(tags.nth(0)).to_have_css('color', 'rgb(147, 230, 176)')
            expect(tags.nth(1)).to_have_css('color', 'rgb(255, 207, 128)')
            expect(tags.nth(2)).to_have_css('color', 'rgb(255, 207, 128)')
            expect(page.locator('#create-v2-pashto-notice')).to_have_count(0)
            expect(page.locator('input[name="song_length"][value="30"]')).to_be_checked()
        else:
            expect(tags).to_have_text(standard_tags)
            expect(hints).to_have_text(standard_hints)
            expect(tags.nth(1)).to_have_css('color', 'rgb(240, 146, 79)')
            expect(page.locator('#create-v2-pashto-notice')).to_have_count(0)
            expect(page.locator('input[name="song_length"][value="30"]')).to_be_checked()
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        page.locator('[data-step-target="1"]').click()


URDU_POEM = '[Verse 1]\n' + '\n\n'.join(['یہ ایک خوبصورت شام ہے، اور چاند آسمان میں چمکا۔'] * 6)

def check_word_guidance(page, output, width, direction):
    page.locator('.create-v2__language-row:has(input[value="ur"])').click()
    page.locator('[data-choice=have]').click()
    editor = page.locator('#create-v2-lyrics')
    fit = page.locator('#create-v2-word-fit')
    warning = page.locator('#create-v2-word-warning')
    choose_longer = page.locator('#create-v2-choose-longer')
    next_step = page.locator('#create-v2-next')

    editor.fill('دل ' * 151)
    expect(fit).to_have_text('151 words · long even for a 3-minute song')
    editor.fill(URDU_POEM)
    expect(fit).to_have_text('60 words · good for a 3-minute song')
    next_step.click()
    # Exercise word guidance without the separate ghazal omission question.
    page.locator('[data-style-choice="pop"]').click()
    next_step.click()
    next_step.click()
    expect(page.locator('input[name="song_length"][value="180"]')).to_be_checked()
    expect(warning).to_be_hidden()
    page.locator('.create-v2__option-card:has([value="60"])').click()
    expect(warning).to_be_visible()
    expect(warning.locator('[role="status"]')).to_contain_text('Lines left out: 1.')
    expect(choose_longer).to_have_text('Choose 3 minutes')
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
    page.screenshot(path=str(output / f'create-word-guidance-{width}-{direction}.png'), full_page=True)

    # The advisory never stops the wizard.
    next_step.click()
    expect(page.locator('[data-step="6"]')).to_be_visible()
    page.locator('[data-step-target="5"]').click()
    page.locator('#create-v2-shorten-lyrics').click()
    expect(editor).to_be_focused()
    expect(editor).to_have_value(URDU_POEM)

    page.locator('[data-step-target="5"]').click()
    page.locator('.create-v2__option-card:has([value="30"])').click()
    expect(warning.locator('[role="status"]')).to_have_text('Lines left out: 3.')
    expect(choose_longer).to_have_text('Choose 60 seconds')
    choose_longer.click()
    expect(page.locator('input[name="song_length"][value="60"]')).to_be_checked()
    choose_longer.click()
    expect(page.locator('input[name="song_length"][value="180"]')).to_be_checked()
    expect(warning).to_be_hidden()

    page.locator('[data-step-target="2"]').click()
    editor.fill('\n'.join([' '.join(['دل'] * 8)] * 5 + [' '.join(['دل'] * 7)]))
    expect(fit).to_have_text('47 words · good for a 60-second song')
    page.locator('[data-step-target="5"]').click()
    expect(page.locator('input[name="song_length"][value="180"]')).to_be_checked()
    expect(warning).to_be_hidden()
    page.locator('.create-v2__option-card:has([value="60"])').click()
    expect(warning).to_be_hidden()

    page.locator('[data-step-target="2"]').click()
    page.locator('[data-change-choice]').click()
    page.locator('[data-choice=write]').click()
    page.locator('#create-v2-topic').fill('Synthetic evening scene')
    page.locator('#create-v2-next').click()
    expect(editor).to_have_value(URDU_POEM)
    expect(fit).to_have_text('60 words · good for a 3-minute song')

    # Reload using the Create markup rendered after the Admin save.
    page.evaluate('sessionStorage.clear()')
    page.goto('https://language.test/create?word-limits=custom')
    page.locator('.create-v2__language-row:has(input[value="ur"])').click()
    page.locator('[data-choice=have]').click()
    editor.fill(URDU_POEM)
    expect(fit).to_have_text('60 words · good for a 60-second song')
    for _ in range(3):
        next_step.click()
    expect(page.locator('input[name="song_length"][value="60"]')).to_be_checked()
    expect(warning).to_be_hidden()


try:
    html = Path(sys.argv[1]).read_text()
    public = Path('public').resolve()
    output = Path(sys.argv[2])
    custom_html = (Path(sys.argv[1]).parent / 'create-custom-word-limits.html').read_text()
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=os.environ.get('SHRANG_BROWSER_EXECUTABLE', '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell'), headless=True, args=['--no-sandbox', '--disable-gpu'])
        for width in [390, 1440]:
            for direction in ['ltr', 'rtl']:
                context = browser.new_context(viewport={'width': width, 'height': 1000})
                page = context.new_page()
                errors = []
                page.on('pageerror', lambda e: errors.append(type(e).__name__))
                def route(r):
                    url = urlsplit(r.request.url)
                    path = url.path
                    if url.hostname == 'fonts.googleapis.com':
                        r.fulfill(status=200, content_type='text/css', body='@font-face { font-family: Vazirmatn; src: url(https://language.test/fonts/reels/Vazirmatn.ttf); font-weight: 100 900; }')
                        return
                    if path == '/create/lyrics/language' and r.request.method == 'POST':
                        language = r.request.post_data_json['language']
                        r.fulfill(json={'language': language, 'ask': False})
                        return
                    if path == '/create/lyrics' and r.request.method == 'POST':
                        r.fulfill(json={'lyrics': URDU_POEM})
                        return
                    if r.request.method == 'POST':
                        r.fulfill(status=200, content_type='application/json', body='{}'); return
                    if path == '/create':
                        body = custom_html if url.query == "word-limits=custom" else html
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
                page.evaluate("document.fonts.load('650 16px Vazirmatn', 'پښتو')")
                measurements = page.evaluate('''() => [...document.querySelectorAll('.create-v2__language-row')].map(row => {
                    const hidden = row.hidden; row.dataset.layoutWasHidden = String(hidden); row.hidden = false;
                    const native = row.querySelector('.create-v2__language-native');
                    const english = row.querySelector('.create-v2__language-english');
                    const textRect = node => { const range = document.createRange(); range.selectNodeContents(node); return range.getBoundingClientRect(); };
                    const n = textRect(native), e = textRect(english), c = row.querySelector('.create-v2__check').getBoundingClientRect(), r = row.getBoundingClientRect();
                    return {code:row.querySelector('input').value, rowDir:getComputedStyle(row).direction, nameDir:getComputedStyle(native).direction, nativeDir:native.getAttribute('dir'), englishHidden:english.hidden, duplicate:native.textContent === english.textContent, left:n.left-r.left, padding:parseFloat(getComputedStyle(row).paddingLeft), nativeRight:n.right, englishLeft:e.left, englishRight:e.right, checkLeft:c.left, checkGap:r.right-c.right};
                })''')
                assert len(measurements) == 13
                for item in measurements:
                    assert item['rowDir'] == 'ltr' and item['nativeDir'] == item['nameDir'], item['code']
                    assert abs(item['left']-item['padding']) < 2, item['code']
                    assert item['englishHidden'] == item['duplicate'], item['code']
                    if item['englishHidden']:
                        assert item['nativeRight'] < item['checkLeft'], item['code']
                    else:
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
                    page.locator('[data-choice=have]').click()
                    expect(page.locator('#create-v2-wizard > [data-step="2"]')).to_be_visible()
                    expect(page.locator('#create-v2-selected-language')).to_have_attribute('data-language', code)
                    page.locator('[data-step-target="1"]').click()
                    page.locator('#create-v2-language-search').fill('')
                check_song_details(page, languages, output, width, direction)
                check_word_guidance(page, output, width, direction)
                assert not errors
                print(f'PASS {width}/{direction}: all 13 language rows native-left/check-right with distinct translations only; native RTL retained; Arabic/Dari/Farsi/Urdu/Pashto search and selection; lyrics chip and draft preservation; Pashto/Urdu/English lengths; word count, advisory, draft and Admin limit; no overflow/JS exceptions')
                context.close()
        browser.close()
except Exception as e:
    print('FAIL Create language layout: '+type(e).__name__+((': '+str(e)) if isinstance(e, AssertionError) else ''))
    raise SystemExit(1)
