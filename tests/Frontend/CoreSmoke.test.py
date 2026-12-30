"""Whole-product smoke against the isolated PHP HTTP server, using real forms/cookies/media.
No production origin or payment/AI endpoint is allowed. Prints one PASS/FAIL per item/width.
"""
import argparse
import json
import os
import re
import sys
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect

parser = argparse.ArgumentParser()
parser.add_argument('origin')
args = parser.parse_args()
assert urlsplit(args.origin).hostname == '127.0.0.1'
results = []
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get('SHRANG_BROWSER_EXECUTABLE', '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell'), headless=True, args=['--no-sandbox','--disable-gpu'])
    for width in [390,1440]:
        context = browser.new_context(viewport={'width':width,'height':1000}, accept_downloads=True)
        context.add_init_script('window.smokeClipboard=[];Object.defineProperty(navigator,"clipboard",{value:{writeText:async value=>window.smokeClipboard.push(value)}})')
        errors, documents, state = [], [], {}
        def attach(page):
            page.on('pageerror', lambda e: errors.append(('javascript',str(e).splitlines()[0])))
            page.on('console', lambda m: errors.append(('console',m.text)) if m.type=='error' else None)
            page.on('response', lambda r: documents.append(r.status) if r.request.resource_type=='document' and r.status not in [301,302,303,307,308] else None)
        context.on('page',attach)
        def outbound(r):
            if r.request.url.startswith(args.origin+'/'): r.continue_();return
            host=urlsplit(r.request.url).hostname or ''
            # Fonts, signup widget and client analytics stay inside the browser harness.
            if host in ['fonts.googleapis.com','fonts.gstatic.com']:
                r.fulfill(status=200,content_type='text/css',body='');return
            if host == 'www.googletagmanager.com':
                r.fulfill(status=200,content_type='application/javascript',body='');return
            if host == 'challenges.cloudflare.com' and urlsplit(r.request.url).path == '/turnstile/v0/api.js':
                r.fulfill(status=200, content_type='application/javascript', body='');return
            errors.append(('external','Unexpected outbound transport blocked'))
            r.abort()
        context.route('**/*',outbound)
        page=context.new_page();page.set_default_timeout(8000)
        def visit(path):
            response=page.goto(args.origin+path,wait_until='domcontentloaded')
            assert response and response.status==200, f'Page HTTP {response.status if response else "missing"}'
        def item(name,action):
            before=len(errors);doc=len(documents)
            try:
                action()
                page.wait_for_timeout(100)
                assert all(code==200 for code in documents[doc:]), 'A document did not return HTTP 200'
                assert len(errors)==before, 'JavaScript/console/network error: '+str(errors[before:])[:250]
                results.append({'width':width,'item':name,'result':'PASS'})
                print(f'PASS {width}: {name}',flush=True)
            except Exception as e:
                details = str(e).splitlines() or [type(e).__name__]
                locator = next((line.strip() for line in details if 'locator(' in line or 'get_by_role(' in line), '')
                obstruction = next((line.strip() for line in details if 'intercepts pointer events' in line), '')
                reason=re.sub(r'https?://\S+','[url]',details[0] + ' ' + locator + ' ' + obstruction)[:400]
                if 'cover → progress' in name:
                    diagnostic = page.locator('[data-cover-submit]')
                    if diagnostic.count():
                        reason += ' [New cover: ' + diagnostic.evaluate("el => JSON.stringify({hidden:el.hidden,disabled:el.disabled})") + ']'
                if page.locator('#shrang-progress').count():
                    reason += ' [progress: '+page.locator('[data-title]').inner_text()+']'
                results.append({'width':width,'item':name,'result':'FAIL','reason':reason})
                print(f'FAIL {width}: {name} — {reason}',flush=True)
                if os.environ.get('SHRANG_CORE_SMOKE_FAIL_FAST') == '1': sys.exit(1)
        def login(email=None):
            visit('/login')
            page.locator('input[name=email]').fill(email or os.environ['SHRANG_SMOKE_USER'])
            page.locator('input[name=password]').fill('Smoke-password-2026')
            page.locator('form button[type=submit]').click()
            page.wait_for_url('**/create')
            expect(page.locator('#create-v2')).to_be_visible()
        def check_homepage_controls(member):
            orange = 'rgb(232, 115, 42)'
            expect(page.locator('#sh-nav .sh-nav__logo')).to_be_visible()
            expect(page.locator('#sh-lang-btn')).to_have_count(0)
            expect(page.locator('.pub-footer__langs')).to_have_count(0)
            if width == 390:
                if member:
                    expect(page.locator('.sh-bottom-nav a').first).to_be_visible()
                    expect(page.locator('#sh-avatar-btn')).to_have_css('background-color', orange)
                else:
                    menu = page.get_by_role('button', name='Menu', exact=True)
                    expect(menu).to_be_visible()
                    assert menu.bounding_box()['height'] >= 44, 'Guest menu touch target is too short'
                    menu.click()
                    drawer = page.locator('#sh-drawer')
                    expect(drawer).to_have_class(re.compile('open'))
                    expect(drawer.get_by_role('link', name='Start Free')).to_have_css('background-color', orange)
                    expect(drawer.get_by_role('link', name='Log in')).to_be_in_viewport()
                    menu.click()
            else:
                expect(page.locator('#sh-nav .sh-nav__links a').first).to_be_visible()
                if not member:
                    expect(page.locator('#sh-nav .sh-btn--primary')).to_have_css('background-color', orange)

            if not member:
                expect(page.locator('.home-hero__cta')).to_have_css('background-color', orange)
                expect(page.locator('.home-pricing__free .sh-btn--primary')).to_have_css('background-color', orange)
            expect(page.locator('.home-hero__actions .home-hero__ghost')).to_have_css('border-top-style', 'solid')
            expect(page.locator('.ws-public .ws-play').first).to_be_visible()
            for selector in ['#examples .home-section__more a', '#how .home-section__more a',
                             '.home-lang', '.home-pricing + div a']:
                links = page.locator(selector)
                assert links.count() > 0, selector
                for link in links.all():
                    expect(link).to_be_visible()
                    expect(link).to_have_css('border-top-style', 'solid')
            for link in page.locator('.pub-footer a').all():
                expect(link).to_be_visible()
                assert link.bounding_box()['height'] >= 44, 'Footer link touch target is too short'

            section = page.locator('.home-cta-section')
            button = section.get_by_role('link', name='Create a song', exact=True)
            expect(button).to_be_visible()
            expect(button).to_have_attribute('href', re.compile(r'/create$' if member else r'/register$'))
            page.mouse.move(0, 0)
            expect(button).to_have_css('background-color', orange)
            bounds = button.bounding_box()
            assert bounds['height'] >= 56, 'Final CTA must be at least 56 px high'
            assert abs(bounds['x'] + bounds['width'] / 2 - width / 2) <= 1, 'Final CTA is not centered'
            assert button.evaluate('(link) => parseFloat(getComputedStyle(link).borderTopLeftRadius)') > 0, 'Final CTA has square corners'
            button.hover()
            expect(button).not_to_have_css('background-color', orange)
            button.focus()
            page.keyboard.press('Tab')
            page.keyboard.press('Shift+Tab')
            expect(button).to_be_focused()
            expect(button).to_have_css('outline-style', 'solid')
            page.evaluate('window.scrollTo({top: 0, behavior: "instant"})')

        def homepage_and_login():
            visit('/')
            expect(page.get_by_role('heading', name='Turn your words into a song', exact=True)).to_be_visible()
            expect(page.locator('.home-hero__languages')).to_have_count(0)
            actions = page.locator('.home-hero__actions')
            signup = actions.get_by_role('link', name='Create a song', exact=True)
            examples = actions.get_by_role('link', name='Hear examples', exact=True)
            expect(actions.get_by_role('link')).to_have_count(2)
            expect(signup).to_have_attribute('href', re.compile(r'/register$'))
            expect(examples).to_have_attribute('href', '#examples')
            expect(signup).to_be_in_viewport(ratio=1)
            expect(examples).to_be_in_viewport(ratio=1)
            if width == 390:
                page.set_viewport_size({'width': 320, 'height': 480})
                expect(signup).to_be_in_viewport(ratio=1)
                expect(examples).to_be_in_viewport(ratio=1)
                page.screenshot(path=str(Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / 'homepage-guest-320.png'))
                page.set_viewport_size({'width': width, 'height': 1000})
            expect(page.locator('[data-home-suggestion]')).to_have_count(0)
            expect(page.locator('video, audio, #hero-sound, [data-bed-home]')).to_have_count(0)
            wave = page.locator('.home-hero__waveform')
            expect(wave.locator('.home-hero__bar').first).to_have_css('animation-name', 'home-hero-wave')
            page.emulate_media(reduced_motion='reduce')
            expect(wave.locator('.home-hero__bar').first).to_have_css('animation-name', 'none')
            page.emulate_media(reduced_motion='no-preference')
            expect(wave.locator('.home-hero__bar').first).to_have_css('animation-name', 'home-hero-wave')
            examples.click()
            assert urlsplit(page.url).fragment == 'examples'
            expect(page.locator('#examples')).to_be_in_viewport()
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            check_homepage_controls(member=False)
            page.screenshot(path=str(Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'homepage-guest-{width}.png'), full_page=True)
            login()
            visit('/')
            expect(actions.get_by_role('link')).to_have_count(2)
            create_new = actions.get_by_role('link', name='Create a song', exact=True)
            my_clips = actions.get_by_role('link', name='My Clips', exact=True)
            expect(create_new).to_be_visible()
            expect(my_clips).to_be_visible()
            expect(create_new).to_have_attribute('href', re.compile(r'/create$'))
            expect(my_clips).to_have_attribute('href', re.compile(r'/dashboard$'))
            check_homepage_controls(member=True)
            page.screenshot(path=str(Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'homepage-member-{width}.png'), full_page=True)
            assert context.request.get(args.origin+'/__smoke/home-urdu/1').ok
            visit('/')
            page.locator('#song-languages a[data-locale="ur"]').click()
            expect(page.locator('#song-languages a[aria-current="page"]')).to_have_attribute('data-locale', 'ur')
        def footer_layout(name):
            footer = page.locator('footer.pub-footer')
            expect(footer).to_have_count(1)
            expect(footer.get_by_role('link', name='How it works')).to_have_attribute('href', '/#how')
            expect(footer).to_contain_text('Turn your words into songs, in your language.')
            assert footer.locator('img').evaluate('img => img.complete && img.naturalWidth > 0')
            for link in footer.get_by_role('link').all():
                expect(link).to_be_visible()
                assert link.bounding_box()['height'] >= 44
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            target = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'footer-{name}-{width}.png'
            footer.screenshot(path=str(target), animations='disabled')
        def homepage_footer():
            visit('/')
            expect(page.locator('#how')).to_be_visible()
            footer_layout('home')
        def content_layout(name):
            visit('/'+name)
            main = page.locator('main')
            expect(main.locator('h1')).to_be_visible()
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'Page overflows the viewport'
            if name in ['about', 'terms', 'privacy']:
                content = main.locator('.sh-content-page')
                expect(content.locator('.sh-content-page__intro h1')).to_be_visible()
                cards = content.locator('section.sh-card')
                expect(cards).to_have_count({'about': 5, 'terms': 13, 'privacy': 9}[name])
                assert content.bounding_box()['width'] <= 721
                assert content.evaluate('node => parseFloat(getComputedStyle(node).paddingInlineStart)') >= 16
                metrics = content.evaluate("""node => {
                    const cards = [...node.querySelectorAll('section.sh-card')];
                    const heading = cards[0].querySelector('h2');
                    const paragraph = cards[0].querySelector('p, li');
                    const css = getComputedStyle(paragraph);
                    return {
                        sectionGap: cards[1].getBoundingClientRect().top - cards[0].getBoundingClientRect().bottom,
                        paragraphGap: paragraph.getBoundingClientRect().top - heading.getBoundingClientRect().bottom,
                        lineHeight: parseFloat(css.lineHeight) / parseFloat(css.fontSize),
                    };
                }""")
                assert metrics['sectionGap'] >= 31
                assert metrics['paragraphGap'] >= 10
                assert metrics['lineHeight'] >= 1.69
                expect(content.locator('li').first).to_be_visible()
                if name in ['terms','privacy']:
                    expect(content).to_contain_text('Last updated: December 21, 2026' if name == 'terms' else 'Last updated: December 2026')
                if name == 'privacy':
                    expect(cards.nth(1)).to_contain_text('Shrang staff may view and listen to your creations, including private ones')
            elif name == 'help':
                expect(main.locator('.help-search')).to_be_visible()
                assert main.locator('.help-grid .sh-card').count() >= 5
            if name == 'about':
                headings = main.locator('section.sh-card h2')
                expect(headings.nth(1)).to_have_text('Made for many languages')
                expect(headings.nth(2)).to_have_text('What we believe')
                expect(main).not_to_contain_text('Shrang is a Pashto word')
                footer_layout(name)
            target = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'content-{name}-{width}.png'
            page.screenshot(path=str(target), full_page=True, animations='disabled')
        assert context.request.get(args.origin+'/__smoke/legal/1').ok
        item('homepage footer layout and screenshot', homepage_footer)
        for page_name in ['about','terms','privacy','help']:
            item(f'{page_name} content layout and screenshot', lambda name=page_name: content_layout(name))
        assert context.request.get(args.origin+'/__smoke/legal/0').ok
        item('login and English homepage (guest and member)', homepage_and_login)
        assert context.request.get(args.origin+'/__smoke/home-urdu/0').ok
        title=f'Core song {width}'
        def create_song():
            visit('/create');page.evaluate('sessionStorage.clear()');page.reload()
            expect(page.locator('[data-step="1"]')).to_be_visible()
            page.locator('#create-v2-next').click()
            expect(page.locator('[data-choice]:visible')).to_have_count(3)
            page.locator('[data-choice="write"]').click()
            expect(page.locator('#create-v2 .create-v2__lyrics-tabs')).to_have_count(0)
            page.locator('[data-change-choice]').click()
            page.locator('[data-choice="have"]').click()
            expect(page.locator('[data-step="2"]')).to_be_visible()
            evidence = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            def shot(name):
                page.screenshot(path=str(evidence / f'create-{name}-{width}.png'), animations='disabled')
            editor = page.locator('#create-v2-lyrics')
            idea_hint = page.locator('#create-v2-lyrics-idea')
            poem_hint = page.locator('#create-v2-idea-poem')
            lang_hint = page.locator('#create-v2-mismatch')
            request = 'یو ماشومه لس کلنه کیږي . د زوکړې د کلیزې په اړه یې یوه ښایسته سندره ولیکه. نوم زرغونه دی'
            poem = 'ښکلی سهار راغی\nژوند نوی رنګ لري\nهيله راسره ده'
            checks = []
            def classify(route):
                text = route.request.post_data_json['text']
                checks.append(text)
                label = 'idea' if text == request else 'lyrics' if text == poem else 'unsure'
                route.fulfill(json={'intent': label})
            pattern = '**/create/lyrics/intent'
            page.route(pattern, classify)
            page.locator('[data-edit-step="1"]').first.click()
            page.locator('label:has(input[name="language"][value="ps"])').click()
            for sample in ['dd', 'ورو ورو سپوږمۍ راخېژي', 'ښکلی سهار راغی\nژوند', poem]:
                editor.fill(sample)
                expect(idea_hint).to_be_hidden()
                expect(lang_hint).to_be_hidden()
                page.locator('#create-v2-next').click()
                expect(page.locator('[data-step="3"]')).to_be_visible()
                page.locator('#create-v2-prev').click()
                assert checks == []
            editor.fill('یہ لڑکا آج گھر میں ایک نیا گانا لکھے گا۔')
            expect(lang_hint).to_be_hidden()
            expect(lang_hint).to_have_count(0)
            expect(page.locator('[name="language"]:checked')).to_have_value('ps')
            shot('language')
            editor.fill('Create a super hit Pakistani Pashto birthday song for my friend.')
            expect(lang_hint).to_be_hidden()
            expect(lang_hint).to_have_count(0)
            expect(page.locator('[name="language"]:checked')).to_have_value('ps')
            shot('script')
            editor.fill(request)
            expect(idea_hint).to_be_hidden()
            assert checks == []
            page.locator('#create-v2-next').click()
            expect(idea_hint).to_be_visible()
            shot('idea')
            page.locator('#create-v2-keep-lyrics').click()
            expect(page.locator('[data-step="3"]')).to_be_visible()
            page.locator('#create-v2-prev').click()
            page.locator('#create-v2-next').click()
            expect(page.locator('[data-step="3"]')).to_be_visible()
            assert checks == []
            page.locator('#create-v2-prev').click()
            page.locator('[data-change-choice]').click()
            page.locator('[data-choice=write]').click()
            poem += '\nباد بیا راسره دی'
            page.locator('#create-v2-topic').fill(poem)
            expect(poem_hint).to_be_hidden()
            page.locator('#create-v2-next').click()
            expect(poem_hint).to_be_visible()
            shot('poem')
            page.locator('#create-v2-use-poem').click()
            expect(editor).to_have_value(poem)
            assert checks == []
            page.unroute(pattern, classify)
            page.locator('[data-edit-step="1"]').first.click()
            page.locator('label:has(input[name="language"][value="en"])').click()
            editor.fill('Birthday wishes for the morning\nLet the candles shine tonight')
            tag = page.locator('[data-step="2"] [data-occasion-tag]')
            expect(tag).to_contain_text('Birthday')
            shot('occasion')
            tag.get_by_role('button', name='Remove occasion').click()
            expect(tag).to_be_hidden()
            screenshot_dir = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            page.locator('[data-change-choice]').click()
            page.locator('[data-choice=have]').click()
            help_line = page.locator('#create-v2-lyrics-language-help')
            expect(help_line).to_have_text('These exact words will be sung. Put each line on its own line.')
            expect(page.locator('#create-v2-lyrics')).to_be_visible()
            expect(page.locator('#create-v2-topic')).to_be_hidden()
            page.screenshot(path=str(screenshot_dir / f'lyrics-have-{width}.png'))
            editor.fill('')
            page.locator('[data-change-choice]').click()
            page.locator('[data-choice=write]').click()
            write_button = page.locator('#create-v2-next')
            expect(write_button).to_have_accessible_name('Continue')
            expect(page.locator('#create-v2-write')).to_be_hidden()
            page.locator('#create-v2-topic').fill('')
            write_button.click()
            expect(page.locator('#create-v2-writer')).to_be_visible()
            expect(page.locator('#create-v2-writer-error')).to_have_text('Write a few words about your song first.')
            expect(page.locator('#create-v2-topic')).to_be_focused()
            expect(page.locator('#create-v2-lyrics-error')).to_be_hidden()
            expect(help_line).to_have_text("A short idea, not a full poem.")
            expect(page.locator('#create-v2-lyrics')).to_be_hidden()
            expect(page.locator('#create-v2-topic')).to_be_visible()
            page.screenshot(path=str(screenshot_dir / f'lyrics-write-{width}.png'))
            page.evaluate('''() => {
                const fetch = window.fetch;
                window.fetch = (url, ...args) => String(url).endsWith('/create/lyrics')
                    ? new Promise(resolve => {
                        window.finishSmokeLyrics = () => {
                            window.fetch = fetch;
                            resolve(new Response('{}', {status:503}));
                        };
                    })
                    : fetch(url, ...args);
            }''')
            page.locator('#create-v2-topic').fill('A synthetic birthday idea')
            write_button.click()
            expect(write_button).to_be_disabled()
            expect(write_button).to_have_accessible_name('Writing your lyrics…')
            expect(page.locator('#writer-progress[open]')).to_be_visible()
            expect(page.locator('#writer-progress .shrang-progress__stages li')).to_have_count(3)
            expect(page.locator('#create-v2-writer-wait')).to_have_text('This can take up to a minute for longer songs.')
            page.screenshot(path=str(screenshot_dir / f'lyrics-waiting-{width}.png'))
            page.evaluate('window.finishSmokeLyrics()')
            expect(page.locator('#writer-progress')).to_be_hidden()
            retry = page.locator('#create-v2-writer-error button')
            expect(retry).to_have_text('Try again')
            expect(write_button).to_be_enabled()
            expect(write_button).to_have_accessible_name('Continue')
            page.route('**/create/lyrics', lambda route: route.fulfill(json={'lyrics': 'Synthetic words for testing'}), times=1)
            retry.click()
            expect(page.locator('#writer-progress')).to_be_hidden()
            expect(editor).to_have_value('Synthetic words for testing')
            expect(page.locator('#create-v2-write')).to_have_text('Write again')
            expect(write_button).to_have_accessible_name('Next')
            write_button.click()
            expect(page.locator('[data-step="3"]')).to_be_visible()
            page.locator('#create-v2-prev').click()
            expect(page.locator('#create-v2-writer')).to_be_visible()
            page.locator('[data-change-choice]').click()
            page.locator('[data-choice=have]').click()
            expect(help_line).to_have_text('These exact words will be sung. Put each line on its own line.')
            short_lyrics = 'A synthetic song about winter light\nA new beginning shining bright'
            longer_lyrics = '\n\n'.join([short_lyrics] * 3)
            page.locator('#create-v2-lyrics').fill(longer_lyrics)
            page.locator('#create-v2-next').click()
            page.locator('[data-style-choice=""]').click()
            page.locator('#create-v2-next').click()
            page.locator('.create-v2__voice-card:has([value="no_preference"])').click()
            expect(page.locator('input[name="song_length"][value="60"]')).to_be_checked()
            page.locator('.create-v2__option-card:has([value="30"])').click()
            expect(page.locator('#create-v2-word-warning-text')).to_have_text('Lines left out: 2.')
            page.get_by_role('button', name='Choose 60 seconds', exact=True).click()
            expect(page.locator('input[name="song_length"][value="60"]')).to_be_checked()
            page.locator('.create-v2__option-card:has([value="30"])').click()
            page.get_by_role('button', name='Shorten lyrics', exact=True).click()
            expect(page.locator('#create-v2-lyrics')).to_be_focused()
            page.locator('#create-v2-lyrics').fill(short_lyrics)
            page.locator('[data-step-target="5"]').click()
            expect(page.locator('input[name="song_length"][value="30"]')).to_be_checked()
            page.locator('#create-v2-next').click()
            page.locator('#create-v2-more-options summary').click()
            page.locator('#create-v2-title').fill(title)
            expect(page.locator('[data-review-value="lyrics"]')).to_contain_text('A synthetic song')
            choice = page.locator('[data-song-choice]')
            expect(choice.locator(':checked')).to_have_count(0)
            page.locator('#create-v2-song-submit').click()
            expect(choice.locator('[role=alert]')).to_be_visible()
            choice.evaluate("el => el.scrollIntoView({block:'center', behavior:'instant'})")
            choice.screenshot(path=str(Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'choice-{width}.png'))
            page.locator('input[name="visibility"][value="private"]').check()
            page.locator('#create-v2-song-submit').click()
            page.wait_for_url('**/progress/*')
            expect(page.locator('#shrang-progress')).to_be_visible()
        item('Create v2 full flow + submit',create_song)
        def ready():
            expect(page.locator('[data-title]')).to_contain_text('ready',timeout=25000)
            page.wait_for_url(re.compile(r'/studio/[^/#?]+(?:#.*)?$'),timeout=10000)
            expect(page.locator('#studio-main-asset')).to_be_visible()
            state['studio']=urlsplit(page.url).path
        def open_while_cover_pending():
            ready()
            widget = page.locator('[data-cover-widget]')
            placeholder = widget.locator('[data-cover-placeholder]')
            selected = widget.locator('[data-selected-cover]')
            expect(page.locator('#studioAudio')).to_be_attached()
            expect(placeholder.locator('[data-cover-placeholder-label]')).to_have_text('Your cover is being painted')
            expect(placeholder.locator('[data-cover-placeholder-label]')).to_be_visible()
            expect(placeholder).to_have_attribute('data-cover-shimmer', '')
            expect(widget.locator('[data-new-cover-form]')).to_have_attribute('hidden', '')
            expect(widget.locator('[data-cover-history]')).to_have_attribute('hidden', '')
            pending_html = page.content() if width == 390 else None
            origin = page.url
            evidence = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            if width == 390:
                widget.scroll_into_view_if_needed()
                expect(placeholder.locator('[data-cover-placeholder-label]')).to_be_in_viewport()
                page.screenshot(path=str(evidence / 'studio-cover-pending-390.png'))
            page.evaluate('window.studioBeforeCover = true')
            expect(selected).to_be_visible(timeout=15000)
            expect(widget.locator('[data-cover-ready]')).to_have_text('Cover ready')
            expect(selected).to_have_css('animation-name', 'studio-cover-fade')
            assert page.evaluate('window.studioBeforeCover === true'), 'Studio reloaded while the cover was arriving'
            if width == 390:
                page.screenshot(path=str(evidence / 'studio-cover-ready-390.png'))
                page.emulate_media(reduced_motion='reduce')
                expect(selected).to_have_css('animation-name', 'none')
                page.emulate_media(reduced_motion='no-preference')
                failed = context.new_page()
                try:
                    failed.route(origin, lambda route: route.fulfill(status=200, content_type='text/html', body=pending_html))
                    failed.route('**/studio/clip-status/**', lambda route: route.fulfill(json={'song_cover': {
                        'current': None, 'candidate': None, 'versions': [], 'cost': 3, 'spendable': 10,
                        'automatic_pending': False, 'active': False, 'automatic_failed': True, 'can_make_free': True,
                    }}))
                    failed.goto(origin)
                    expect(failed.locator('[data-cover-failed]')).to_have_text("Cover couldn't be made — tap New cover to try again")
                    failed.locator('[data-change-card="studio-cover"]').click()
                    retry = failed.locator('[data-free-cover]')
                    expect(retry.get_by_role('button', name='New cover')).to_be_visible()
                    expect(retry).to_have_attribute('action', re.compile(r'/cover/automatic$'))
                finally:
                    failed.close()
        item('progress ready + automatic Studio open before cover',open_while_cover_pending)
        def play(target=page):
            audio = target.locator('#studioAudio')
            controls = target.locator('[data-media-controls="studioAudio"]')
            seek = controls.get_by_role('slider')
            target.wait_for_function("document.getElementById('studioAudio')?.duration > 0")
            assert seek.evaluate("el => getComputedStyle(el).direction") == 'ltr'
            if width == 390:
                seek.scroll_into_view_if_needed()
                box = seek.bounding_box()
                touch = context.new_cdp_session(target)
                touch.send('Input.dispatchTouchEvent', {
                    'type':'touchStart', 'touchPoints':[{'x':box['x'] + box['width'] / 2, 'y':box['y'] + box['height'] / 2}],
                })
                touch.send('Input.dispatchTouchEvent', {'type':'touchEnd', 'touchPoints':[]})
                touch.detach()
                target.wait_for_function("() => { const a = document.getElementById('studioAudio'); return a.currentTime > 0 && a.currentTime < a.duration; }")
            seek.click(position={'x': 20, 'y': 10})
            seek.press('ArrowRight')
            assert audio.evaluate('a => a.currentTime === a.duration')
            controls.get_by_role('button', name='Back 10 seconds').click()
            assert audio.evaluate('a => a.currentTime < a.duration')
            controls.get_by_role('button', name='Play', exact=True).click()
            target.wait_for_function("!document.getElementById('studioAudio').paused")
            controls.get_by_role('button', name='Pause', exact=True).click()
            target.wait_for_function("document.getElementById('studioAudio').paused")
        item('Studio song playback and keyboard seeking', play)

        def download():
            with page.expect_download() as event:
                page.get_by_role('link',name='Download song (MP3)', exact=True).click()
            result=event.value
            assert result.failure() is None
            file=result.path();assert file and file.stat().st_size>1000
        item('Download song (MP3)',download)

        def rename_and_copy():
            page.get_by_role('button', name='Rename song', exact=True).click()
            renamed = 'د ستورو سندره' if width == 390 else title
            page.locator('#song-title').fill(renamed)
            page.locator('#song-title-form').get_by_role('button', name='Save Name').click()
            expect(page.locator('h1')).to_have_text(renamed)
            page.get_by_role('button',name='Copy lyrics',exact=True).click()
            expect(page.locator('[data-lyrics-copied]')).to_be_visible()
            assert 'A synthetic song' in page.evaluate('window.smokeClipboard.at(-1)')
            expect(page.locator('[data-media-tab]')).to_have_count(0)
            expect(page.locator('#studioAudio')).to_be_attached()
            expect(page.get_by_role('link',name='Make a reel · Free')).to_have_count(1)
            expect(page.get_by_role('link', name='Download song (MP3)')).to_be_visible()
            page.get_by_role('button', name='Copy caption').click()
            expect(page.locator('[data-copy-caption]')).to_have_text('Copied')
            caption = page.evaluate('window.smokeClipboard.at(-1)')
            assert caption == renamed + '\nA new song made with Shrang · shrang.com\n#Shrang #EnglishMusic'
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            page.evaluate("window.scrollTo({top:0, behavior:'instant'})")
            if width == 1440:
                player = page.locator('[data-song-player]').bounding_box()
                identity_box = page.locator('.song-studio-identity').bounding_box()
                assert abs(player['width'] - 480) <= 1
                assert abs(identity_box['x'] - player['x']) <= 1
                assert identity_box['y'] > player['y'] + player['height']
            page.screenshot(path=str(Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'studio-without-reel-{width}.png'),full_page=True)
            expect(page.get_by_role('button', name=re.compile('New song from these words'))).to_have_count(0)
            expect(page.locator('[data-change-card="studio-audio-regenerate"]')).to_be_visible()
        item('Studio rename, lyric and caption copy, and separate version action',rename_and_copy)

        def private_studio():
            guest = browser.new_context(viewport={'width':width,'height':1000})
            guest.route('**/*',outbound); guest.on('page',attach)
            target = guest.new_page()
            target.goto(args.origin + state['studio'])
            assert urlsplit(target.url).path == '/login'
            audio_url = page.locator('#studioAudio').get_attribute('src')
            assert guest.request.get(audio_url).status == 404
            guest.close()
        item('Studio and private song file require the owner',private_studio)

        def retired_links():
            legacy_context = browser.new_context(viewport={'width':width, 'height':1000})
            legacy_context.route('**/*',outbound)
            target = legacy_context.new_page()
            response = target.goto(args.origin + '/s/01234567890123456789abcd')
            assert response.status == 404 and response.headers['x-robots-tag'] == 'noindex'
            expect(target.get_by_role('heading', name='This page or song is no longer available.')).to_be_visible()
            expect(target.locator('[data-missing-page]').get_by_role('link', name='Create a song')).to_have_attribute('href', re.compile('/create$'))
            assert target.locator('audio, video').count() == 0
            target.screenshot(path=str(Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'studio-old-link-{width}.png'))
            assert target.goto(args.origin + '/player/unlisted-song').status == 404
            expect(target.get_by_role('heading', name='This page or song is no longer available.')).to_be_visible()
            legacy_context.close()
            expect(page.get_by_role('button',name='Copy Link',exact=True)).to_have_count(0)
            expect(page.get_by_role('button',name='Open Player',exact=True)).to_have_count(0)
        item('Old share and non-Showcase player URLs show a private, noindex 404',retired_links)
        def open_change_card(panel_id):
            card = page.locator(f'[data-change-card="{panel_id}"]')
            expect(card).to_be_visible()
            card.evaluate("button => button.scrollIntoView({block:'center'})")
            if card.get_attribute('aria-expanded') != 'true':
                card.click()
            expect(card).to_have_attribute('aria-expanded', 'true')
            expect(page.locator('[data-change-panel]:visible')).to_have_count(1)
            expect(page.locator(f'#{panel_id}')).to_be_visible()
            return card

        def studio_picture(name):
            output = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            page.evaluate("window.scrollTo({top:0, behavior:'instant'})")
            page.screenshot(path=str(output / f'studio-{name}-{width}.png'), full_page=True)

        def regenerate():
            version = open_change_card('studio-audio-regenerate')
            expect(version).to_contain_text('Same lyrics, new music')
            expect(version).to_contain_text('6 credits')
            cards = [card.bounding_box() for card in page.locator('.song-improvements [data-change-card]').all()]
            assert len(cards) >= 2
            for above, below in zip(cards, cards[1:]):
                assert abs(above['width'] - below['width']) < 1
                assert abs(above['x'] - below['x']) < 1 and above['y'] + above['height'] <= below['y']
            secondary = page.get_by_role('link', name='Download song (MP3)')
            expect(secondary).to_have_css('color', 'rgb(245, 240, 232)')
            assert secondary.bounding_box()['height'] >= 48
            expect(page.locator('#studio-main-asset')).to_contain_text('30 seconds')
            studio_picture('new-version-open')
            regen_submit = page.locator('#audio-regeneration-open')
            regen_submit.evaluate("button => button.scrollIntoView({block:'center'})")
            expect(page.locator('#audio-regeneration-dialog')).to_have_count(0)
            expect(regen_submit).to_have_attribute('type', 'submit')
            expect(page.locator('#audio-regeneration-form [name=song_length]')).to_have_value('30')
            regen_submit.click()
            page.wait_for_url('**/progress/*')
            expect(page.locator('#shrang-progress')).to_be_visible()
            ready()
            play()
        item('regenerate audio → progress → ready',regenerate)
        def cover():
            open_change_card('studio-audio-regenerate')
            cover_card = open_change_card('studio-cover')
            expect(cover_card).to_contain_text('Paint another one or upload yours')
            expect(cover_card).to_contain_text('3 credits')
            expect(page.locator('#studio-audio-regenerate')).to_be_hidden()
            expect(page.locator('[data-cover-advanced] > summary')).to_have_text('Upload a cover')
            page.locator('[data-cover-advanced] > summary').click()
            studio_picture('new-cover-open')
            cover_submit = page.locator('[data-cover-submit]')
            expect(cover_submit).to_be_visible(timeout=20000)
            expect(cover_submit).to_be_enabled(timeout=20000)
            expect(page.locator('[data-selected-cover]')).to_be_visible()
            old_cover = page.locator('[data-selected-cover]').get_attribute('src')
            cover_submit.evaluate("button => button.scrollIntoView({block:'center'})")
            cover_submit.click()
            page.wait_for_url('**/progress/*')
            expect(page.locator('#shrang-progress')).to_be_visible()
            ready()
            assert urlsplit(page.url).fragment=='studio-cover', 'Cover progress did not return to the cover options'
            expect(page.locator('[data-cover-candidate]')).to_be_visible()
            assert page.locator('[data-selected-cover]').get_attribute('src') == old_cover, 'The selected cover changed before choosing a replacement'
            page.locator('[data-cover-candidate] form').last.locator('button').click()
            expect(page.locator('[data-cover-candidate]')).to_be_hidden()
            assert page.locator('[data-selected-cover]').get_attribute('src') == old_cover, 'The selected cover changed before choosing a replacement'
            advanced = page.locator('[data-cover-advanced]')
            expect(advanced).not_to_have_attribute('open', '')
            expect(advanced.locator('[data-cover-history] summary')).to_be_hidden()
            advanced.locator('summary').first.click()
            advanced.locator('[data-cover-history] summary').click()
            page.locator('[data-cover-history-list] form').first.locator('button').click()
            expect(page.locator('[data-selected-cover]')).to_be_visible()
            assert page.locator('[data-selected-cover]').get_attribute('src') != old_cover, 'Choosing the replacement did not update the selected cover'
            old_cover = page.locator('[data-selected-cover]').get_attribute('src')
            open_change_card('studio-cover')
            expect(cover_submit).to_be_enabled(timeout=20000)
            cover_submit.evaluate("button => button.scrollIntoView({block:'center'})")
            cover_submit.click()
            page.wait_for_url('**/progress/*'); ready()
            expect(page.locator('[data-cover-candidate]')).to_be_visible()
            assert page.locator('[data-selected-cover]').get_attribute('src') == old_cover, 'The selected cover changed before choosing a replacement'
            page.screenshot(path=str(Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'cover-candidate-{width}.png'),full_page=True)
            page.locator('[data-cover-candidate] form').first.locator('button').click()
            assert page.locator('[data-selected-cover]').get_attribute('src') != old_cover, 'Choosing the replacement did not update the selected cover'
            play()
        item('cover → progress → candidate; Use new / Keep old / history; playback',cover)
        def reel():
            page.locator('[data-open-reel]').click()
            flow = page.locator('[data-reel-flow]')
            flow.locator('[data-next]').click()
            flow.locator('[data-skip]').click()
            expect(flow.locator('[data-mode="brand"]')).to_have_attribute('aria-pressed', 'true')
            expect(flow.locator('.reel-marks .studio-reel-tile')).to_have_count(4)
            expect(flow.locator('.reel-lock')).to_have_count(3)
            expect(flow.locator('.reel-track span')).to_have_text(['Style', 'Words', 'Branding', 'Ready'])
            flow.locator('[data-prev]').click()
            flow.locator('[data-next]').click()
            flow.locator('[data-next]').click()
            expect(flow.locator('[data-summary]')).to_be_visible()
            page.locator('#studio-reel-creation form[action$="/reel"] button[type=submit]').first.click()
            page.wait_for_url('**/progress/*')
            expect(page.locator('#shrang-progress')).to_be_visible()
            ready()
            expect(page.locator('#audio-regeneration-form #audio-regeneration-open[type=submit]')).to_have_count(1)
            expect(page.locator('#audio-regeneration-dialog')).to_have_count(0)
            expect(page.get_by_role('link', name='Download reel (MP4)')).to_be_visible()
            reel_card = open_change_card('studio-reel-creation')
            expect(reel_card).to_contain_text('Pick a style or use your own video')
            expect(reel_card).to_contain_text('Free')
            expect(page.locator('#studio-reel-creation')).to_contain_text('10 reels per day')
            expect(page.locator('#studio-reel-creation')).to_contain_text('Shrang badge')
            expect(page.locator('#studio-reel-creation')).to_contain_text('No name')
            expect(page.locator('#studio-reel-creation')).to_contain_text('Choose a style')
            expect(flow.locator('button[type=submit]')).to_be_hidden()
            studio_picture('new-reel-open')
            builder = page.locator('#studio-reel-creation')
            assert builder.evaluate('node => node.matches(":modal") && node.scrollTop === 0')
            expect(builder.locator('[data-video-card]')).to_have_count(1)
            expect(builder.locator('.reel-menu')).to_have_count(0)
            builder.locator('[data-close-reel]').click()
            expect(builder).to_be_hidden()
            expect(page.locator('.reel-menu summary')).to_be_visible()
            screenshot_size = '390' if width == 390 else '1366x768'
            if width != 390:
                page.set_viewport_size({'width': 1366, 'height': 768})
            page.evaluate("window.scrollTo({top:0, behavior:'instant'})")
            back_link = page.locator('.studio-context__back')
            expect(back_link).to_have_css('border-top-width', '0px')
            assert back_link.bounding_box()['height'] >= 44

            def assert_round(button):
                box = button.bounding_box()
                assert abs(box['width'] - box['height']) < 1
                expect(button).to_have_css('border-top-left-radius', '50%')

            expect(page.locator('#studioAudio')).to_have_count(0)
            expect(page.locator('[data-media-tab]')).to_have_count(0)
            expect(page.get_by_text('REEL · 9:16', exact=True)).to_be_visible()
            expect(page.get_by_role('link', name='Download song (MP3)')).to_be_visible()
            # A separate version stays private, including after a reel is made.
            expect(page.get_by_role('button', name='Share', exact=True)).to_have_count(0)
            expect(page.locator('[data-copy-player]')).to_have_count(0)
            with page.expect_download() as download_event:
                page.locator('[data-download-reel]').click()
            reel_file = download_event.value
            assert reel_file.failure() is None and reel_file.path().stat().st_size > 1000
            expect(page.get_by_text('Vertical 9:16', exact=True)).to_be_visible()
            screenshot_dir = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            video = page.locator('#studioReelVideo')
            controls = page.locator('[data-media-controls="studioReelVideo"]')
            play_button = controls.get_by_role('button', name='Play', exact=True)
            fullscreen = controls.get_by_role('button', name='Full screen', exact=True)
            seek = controls.get_by_role('slider')
            page.wait_for_function("document.getElementById('studioReelVideo').videoWidth === 1080")
            page.evaluate("window.scrollTo({top:0, behavior:'instant'})")
            assert_round(play_button)
            assert page.evaluate("""() => {
                const frame = document.querySelector('[data-reel-frame]').getBoundingClientRect();
                const column = document.querySelector('[data-song-player]').getBoundingClientRect();
                const controls = document.querySelector('[data-reel-frame] [data-media-controls]').getBoundingClientRect();
                const centered = Math.abs(frame.left + frame.right - column.left - column.right) < 2;
                return Math.abs(frame.width / frame.height - 9 / 16) < 0.01
                    && centered && scrollY === 0
                    && (innerWidth < 721 || (frame.top >= 0 && frame.bottom <= innerHeight && controls.bottom <= innerHeight));
            }"""), 'The centered reel and controls must fit in the desktop viewport'
            page.screenshot(path=str(screenshot_dir / f'studio-reel-layout-{screenshot_size}.png'))
            seek.press('ArrowRight')
            assert video.evaluate('item => item.currentTime > 0')
            controls.get_by_role('button', name='Back 10 seconds').click()
            play_button.click()
            page.wait_for_function("!document.getElementById('studioReelVideo').paused")
            expect(controls.get_by_role('button', name='Pause', exact=True)).to_be_visible()
            expect(controls.locator('[data-pause-icon]')).to_be_visible()
            expect(controls.locator('[data-play-icon]')).to_be_hidden()
            targets = controls.locator('[data-skip], [data-play], [data-fullscreen]').all()
            boxes = [target.bounding_box() for target in targets]
            assert all(left['x'] + left['width'] <= right['x'] + 1 for left, right in zip(boxes, boxes[1:]))
            page.screenshot(path=str(screenshot_dir / f'studio-reel-playing-{width}.png'))
            expect(controls).to_have_css('opacity', '0')
            bounds = video.bounding_box()
            reveal_x = bounds['x'] + bounds['width'] / 2
            reveal_y = (max(70, bounds['y']) + min(900, bounds['y'] + bounds['height'])) / 2
            if width == 390:
                touch = context.new_cdp_session(page)
                touch.send('Input.dispatchTouchEvent', {'type': 'touchStart', 'touchPoints': [{'x': reveal_x, 'y': reveal_y}]})
                touch.send('Input.dispatchTouchEvent', {'type': 'touchEnd', 'touchPoints': []})
                touch.detach()
            else:
                page.mouse.move(2, 200)
                video.hover(position={'x': 24, 'y': bounds['height'] / 2})
            expect(controls).to_have_css('opacity', '1')
            assert video.evaluate('item => !item.paused')
            fullscreen.click()
            page.wait_for_function("document.fullscreenElement?.id === 'studio-reel-player'")
            expect(video).to_have_css('object-fit', 'contain')
            controls.get_by_role('button', name='Exit full screen', exact=True).click()
            page.wait_for_function("document.fullscreenElement === null")
            if width == 390:
                page.evaluate("""Object.defineProperties(HTMLVideoElement.prototype, {
                    webkitSupportsFullscreen: {value: true},
                    webkitEnterFullscreen: {value: function() {
                        this.dataset.nativeFullscreen = navigator.userActivation.isActive ? 'yes' : 'no';
                    }}
                });""")
                fullscreen.click()
                expect(video).to_have_attribute('data-native-fullscreen', 'yes')
                assert page.evaluate('document.fullscreenElement === null')
            else:
                page.set_viewport_size({'width': width, 'height': 1000})
                page.evaluate("window.scrollTo({top:0, behavior:'instant'})")
                frame = page.locator('[data-reel-frame]').bounding_box()
                player = page.locator('[data-song-player]').bounding_box()
                identity_box = page.locator('.song-studio-identity').bounding_box()
                assert 460 <= player['width'] <= 480 and 460 <= frame['width'] <= 480
                assert frame['height'] >= 800 and identity_box['x'] > frame['x'] + frame['width']
                page.screenshot(path=str(screenshot_dir / 'studio-reel-layout-1440.png'), full_page=True)
        item('reel button → progress → ready; sole video player, seeking and fullscreen',reel)
        def featured_studio():
            for locale in ['ar', 'en']:
                visit('/__smoke/studio-featured/' + locale)
                expect(page.locator('.studio-badge--featured')).to_have_count(0)
                expect(page.locator('.studio-feature-note')).to_have_count(0)
                expect(page.locator('[action*=feature-permission]')).to_have_count(0)
                expect(page.locator('#studioReelVideo')).to_be_visible()
                expect(page.locator('html')).to_have_attribute('dir', 'rtl' if locale == 'ar' else 'ltr')
                assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
                page.screenshot(path=str(Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'studio-featured-{locale}-{width}.png'), full_page=True)
        item('Studio private sharing and RTL layout', featured_studio)
        def bed():
            visit('/create?mode=bed')
            expect(page.locator('#create-v2-bed')).to_be_visible()
            page.locator('#create-v2-bed-title').fill(f'Core bed {width}')
            page.locator('#create-v2-bed-description').fill('A calm synthetic instrumental')
            page.locator('#create-v2-bed-submit').click()
            page.wait_for_url('**/progress/*');ready()
        item('background music → progress → ready',bed)
        def clips():
            visit('/dashboard')
            expect(page.locator('main')).to_contain_text('د ستورو سندره' if width == 390 else title)
        item('My Clips lists created song',clips)
        def discover():
            visit('/discover')
            target = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'discover-{width}.png'
            page.screenshot(path=str(target), full_page=True, animations='disabled')
        item('Discover', discover)
        item('Credits page',lambda:visit('/credits'))
        def checkout():
            page.locator('form[action$="/credits/buy"] button').first.click()
            page.wait_for_url('**/__smoke/checkout')
            expect(page.locator('h1')).to_have_text('Checkout start')
            expect(page.locator('p')).to_contain_text('No payment taken')
        item('checkout start (fake Stripe; no charge)',checkout)

        def homepage_pack_actions(home, prefix, action, role):
            path = args.origin + prefix + '/pricing'
            expect(home.locator('.home-pricing + div a')).to_have_attribute('href', path)
            packs = home.locator('.home-pricing__packages .credits-package')
            assert packs.count() >= 2
            for pack in packs.all():
                button = pack.locator(action).locator('button')
                expect(button).to_be_visible()
                expect(button).to_have_css('background-color', 'rgb(232, 115, 42)')
                expect(pack.locator('a[href*="/credits/gift/pack/"]')).to_have_count(0)
            assert home.evaluate('document.documentElement.scrollWidth <= innerWidth')
            evidence = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            home.screenshot(path=str(evidence / f'home-pricing-{role}-{prefix[1:] or "en"}-{width}.png'), full_page=True)

        def pricing_checkout(prefix):
            visit(prefix or '/')
            action = 'form[action$="/credits/buy"]'
            homepage_pack_actions(page, prefix, action, 'member')
            form = page.locator('.home-pricing__packages .credits-package').first.locator(action)
            package = form.locator('input[name="package_id"]').input_value()
            with page.expect_request(lambda request: request.method == 'POST' and request.url.endswith('/credits/buy')) as payment:
                form.locator('button').click()
            assert f'package_id={package}' in (payment.value.post_data or '')
            page.wait_for_url('**/__smoke/checkout')
            expect(page.locator('h1')).to_have_text('Checkout start')
            visit(prefix + '/pricing')
            expect(page.locator('.sh-nav__credits-pill')).to_have_attribute('href', args.origin + prefix + '/pricing')
            expect(page.locator('.credits-package').first.locator(action).locator('button')).to_be_visible()
            expect(page.locator('.credits-package a[href*="/credits/gift/pack/"]')).to_have_count(0)
            visit('/account')

        def pricing_signup(prefix):
            guest_context = browser.new_context(viewport={'width':width,'height':1000})
            guest_context.route('**/*', outbound)
            try:
                guest = guest_context.new_page()
                guest.set_default_timeout(8000)
                guest.goto(args.origin + (prefix or '/'))
                action = 'form[action*="/pricing/start/"]'
                homepage_pack_actions(guest, prefix, action, 'guest')
                select_pack = guest.locator('.home-pricing__packages .credits-package').nth(1).locator(action)
                package = select_pack.get_attribute('action').rsplit('/', 1)[1]
                select_pack.locator('button').click()
                guest.wait_for_url(args.origin + prefix + '/register')
                email = f'pricing-{prefix[1:] or "en"}-{width}@example.test'
                guest.locator('#name').fill('Pricing Smoke')
                guest.locator('#email').fill(email)
                guest.locator('#password').fill('Smoke-password-2026')
                guest.locator('#password_confirmation').fill('Smoke-password-2026')
                guest.locator('form button[type=submit]').evaluate("""button => {
                    const token = document.createElement('input');
                    token.type = 'hidden';
                    token.name = 'cf-turnstile-response';
                    token.value = 'smoke-signup';
                    button.form.append(token);
                }""")
                with guest.expect_request(lambda request: request.method == 'POST' and request.url.endswith('/credits/buy')) as payment:
                    guest.locator('form button[type=submit]').click()
                    guest.wait_for_url(re.compile(r'/(email/verify|pricing/resume|__smoke/checkout)$'), wait_until='commit')
                    if urlsplit(guest.url).path == '/email/verify':
                        guest.goto(f'{args.origin}/__smoke/verify-signup?email={email}', wait_until='commit')
                assert f'package_id={package}' in (payment.value.post_data or '')
                guest.wait_for_url('**/__smoke/checkout')
                expect(guest.locator('h1')).to_have_text('Checkout start')
                guest.goto(args.origin + prefix + '/pricing')
                expect(guest.locator('.sh-nav__credits-pill')).to_be_visible()
                guest.goto(args.origin + '/pricing/resume')
                guest.wait_for_url('**/pricing')
                expect(guest.locator('.sh-nav__credits-pill')).to_be_visible()
            finally:
                guest_context.close()

        visit('/__smoke/pricing-locales/1')
        for locale_prefix in ['', '/ar', '/ps']:
            visit('/__smoke/pricing-verification/' + ('1' if locale_prefix else '0'))
            item(f"{locale_prefix or '/'} homepage member purchase and session (fake Stripe)", lambda: pricing_checkout(locale_prefix))
            item(f"{locale_prefix or '/'} homepage signup resumes the selected pack (fake Stripe)", lambda: pricing_signup(locale_prefix))
        visit('/__smoke/pricing-verification/0')
        visit('/__smoke/pricing-locales/0')
        def account():
            visit('/account')
            form=page.locator('form[action$="/account/profile"]')
            form.locator('[name=name]').fill(f'Core saved {width}')
            form.locator('button[type=submit]').click()
            page.wait_for_url('**/account')
            expect(form.locator('[name=name]')).to_have_value(f'Core saved {width}')
            page.reload();expect(form.locator('[name=name]')).to_have_value(f'Core saved {width}')
        item('Account save + reload',account)
        def public_player(member):
            for locale in ['', '/ar']:
                for reel in [True, False]:
                    slug = 'core-smoke-homepage' if reel else 'core-smoke-public'
                    visit(f'{locale}/player/{slug}')
                    root = page.locator('.public-song')
                    expect(page.locator('html')).to_have_attribute('dir', 'rtl' if locale else 'ltr')
                    expect(root.locator('h1')).to_have_attribute('lang', 'en' if reel else 'ar')
                    expect(root.locator('h1')).to_have_css('direction', 'ltr' if reel else 'rtl')
                    expect(root.locator('audio')).to_have_count(0 if reel else 1)
                    expect(root.locator('video')).to_have_count(1 if reel else 0)
                    expect(root.locator('[data-media-tab], [data-song-edit], .studio-saving-card, [data-change-card]')).to_have_count(0)
                    expect(root.locator('.player-lyrics-card')).to_be_visible()
                    expect(root.locator('.studio-context__back')).to_have_attribute('href', args.origin + locale + '/discover')
                    language = 'en' if reel else 'ar'
                    expect(root.locator('.player-cta a')).to_have_attribute('href', args.origin + '/create?lang=' + language)
                    expect(root.locator('.song-studio-actions [download]')).to_have_count(2 if reel else 1)
                    expect(root.locator('.song-studio-actions .sh-btn--primary')).to_have_count(1 if reel else 0)
                    expect(root.locator('.player-brand-mark')).to_be_visible()
                    if not locale:
                        expect(root.get_by_role('link', name='Download reel', exact=True)).to_have_count(1 if reel else 0)
                        expect(root.get_by_role('link', name='Download MP3', exact=True)).to_be_visible()

                    frame = root.locator('.song-studio-reel' if reel else '.song-studio-public-cover')
                    expect(frame).to_be_visible()
                    box = frame.bounding_box()
                    details = root.locator('.public-song__details').bounding_box()
                    assert abs(box['width'] / box['height'] - (9 / 16 if reel else 1)) < .02
                    if not reel:
                        assert box['width'] <= 481 and details['y'] > box['y'] + box['height']
                        if width == 1440:
                            assert abs(box['width'] - 480) < 1
                        buttons = root.locator('[data-media-controls] [data-play]').bounding_box()
                        assert box['y'] < buttons['y'] < box['y'] + box['height'] - buttons['height']
                    elif width == 1440:
                        assert 455 <= box['width'] <= 465 and abs(details['y'] - box['y']) < 5
                        assert details['x'] < box['x'] if locale else details['x'] > box['x']
                    else:
                        assert box['width'] <= 390 and details['y'] > box['y'] + box['height']
                    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
                    if not reel:
                        assert frame.evaluate('img => img.complete && img.naturalWidth > 0')
                    player = root.locator('video' if reel else 'audio')
                    controls = root.locator('[data-media-controls]')
                    expect(controls).to_have_css('direction', 'ltr')
                    page.wait_for_function('selector => document.querySelector(selector)?.duration > 0', arg='#studioReelVideo' if reel else '#studioAudio')
                    controls.locator('[data-play]').click()
                    expect(controls.locator('[data-pause-icon]')).to_be_visible()
                    assert not player.evaluate('media => media.paused')
                    controls.locator('[data-play]').click()
                    expect(controls.locator('[data-play-icon]')).to_be_visible()
                    assert player.evaluate('media => media.paused')
                    path = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / (
                        f"public-player-{'member' if member else 'guest'}-{'ar' if locale else 'en'}-{'reel' if reel else 'audio'}-{width}.png"
                    )
                    page.screenshot(path=path, full_page=True, animations='disabled')
            if member:
                root.locator('.player-cta a').click()
                page.wait_for_url(args.origin + '/create?lang=ar')
            else:
                root.locator('.player-cta a').click()
                page.wait_for_url(args.origin + '/ar/register')
                expect(page.locator('form input[name=email]')).to_be_visible()
        def member_public_player():
            visit('/__smoke/public-player/1')
            public_player(True)
        item('public song layout and playback, signed in, English and Arabic', member_public_player)
        def language_catalogs():
            visit('/__smoke/showcase')
            for locale in ['ps', 'fa', 'ur', 'ar', '']:
                prefix = '/' + locale if locale else ''
                visit(prefix or '/')
                expected = 'fa_af' if locale == 'fa' else locale
                if locale:
                    expect(page.locator('article[data-song-language="' + expected + '"]').first).to_be_visible()
                    expect(page.locator('[data-song-language]:not([data-song-language="' + expected + '"])')).to_have_count(0)
                else:
                    expect(page.locator('article[data-song-language="en"]')).to_have_count(9)
                    expect(page.locator('[data-song-language]:not([data-song-language="en"])')).to_have_count(0)
                visit(prefix + '/discover')
                for code in ['ps', 'fa', 'ur', 'ar']:
                    expect(page.locator('.ws-row[data-slug="example-' + code + '"]')).to_have_count(int(not locale or locale == code))
                assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            visit('/create')
        item('Member homepages and automatic Discover in main, Pashto, Dari, Urdu and Arabic', language_catalogs)
        def logout():
            page.locator('#sh-avatar-btn').click()
            page.locator('#sh-avatar-drop form[action$="/logout"] button[type=submit]').click()
            page.wait_for_url(args.origin+'/')
            visit('/login');expect(page.locator('input[name=email]')).to_be_visible()
        item('logout',logout)
        def guest_public_player():
            try:
                public_player(False)
            finally:
                visit('/__smoke/public-player/0')
                # The guest CTA preserves an intended Create URL. Start the unrelated Admin login with a fresh session.
                context.clear_cookies()
        item('public song layout and playback, signed out, English and Arabic', guest_public_player)
        item('Admin login',lambda:login(os.environ['SHRANG_SMOKE_ADMIN']))
        def section(key):
            if width == 390:
                page.locator('.report-picker select').select_option(key)
            else:
                page.locator('.report-menu [data-section="' + key + '"]').click()
            expect(page.locator('.report-menu [aria-current]')).to_have_attribute('data-section', key)
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), key

        def user_sections():
            visit('/admin/users')
            search = page.locator('.user-filters')
            search.locator('[name=search]').fill('profile@example.test')
            search.locator('[name=verification]').select_option('unverified')
            search.locator('[name=language]').select_option('ps')
            search.locator('[name=country]').select_option('CA')
            search.locator('[name=purchase]').select_option('free')
            search.get_by_role('button', name='Search', exact=True).click()
            rows = page.locator('.user-list tbody tr')
            expect(rows).to_have_count(1)
            expect(rows.first).to_contain_text('profile@example.test')
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            evidence = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            page.screenshot(path=str(evidence / f'users-{width}.png'), full_page=True)
            assert rows.first.evaluate('row => row.getBoundingClientRect().right <= innerWidth')
            expect(rows.locator('td.extra-col').first).to_be_hidden()
            page.locator('#more-columns').check()
            expect(rows.locator('td.extra-col').first).to_be_visible()
            page.locator('#more-columns').uncheck()
            rows.locator('.user-name').click()
            def section(key):
                tabs = page.locator('.user-desk .admin-tabs')
                tabs.locator(f'[data-section="{key}"]').click()
                expect(tabs.locator('[aria-current]')).to_have_attribute('data-section', key)
                assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), key
            section('credits')
            for key in ['overview', 'songs', 'payments', 'emails', 'activity']:
                section(key)
                expect(page.locator('.user-desk form[method=POST]')).to_have_count(0)
            section('actions')
            actions = page.url
            expect(page.locator('.user-heading')).to_contain_text('profile@example.test')
            page.screenshot(path=str(evidence / f'actions-{width}.png'), full_page=True)
            def confirm(form):
                button = form.locator('button[type=submit]')
                button.click()
                expect(page.locator('#sh-action-dialog')).to_be_visible()
                page.locator('#sh-action-cancel').click()
                expect(page.locator('#sh-action-dialog')).to_be_hidden()
                button.click()
                with page.expect_response(lambda r: r.request.method == 'POST' and '/admin/users/' in r.url) as result:
                    page.locator('#sh-action-confirm').click()
                assert result.value.status == 302
                expect(page.locator('.admin-content .sh-notice--success').first).to_be_visible()
            for action, balance in [('add', '23'), ('deduct', '20')]:
                credit = page.locator('form[action$="/credits"]')
                credit.locator('[name=action]').select_option(action)
                credit.locator('[name=amount]').fill('3')
                credit.locator('[name=reason]').fill('Isolated profile check')
                confirm(credit)
                expect(page.locator('.admin-table-row').filter(has_text='Credit Balance')).to_contain_text(balance)
                page.goto(actions)
            for enabled in [False, True]:
                tag = page.locator('form[action$="/test-account"]')
                tag.locator('[type=checkbox]').set_checked(enabled)
                confirm(tag)
                expect(tag.locator('[type=checkbox]')).to_be_checked(checked=enabled)
            for label in ['Restore Access', 'Ban This User']:
                confirm(page.locator('form[action$="/ban"]'))
                page.goto(actions)
                expect(page.locator('form[action$="/ban"] button')).to_have_text(label)
        item('Users search and filters, all sections, cancel and confirm on synthetic account', user_sections)

        def model_sections():
            visit('/admin/ai')
            for key in ['languages', 'writing', 'writer', 'providers', 'covers', 'voices', 'limits', 'usage', 'music']:
                section(key)
                expect(page.locator('.admin-sidebar__nav [aria-current]')).to_have_count(1)
                if key not in ['writer', 'usage']:
                    expect(page.locator('[data-model-panel]:visible')).to_have_count(1)
                    expect(page.locator('[data-model-panel="' + key + '"]')).to_be_visible()
                if key in ['languages', 'providers', 'limits', 'music']:
                    expect(page.locator(f'[data-model-panel="{key}"] a[href$="/songs-and-pronunciation"]')).to_be_visible()
            section('limits')
            page.locator('[data-model-panel=limits] a[href$="/songs-and-pronunciation"]').click()
            page.locator('#limits summary').click()
            box = page.locator('#word-limit-30')
            original = box.input_value()
            page.locator('#limits button[type=submit]').click()
            expect(page.locator('.song-settings [role=status]')).to_have_text('Saved')
            expect(box).to_be_visible()
            expect(box).to_have_value(original)
            visit('/admin/ai')
            section('covers')
            model = page.locator('[name=cover_model]')
            original = model.input_value()
            model.fill('unsaved-test-model')
            assert page.evaluate("!window.dispatchEvent(new Event('beforeunload', {cancelable:true}))")
            model.fill(original)
            assert page.evaluate("window.dispatchEvent(new Event('beforeunload', {cancelable:true}))")
            page.locator('[data-model-panel=covers] button').click()
            expect(page.locator('.model-page [role=status]')).to_have_text('Saved ✓')
            expect(model).to_be_visible()
            expect(model).to_have_value(original)
            page.locator('[name=cover_model]').fill('invalid')
            page.locator('[data-model-panel=covers] button').click()
            expect(page.locator('.model-page [role=alert]').first).to_be_visible()
            expect(page.locator('[name=cover_model]')).to_be_visible()
            visit('/admin/ai')
            evidence = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            page.screenshot(path=str(evidence / f'models-{width}.png'), full_page=True)

        item('AI models sections, unsaved warning, save and validation error', model_sections)

        def music_lab():
            visit('/admin/music-lab')
            expect(page.locator('[name=provider]')).to_have_count(0)
            expect(page.locator('[name=language]')).to_have_value('ps')
            expect(page.locator('[role=switch][type=checkbox][name=marks]')).to_be_enabled()
            for code in ['pt', 'es']:
                page.locator('[name=language]').select_option(code)
                expect(page.locator('#source-fields [role=switch]:disabled')).to_have_count(2)
            page.locator('[name=language]').select_option('fa_ir')
            expect(page.locator('[name=system]')).to_be_disabled()
            expect(page.locator('[name=marks]')).to_be_enabled()
            page.locator('[name=language]').select_option('ps')
            page.locator('[name=poem]').fill('one\ntwo\nthree\nfour')
            page.locator('[name=seconds]').select_option('300')
            page.locator('#prepare').click()
            expect(page.locator('#generate')).to_contain_text('$0.10')
            expect(page.locator('[name=choice]')).to_have_value('lyria-4')
            expect(page.locator('[name=words]')).to_have_value('one\ntwo\nthree\nfour')
            page.locator('[name=words]').fill('edit')
            page.locator('#restore').click()
            expect(page.locator('[name=words]')).to_have_value('one\ntwo\nthree\nfour')
            section('lab_library')
            section('lab_new')
        item('Music lab preparation, reset and sections without generation', music_lab)

        def admin_navigation():
            visit('/admin')
            menu = page.locator('#admin-menu')
            nav = page.locator('.admin-sidebar__nav')
            if width == 390:
                expect(nav).to_be_hidden()
                menu.click()
                expect(nav).to_be_visible()
                page.keyboard.press('Escape')
                expect(nav).to_be_hidden()
                menu.click()
            else:
                expect(menu).to_be_hidden()
            expect(nav.locator('.admin-sidebar__section-label')).to_have_text([
                'Overview', 'People', 'Songs', 'Money', 'AI & Languages', 'Communication', 'Settings'])
            expect(nav.locator('a')).to_have_count(20)
            expect(nav.locator('a svg')).to_have_count(20)
            expect(page.locator('.admin-sidebar__logo img')).to_have_attribute('src', '/favicons/shrang-mark-flat.png')
            expect(page.locator('.admin-sidebar__footer a')).to_be_visible()
            expect(page.locator('.admin-sidebar__logout')).to_be_visible()
            assert page.locator('#admin-links').evaluate('el => el.scrollWidth <= el.clientWidth')
            evidence = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            page.screenshot(path=str(evidence / f'admin-menu-{width}.png'))
            nav.get_by_role('link', name='Pronunciation', exact=True).click()
            language = page.locator('.pron-language select')
            expect(language.locator('option:checked')).to_have_text('Pashto')
            language.select_option(label='Dari')
            page.wait_for_url(re.compile('/pronunciation/dari'))
            expect(language.locator('option:checked')).to_have_text('Dari')
            expect(page.locator('[data-pashto-tab=letter-sounds]')).to_have_count(1)
            section('dictionary')
            expect(page.locator('#dictionary').get_by_role('link', name=re.compile('^Learned'))).to_be_visible()
            for key in ['waiting','harakat-rules','check','recent-pashto-songs','marking','changes','where-it-runs']:
                section(key)
                expect(page.locator('section[data-pashto-panel]:visible')).to_have_count(1)
            language.select_option(label='Pashto')
            page.wait_for_url(re.compile('/pronunciation/pashto'))
            for path in ['user-songs', 'jobs', 'payments', 'support/help-articles']:
                visit('/admin/' + path)
                if path != 'user-songs':
                    keys = {'jobs': ['jobs', 'failed_today', 'errors'],
                            'payments': ['payments', 'gifts'],
                            'support/help-articles': ['articles', 'helper', 'unanswered', 'helper_settings']}[path]
                    for key in keys:
                        section(key)
                        expect(page.locator('.admin-sidebar__nav [aria-current]')).to_have_count(1)
                    continue
                tabs = page.locator('.admin-tabs a')
                expected = 3
                expect(tabs).to_have_count(expected)
                for i in range(expected):
                    if i:
                        tabs.nth(i).click()
                    expect(tabs.nth(i)).to_have_attribute('aria-current', 'page')
                    expect(page.locator('.admin-sidebar__nav [aria-current]')).to_have_count(1)
                    assert tabs.nth(i).evaluate('el => el.getBoundingClientRect().right <= innerWidth')
                    if path == 'user-songs' and i == 0:
                        page.screenshot(path=str(evidence / f'admin-tabs-{width}.png'))
            for path, keys in [('languages', ['coverage', 'previews', 'availability']),
                               ('notes', ['done_notes', 'add_note', 'open_notes']),
                               ('packages', ['package_form', 'packages'])]:
                visit('/admin/' + path)
                for key in keys:
                    section(key)
            for path in ['settings', 'email', 'languages']:
                visit('/admin/' + path)
                if width == 390:
                    expect(nav).to_be_hidden()
                    menu.click()
                    expect(nav).to_be_visible()
                    menu.click()
                else:
                    expect(nav).to_be_visible()
        item('Admin seven groups, menu, logo, footer and merged tabs and both pronunciation languages', admin_navigation)
        if width == 1440:
            visit('/admin/lyrics-writer')
            expect(page.locator('[name="notes"]')).to_have_value(re.compile('rhyme and radif'))
            expect(page.locator('[name="examples"]')).to_have_value('')
            page.screenshot(path=str(Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / 'lyrics-writer-1440.png'))
        for label,path in [('dashboard','/admin'),('jobs','/admin/jobs')]:
            item('Admin '+label,lambda path=path:visit(path))
        def reports():
            evidence = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            def choose(section):
                if width == 390:
                    page.locator('.report-picker select').select_option(section)
                else:
                    page.locator(f'.report-menu a[href*="section={section}"]').click()
                page.wait_for_url(re.compile(r'[?&]section='+section+r'(&|$)'))
                expect(page.locator('.report-menu [aria-current]')).to_have_count(1)
                expect(page.locator('.report-picker select')).to_have_value(section)
                assert page.locator('.report-panel').evaluate('el => el.getBoundingClientRect().right <= innerWidth')
            visit('/admin')
            switch = page.locator('.report-toggle input')
            expect(switch).to_be_checked()
            page.screenshot(path=str(evidence / f'dashboard-{width}.png'))
            for section in ['activity', 'failures', 'shortcuts', 'summary']:
                choose(section)
            switch.uncheck()
            page.wait_for_url(re.compile('exclude=0'))
            visit('/admin/analytics')
            expect(switch).not_to_be_checked()
            expect(page.locator('#ga-realtime')).to_be_visible()
            page.locator('#analytics-days').select_option('30')
            page.locator('.report-controls button[type=submit]').first.click()
            page.wait_for_url(re.compile('days=30'))
            for section in ['overview','countries','languages','traffic','pages','journey','by-language','now']:
                choose(section)
                expect(page.locator('#analytics-report .sh-card').first).to_be_visible()
                expect(page.locator('#analytics-days')).to_have_value('30')
                if section == 'overview':
                    page.screenshot(path=str(evidence / f'analytics-{width}.png'))
            page.go_back()
            expect(page.locator('#by-language')).to_be_visible()
            page.locator('button[name=refresh]').click()
            expect(page.locator('#by-language')).to_be_visible()
            switch.check()
            page.wait_for_url(re.compile('exclude=1'))
            visit('/admin')
            expect(switch).to_be_checked()
        item('Dashboard and Analytics sections, history, filters, refresh and shared account switch', reports)
        def showcase():
            visit('/admin/clips')
            if width == 390:
                page.locator('#admin-menu').click()
            songs_link = page.locator('.admin-sidebar__nav').get_by_role('link', name='User songs', exact=True)
            songs_link.click()
            if width == 390:
                page.locator('#admin-menu').click()
            expect(songs_link).to_have_attribute('aria-current', 'page')
            if width == 1440:
                visit('/admin/user-songs?internal=1')
                song = page.locator('[data-user-song]').filter(has_text='أغنية للاختبار')
                expect(song).to_be_visible()
                expect(song.locator(".user-song-job-link")).to_have_attribute("href", re.compile(r"/admin/user-songs/[0-9a-f-]+[?]internal=1"))
                job_id = song.get_attribute('data-user-song')
                track = page.locator(f'[data-track] [data-job="{job_id}"]')
                page.locator('[data-track]').select_option(value=track.get_attribute('value'))
                page.wait_for_function("document.querySelector('[data-showcase-audio]').currentTime > 0")
                page.locator('[data-preview-panel] [data-toggle]').click()
                page.wait_for_function("document.querySelector('[data-showcase-audio]').paused")
                output = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / 'admin-user-songs-1440.png'
                page.evaluate("window.scrollTo({top:0, behavior:'instant'})")
                page.screenshot(path=str(output), animations='disabled')
            link = page.locator('.admin-sidebar__nav').get_by_role('link', name='Showcase', exact=True)
            expect(link).to_be_visible()
            expect(link).not_to_have_attribute('aria-current', 'page')
            link.click()
            if width == 390:
                page.locator('#admin-menu').click()
            expect(link).to_have_attribute('aria-current', 'page')
            expect(link).to_have_class(re.compile(r'\bactive\b'))
            if width == 390:
                page.locator('#admin-menu').click()
            expect(page.locator('[href*=permission-emails]')).to_have_count(0)
            visit('/admin/discover')
            expect(page.get_by_text('On Discover now', exact=True)).to_have_count(0)
            expect(page.locator('select[name=homepage]')).to_have_value('en')
            rows = page.locator('[data-picks] .pick-row')
            target = page.locator('[data-id].pick-row').filter(has_text='Shrang smoke song')
            target.locator('[data-preview]').click()
            page.wait_for_function("document.querySelector('[data-showcase-audio]').currentTime > 0")
            page.get_by_role('button', name='Close preview').click()
            target.locator('[data-action=remove]').click()
            expect(page.locator('.home-editor [role=status]')).to_have_text('Unsaved changes')
            with page.expect_response(lambda r: 'search=Shrang' in r.url):
                page.locator('.home-editor input[type=search]').fill('Shrang smoke')
            expect(target.locator('[data-action=add]')).to_be_visible()
            target.locator('[data-action=add]').click()
            target.locator('[data-action=up]').click()
            target.locator('[data-action=down]').click()
            expect(rows.last).to_contain_text('Shrang smoke song')
            target.locator('[data-action=up]').click()
            if width == 390:
                rows.filter(has_text='English example 2').locator('[data-action=remove]').click()
            order = rows.evaluate_all('rows => rows.map(r => r.dataset.id)')
            status = page.locator('.home-editor [role=status]')
            page.evaluate("""() => {
                const original = window.fetch;
                window.fetch = (url, options) => {
                    if (!String(url).endsWith('/admin/discover/homepage')) return original(url, options);
                    window.fetch = original;
                    return Promise.resolve(new Response(JSON.stringify({errors:{songs:['Unavailable']}}), {status:422}));
                };
            }""")
            page.locator('[data-save]').click()
            expect(status).to_have_text('Unavailable')
            page.locator('[data-save]').click()
            expect(status).to_have_text('Saved ✓')
            page.reload()
            expect(rows.first).to_be_visible()
            assert order == rows.evaluate_all('rows => rows.map(r => r.dataset.id)')
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            evidence = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            page.screenshot(path=str(evidence / f'admin-showcase-{width}.png'), full_page=True, animations='disabled')
        item('Admin clips, User songs preview and Showcase staged edits, error and Save', showcase)
        def pashto_admin_settings():
            visit('/admin/settings')
            visit('/admin/pashto-pronunciation')
            help_box = page.locator('#pashto-pronunciation-help')
            expect(help_box.locator('ol')).to_be_visible()
            expect(help_box).to_contain_text('Changes apply to new songs only.')
            screenshot_dir = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            help_box.screenshot(path=str(screenshot_dir / f'pashto-help-{width}.png'))
            help_box.get_by_text('How this page works').click()
            expect(help_box.locator('ol')).to_be_hidden()
            page.wait_for_function("localStorage.getItem(document.querySelector('#pashto-pronunciation-help').dataset.storageKey) === 'closed'")
            page.reload(wait_until='domcontentloaded')
            expect(help_box.locator('ol')).to_be_hidden()
            for tab in ['check', 'recent-pashto-songs', 'marking', 'changes', 'where-it-runs', 'letter-sounds', 'harakat-rules', 'dictionary']:
                section(tab)
                expect(page).to_have_url(re.compile('#' + tab + '$'))
                expect(page.locator('#' + tab)).to_be_visible()
                expect(page.locator('section[data-pashto-panel]:visible').first).to_have_attribute('id', tab)
                if width == 1440:
                    page.screenshot(path=str(screenshot_dir / f'pashto-tab-{tab}-1440.png'), full_page=True, animations='disabled')
            page.reload(wait_until='domcontentloaded')
            dictionary = page.locator('#dictionary')
            expect(dictionary).to_be_visible()
            expect(page).to_have_url(re.compile('#dictionary$'))
            page.evaluate('window.pashtoSameDocument = true')

            def save_action(button, action, status=200):
                toggle = action.endswith('/sounds') and button.get_attribute('role') == 'switch'
                previous = button.element_handle() if not toggle and action.endswith(('/sounds', '/spoken-heh')) else None
                with page.expect_response(lambda response: action in response.url and response.request.method == 'POST') as request:
                    button.click()
                assert request.value.status == status
                if previous:
                    page.wait_for_function('button => !button.isConnected', arg=previous)
                assert page.evaluate('window.pashtoSameDocument === true')

            section('where-it-runs')
            where = page.locator('#where-it-runs')
            expect(where).to_contain_text('Skipped 0 poems that did not look like Pashto.')
            where.locator('a[href$="/songs-and-pronunciation?language=ps"]').click()
            expect(page.locator('.song-settings select[name=language]')).to_have_value('ps')
            marks = page.locator('.song-settings form[action$="singer=old&key=marks"] button')
            initial = marks.get_attribute('aria-pressed')
            assert initial in ['false', 'true']
            for expected in ['true' if initial == 'false' else 'false', initial]:
                marks.click()
                expect(page.locator('.song-settings [role=status]')).to_have_text('Saved')
                expect(marks).to_have_attribute('aria-pressed', expected)
            visit('/admin/pashto-pronunciation')
            page.evaluate('window.pashtoSameDocument = true')
            section('letter-sounds')
            sounds = page.locator('#letter-sounds')
            def preview():
                sounds.locator('textarea[name=sample]').fill('وداع شمع ګُلُونَه')
                with page.expect_response(lambda r: '/pashto-pronunciation/try-it' in r.url and r.request.method == 'POST') as response:
                    sounds.locator('[data-try-it] button:not([type=button])').click()
                assert response.value.status == 200
                expect(sounds.locator('[data-result]')).to_be_visible()
                expect(sounds.locator('[data-output]')).to_have_text('ودا شَمَ ګُلُونَ')
                expect(sounds.locator('[data-four-output]')).to_have_text('ودا شَمَ ګُلُونَه')
                expect(sounds.locator('[data-result] ol')).to_contain_text('ع')

            preview()
            sounds.screenshot(path=str(screenshot_dir / f'pronunciation-local-{width}.png'))
            card = sounds.locator('[data-letter-row]').first
            letter = card.locator('input[name=enabled]')
            other = card.locator('input[name=four]')
            enabled, four = letter.is_checked(), other.is_checked()
            revision = sounds.locator('[data-sounds] input[name=revision]')
            before = revision.input_value()
            save_action(letter, '/pashto-pronunciation/sounds')
            expect(revision).not_to_have_value(before)
            expect(card.locator('[data-feedback]')).to_contain_text('Saved')
            expect(letter).to_be_checked(checked=not enabled)
            expect(other).to_be_checked(checked=four)
            expect(sounds.locator('[data-result]')).to_be_hidden()
            page.once('dialog', lambda dialog: dialog.accept())
            save_action(sounds.get_by_role('button', name='Back to the safe settings'), '/pashto-pronunciation/sounds')
            expect(sounds.locator('[data-sounds] > [data-feedback]')).to_contain_text('Saved')
            expect(letter).to_be_checked(checked=enabled)
            expect(other).to_be_checked(checked=four)
            preview()
            sounds.get_by_text('Advanced pronunciation settings', exact=True).click()
            exceptions = sounds.locator('textarea[name=spoken_heh]')
            expect(exceptions).to_have_value('آه')
            for words in ['آه\nشاه', 'آه']:
                exceptions.fill(words)
                save_action(sounds.get_by_role('button', name='Save exceptions'), '/pashto-pronunciation/spoken-heh')
                expect(sounds.locator('[data-heh-exceptions] [data-feedback]')).to_contain_text('Saved the final')
                expect(exceptions).to_have_value(words)
            section('harakat-rules')
            rules = page.locator('#harakat-rules')
            expect(rules).to_contain_text('Before singing, an AI adds vowel marks (harakat) to Pashto lyrics.')
            for key in ['spoken-ending','spoken-cluster','spoken-initial']:
                row = rules.locator('[data-rule-id="' + key + '"]')
                expect(row).to_have_count(1)
                expect(row.get_by_role('switch')).to_be_visible()
                expect(row.get_by_role('button', name='Delete')).to_be_visible()
                expect(row.locator('summary')).to_have_text('Edit')
            expect(rules.locator('.rule-heading').nth(2)).to_have_text('Rule 3 Built-in')
            expect(rules.locator('.rule').nth(0)).to_contain_text('Leave the last vowel letter free of sukun')
            expect(rules.locator('.rule').nth(1)).to_contain_text("Do not add zer immediately before ې.")
            switch = rules.get_by_role('switch', name='Rule 3', exact=True)
            state = rules.locator('.rule-state').nth(2)
            expect(switch).not_to_be_checked()
            save_action(switch, '/pashto-pronunciation/rules/')
            expect(state).to_have_text('On')
            expect(rules.locator('[data-feedback]').last).to_contain_text('Rule 3 turned on')
            save_action(switch, '/pashto-pronunciation/rules/')
            expect(state).to_have_text('Off')
            expect(rules.locator('[data-feedback]').last).to_contain_text('Rule 3 turned off')

            add = rules.locator('#pashto-new-rule')
            button = add.get_by_text('+ Add a new rule', exact=True)
            text = add.locator('textarea[name=text]')
            expect(text).to_be_hidden()
            button.click()
            text.fill('Cancelled synthetic draft')
            add.get_by_role('button', name='Cancel').click()
            expect(text).to_be_hidden()
            button.click()
            expect(text).to_have_value('')
            text.fill(f'Synthetic browser rule {width}')
            save_action(add.get_by_role('button', name='Save rule'), '/pashto-pronunciation/rules')
            expect(text).to_be_hidden()
            custom = rules.locator('.rule').filter(has_text=f'Synthetic browser rule {width}')
            expect(custom).to_be_visible()
            custom.get_by_text('Edit', exact=True).click()
            custom.locator('textarea').fill(f'Edited synthetic rule {width}')
            save_action(custom.get_by_role('button', name='Save rule'), '/pashto-pronunciation/rules')
            custom = rules.locator('.rule').filter(has_text=f'Edited synthetic rule {width}')
            expect(custom.locator('[data-feedback]')).to_contain_text('Saved')
            save_action(custom.get_by_role('button', name='Delete'), '/pashto-pronunciation/rules')
            expect(custom).to_have_count(0)

            section('dictionary')
            editor = dictionary.locator('#word-editor')
            keyboard = page.locator('#arabic-keys')
            editor.locator('[name=word] + .ak-toggle').click()
            for char in 'کړے':
                keyboard.locator(f'[data-key="{char}"]').click()
            expect(editor.locator('[name=word]')).to_have_value('کړے')
            keyboard.locator('[data-close]').click()
            expect(keyboard).to_be_hidden()
            editor.locator('[name=word]').fill('not a Pashto word')
            save_action(editor.get_by_role('button', name='Save word'), '/pashto-pronunciation/words', 422)
            expect(editor.locator('[data-feedback]')).to_contain_text('Enter one word without spaces.')
            errors.remove(('console', 'Failed to load resource: the server responded with a status of 422 (Unprocessable Content)'))
            word, marked = ('جوپې', 'جُوپِې') if width == 390 else ('دل', 'دِل')
            editor.locator('[name=word]').fill(word)
            editor.locator('[name=marked]').fill(marked)
            save_action(editor.get_by_role('button', name='Save word'), '/pashto-pronunciation/words')
            row = dictionary.locator(f'[data-word-row="{word}"]')
            expect(row.locator('[data-feedback]')).to_contain_text('Saved')
            if width == 390:
                expect(row.locator('.sh-notice--warning')).to_contain_text('rule 2')

            dictionary.get_by_role('link', name=re.compile('Waiting to learn')).click()
            expect(page).to_have_url(re.compile('source=waiting'))
            waiting, approve = ('شپه', 'سهار') if width == 390 else ('مڼه', 'ام')
            row = dictionary.locator(f'[data-word-row="{waiting}"]')
            row.get_by_role('link', name='Correct').click()
            expect(row.locator('[data-marked]')).to_be_focused()
            row.locator('[data-marked]').press('Escape')
            expect(row.locator('[data-row-edit]')).to_be_hidden()
            row.get_by_role('link', name='Correct').click()
            if width == 1440:
                row.locator('[data-sing]').fill('منړه')
            save_action(row.get_by_role('button', name='Save', exact=True), '/pashto-pronunciation/words/actions')
            expect(row).to_have_count(0)
            expect(page).to_have_url(re.compile('source=waiting'))
            approved = dictionary.locator(f'[data-word-row="{approve}"]')
            save_action(approved.get_by_role('button', name='Approve'), '/pashto-pronunciation/words/actions')
            expect(approved).to_have_count(0)

            dictionary.get_by_role('link', name=re.compile('^Guided')).click()
            expect(row).to_be_visible()
            dictionary.locator('.dictionary-alphabet').get_by_text(waiting[0], exact=True).click()
            expect(row).to_be_visible()
            expect(dictionary.locator('[data-word-row]').first).to_contain_text(waiting)
            if width == 1440:
                expect(row).to_contain_text('sings as')
                expect(row).to_contain_text('منړه')
            dictionary.locator('.dictionary-alphabet').get_by_role('link', name='All letters').click()
            expect(dictionary.locator(f'[data-word-row="{word}"]')).to_be_visible()
            dictionary.locator(f'[data-word-row="{word}"]').get_by_role('link', name='Correct').click()
            dictionary.locator(f'[data-word-row="{word}"] [data-more-word]').click()
            expect(editor.get_by_role('button', name='Delete word')).to_be_visible()
            page.once('dialog', lambda dialog: dialog.accept())
            save_action(editor.get_by_role('button', name='Delete word'), '/pashto-pronunciation/words/admin')
            expect(dictionary.locator(f'[data-word-row="{word}"]')).to_have_count(0)

            dictionary.get_by_role('link', name=re.compile('^Learned')).click()
            learned = dictionary.locator('[data-word-row="اوبه"]')
            learned.get_by_role('link', name='Correct').click()
            expect(learned.locator('[data-marked]')).to_be_visible()
            save_action(learned.get_by_role('button', name='Save', exact=True), '/pashto-pronunciation/words/actions')
            expect(learned).to_have_count(0)
            dictionary.get_by_role('link', name=re.compile('^Guided')).click()
            learned.get_by_role('link', name='Correct').click()
            learned.locator('[data-more-word]').click()
            expect(editor.get_by_role('button', name='Back to learned')).to_be_visible()
            page.once('dialog', lambda dialog: dialog.accept())
            save_action(editor.get_by_role('button', name='Back to learned'), '/pashto-pronunciation/words')
            expect(learned).to_have_count(0)
            expect(dictionary.locator('[data-feedback]')).to_contain_text('learned version is excluded from songs until approved')

            removed = dictionary.locator(f'[data-word-row="{waiting}"]')
            save_action(removed.get_by_role('button', name='Remove', exact=True), '/pashto-pronunciation/words/actions')
            expect(removed).to_have_count(0)
            save_action(page.locator('.word-notes').get_by_role('button', name='Undo'), '/pashto-pronunciation/words/undo')
            expect(removed).to_be_visible()
            removed.locator('[data-pick]').check()
            save_action(dictionary.locator('[data-bulk=block]'), '/pashto-pronunciation/words/actions')
            expect(removed).to_have_count(0)
            dictionary.get_by_role('link', name=re.compile('^Not guided')).click()
            expect(removed).to_be_visible()
            save_action(removed.get_by_role('button', name='Undo'), '/pashto-pronunciation/words/not-guided')
            expect(removed).to_have_count(0)
            expect(dictionary.locator('[data-feedback]')).to_contain_text('Shrang can learn this word again.')
            assert page.evaluate('window.pashtoSameDocument === true')

        item('Admin settings and Pashto pronunciation',pashto_admin_settings)
        def pricing_admin():
            def save_price(value):
                visit('/admin/settings')
                form=page.locator('form').filter(has=page.locator('input[name=key][value=credit_cost_song_60]'))
                form.locator('[name=value]').fill(str(value))
                page.locator('#group-prices .save-group button').click()
                expect(page.locator('#sh-action-dialog')).to_be_visible()
                page.locator('#sh-action-cancel').click()
                expect(page.locator('#group-prices [role=status]')).to_have_text('Unsaved changes')
                page.locator('#find-setting').fill('Owner Alert Email')
                page.locator('#matches button').click()
                expect(page.locator('#sh-action-dialog')).to_be_visible()
                page.locator('#sh-action-cancel').click()
                expect(form.locator('[name=value]')).to_have_value(str(value))
                page.locator('#find-setting').clear()
                page.locator('#group-prices .save-group button').click()
                page.locator('#sh-action-confirm').click()
                expect(page.locator('#group-prices [role=status]')).to_have_text('Saved')
                expect(page.locator('#pricing-credit_cost_song_60')).to_have_value(str(value))
            stale=context.new_page()
            stale.goto(args.origin+'/create',wait_until='domcontentloaded')
            stale.evaluate('sessionStorage.clear()'); stale.reload()
            advance = stale.locator('[data-advance]')
            stale.locator('[data-kind=song]').click()
            advance.click()
            advance.click()
            save_price(9)
            stale.locator('[data-choice="have"]').click()
            advance.click()
            stale.locator('#create-v2-lyrics').fill('Synthetic winter light')
            advance.click()
            stale.locator('[data-style-choice=""]').click()
            advance.click()
            advance.click()
            stale.locator('.create-v2__voice-card:has([value="no_preference"])').click()
            advance.click()
            stale.locator('.create-v2__option-card:has([value="60"])').click()
            advance.click()
            stale.locator('label:has(input[name="visibility"][value="private"])').click()
            advance.click()
            advance.click()
            expect(stale.locator('[data-pricing-message]')).to_contain_text('Prices changed')
            expect(stale.locator('#create-v2-uses-balance')).to_contain_text('9 credits')
            advance.click()
            expect(stale.locator('#song-offer')).to_be_visible()
            offer = stale.locator('#song-offer')
            for button in offer.locator('form[action$="/credits/buy"] button').all():
                expect(button).to_be_visible()
            expect(offer.locator('form[action$="/credits/buy"] button').first).to_be_visible()
            expect(offer.locator('a')).to_have_text('See all packs')
            offer.locator('a').click()
            expect(stale.locator('.credits-package').first).to_be_visible()
            stale.goto(args.origin+'/create')
            expect(stale.locator('#create-v2-lyrics')).to_have_value('Synthetic winter light')
            stale.close()
            visit('/pricing'); expect(page.locator('main')).to_contain_text('10 full 3-minute songs')
            for url in ['/', '/pricing', '/credits']:
                visit(url)
                cards = page.locator('.credits-package')
                expect(cards.first).to_be_visible()
                for card in cards.all():
                    expect(card).not_to_contain_text('1 song = 60 seconds with cover')
                    expect(card.locator('.credits-package__credits')).to_contain_text('credits')
                    expect(card.locator('.credits-package__credits + .sh-text-muted')).to_contain_text('songs')
                    assert card.evaluate('''el => {
                        const credits = el.querySelector('.credits-package__credits')
                        const estimate = credits.nextElementSibling
                        const main = getComputedStyle(credits), sub = getComputedStyle(estimate)
                        return (main.color !== sub.color && parseFloat(main.fontSize) > parseFloat(sub.fontSize)
                            && credits.offsetTop < estimate.offsetTop && el.scrollWidth <= el.clientWidth + 1)
                    }''')
            save_price(8)
            visit('/pricing'); expect(page.locator('main')).to_contain_text('10 full 3-minute songs')
            expect(page.locator('main')).to_contain_text('10 free credits')
            visit('/faq')
            expect(page).to_have_url(args.origin + '/help')
            expect(page.get_by_role('heading', name='How can we help?')).to_be_visible()
            search_help = page.get_by_role('searchbox', name='Search help articles')
            assert search_help.bounding_box()['height'] >= 44
            assert page.locator('.help-center').evaluate('(el) => el.scrollWidth <= el.clientWidth')
            page.route('**/help/helper/ask', lambda route: route.fulfill(json={
                'status': 'answered', 'answer': 'شرنګ ستاسې له کلمو سندرې جوړوي.',
                'article': {'title': 'What is Shrang?', 'url': args.origin + '/help/getting-started/what-is-shrang'},
            }))
            page.get_by_role('button', name='Ask a question').click()
            helper = page.get_by_role('dialog', name='Shrang helper · Answers from our help articles')
            expect(helper).to_be_visible()
            helper.get_by_role('textbox').fill('شرنګ څه شی دی؟')
            helper.get_by_role('button', name='Send').click()
            answer = helper.locator('.help-helper__message--answer p')
            expect(answer).to_contain_text('شرنګ')
            assert answer.evaluate('(node) => getComputedStyle(node).direction') == 'rtl'
            expect(helper.get_by_role('link', name='From: What is Shrang?')).to_be_visible()
            assert helper.get_by_role('button', name='Close').bounding_box()['height'] >= 44
            helper.get_by_role('button', name='Close').click()
            page.unroute('**/help/helper/ask')
            visit('/help/getting-started/free-credits')
            expect(page.locator('main')).to_contain_text('Eligible new accounts can get 10 free credits')
        item('Admin pricing/audits; live package counts; stale quote/credit dialog; signup bonus; restore',pricing_admin)
        if errors or any(code!=200 for code in documents):
            results.append({'width':width,'item':'all pages zero JS/console errors','result':'FAIL','errors':errors,'document_statuses':documents})
            print(f'FAIL {width}: all pages zero JS/console errors',flush=True)
        else:
            print(f'PASS {width}: all pages HTTP 200 and zero JS/console errors',flush=True)
        context.close()
    browser.close()
failed=[r for r in results if r['result']=='FAIL']
print(json.dumps({'result':'FAIL' if failed else 'PASS','items':results,'failures':len(failed)}),flush=True)
sys.exit(1 if failed else 0)
