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
            # Fonts and client analytics are explicitly stubbed; never sent remotely.
            if host in ['fonts.googleapis.com','fonts.gstatic.com']:
                r.fulfill(status=200,content_type='text/css',body='');return
            if 'posthog' in host:
                r.fulfill(status=200,content_type='application/json',body='{}');return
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
                reason=re.sub(r'https?://\S+','[url]',str(e).splitlines()[0])[:250]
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
            language = page.locator('#sh-lang-btn')
            expect(language).to_have_css('border-top-style', 'solid')
            language.click()
            expect(page.locator('#sh-lang-drop a').first).to_be_visible()
            page.keyboard.press('Escape')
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
            expect(page.locator('.home-featured__card').first).to_have_css('border-top-style', 'solid')
            expect(page.locator('#hero-sound')).to_have_css('border-top-left-radius', '50%')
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
            expect(page.get_by_role('heading', name='Turn your words into songs — in your language.')).to_be_visible()
            expect(page.locator('.home-hero__languages a')).to_have_count(7)
            actions = page.locator('.home-hero__actions')
            signup = actions.get_by_role('link', name='Create a song', exact=True)
            examples = actions.get_by_role('link', name='Hear what Shrang makes', exact=True)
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
            reel = page.locator('#hero-reel')
            wave = page.locator('.home-hero__waveform')
            page.wait_for_function("document.querySelector('#hero-reel')?.currentTime > 0")
            expect(wave).to_have_class(re.compile('is-playing'))
            expect(wave.locator('.home-hero__bar').first).to_have_css('animation-name', 'home-reel-wave')
            assert reel.evaluate('(video) => video.muted')
            sound = page.get_by_role('button', name='Reel sound')
            assert sound.bounding_box()['height'] >= 44
            sound.click()
            assert not reel.evaluate('(video) => video.muted')
            sound.click()
            page.emulate_media(reduced_motion='reduce')
            expect(wave.locator('.home-hero__bar').first).to_have_css('animation-name', 'none')
            reel.evaluate('(video) => video.pause()')
            expect(wave).not_to_have_class(re.compile('is-playing'))
            page.emulate_media(reduced_motion='no-preference')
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
            page.locator('#song-languages a[href$="?lang=ur"]').click()
            expect(page.locator('#create-v2 input[name="language"][value="ur"]')).to_be_checked()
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
                expect(cards).to_have_count({'about': 6, 'terms': 13, 'privacy': 9}[name])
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
                    expect(content).to_contain_text('Last updated: December 2026')
                if name == 'privacy':
                    expect(cards.nth(1)).to_contain_text('Shrang staff may view and listen to your creations, including private ones')
            elif name == 'help':
                expect(main.locator('.help-search')).to_be_visible()
                assert main.locator('.help-grid .sh-card').count() >= 5
            if name == 'about':
                headings = main.locator('section.sh-card h2')
                expect(headings.nth(1)).to_have_text('Made for many languages')
                expect(headings.nth(2)).to_have_text('The name')
                expect(main.locator('section.sh-card').nth(2)).to_contain_text(
                    'Shrang is a Pashto word for a bright, happy sound')
                footer_layout(name)
            target = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'content-{name}-{width}.png'
            page.screenshot(path=str(target), full_page=True, animations='disabled')
        assert context.request.get(args.origin+'/__smoke/legal/1').ok
        item('homepage footer layout and screenshot', homepage_footer)
        for page_name in ['about','terms','privacy','help']:
            item(f'{page_name} content layout and screenshot', lambda name=page_name: content_layout(name))
        assert context.request.get(args.origin+'/__smoke/legal/0').ok
        item('login and world homepage (guest and member)', homepage_and_login)
        title=f'Core song {width}'
        def create_song():
            visit('/create');page.evaluate('sessionStorage.clear()');page.reload()
            expect(page.locator('[data-step="1"]')).to_be_visible()
            page.locator('#create-v2-next').click()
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
            expect(page.locator('#create-v2-mismatch-text')).to_have_text('This looks like Urdu. Switch to Urdu?')
            shot('language')
            editor.fill('Create a super hit Pakistani Pashto birthday song for my friend.')
            expect(lang_hint).to_be_hidden()
            expect(page.locator('#create-v2-mismatch-text')).to_have_text('Songs sound best when lyrics are written in Pashto script.')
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
            assert checks == [request]
            page.locator('#create-v2-prev').click()
            page.locator('#create-v2-tab-write').click()
            page.locator('#create-v2-topic').fill(poem)
            expect(poem_hint).to_be_hidden()
            page.locator('#create-v2-write').click()
            expect(poem_hint).to_be_visible()
            shot('poem')
            page.locator('#create-v2-use-poem').click()
            expect(editor).to_have_value(poem)
            assert checks == [request, poem]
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
            page.locator('#create-v2-tab-have').click()
            help_line = page.locator('#create-v2-lyrics-language-help')
            expect(help_line).to_have_text('Paste or write your poem in English.')
            expect(page.locator('#create-v2-tab-have small')).to_have_text('Paste or type your own words')
            expect(page.locator('#create-v2-tab-write small')).to_have_text('No lyrics yet? Click here')
            page.screenshot(path=str(screenshot_dir / f'lyrics-have-{width}.png'))
            page.locator('#create-v2-tab-write').click()
            expect(help_line).to_have_text("Describe your idea and we'll write the lyrics in English.")
            expect(page.locator('#create-v2-tab-have small')).to_have_text('Already have lyrics? Click here')
            expect(page.locator('#create-v2-tab-write small')).to_have_text('Tell us your idea')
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
            write_button = page.locator('#create-v2-write')
            write_button.click()
            expect(write_button).to_be_disabled()
            expect(write_button).to_have_text('Writing your lyrics…')
            expect(page.locator('#create-v2-writer-wait')).to_have_text('This can take up to a minute for longer songs.')
            page.screenshot(path=str(screenshot_dir / f'lyrics-waiting-{width}.png'))
            page.evaluate('window.finishSmokeLyrics()')
            expect(write_button).to_be_enabled()
            page.locator('#create-v2-tab-have').click()
            expect(help_line).to_have_text('Paste or write your poem in English.')
            short_lyrics = 'A synthetic song about winter light\nA new beginning shining bright'
            longer_lyrics = '\n\n'.join([short_lyrics] * 3)
            page.locator('#create-v2-lyrics').fill(longer_lyrics)
            page.locator('#create-v2-next').click()
            page.locator('[data-style-choice=""]').click()
            page.locator('#create-v2-next').click()
            page.locator('.create-v2__voice-card:has([value="no_preference"])').click()
            expect(page.locator('input[name="song_length"][value="60"]')).to_be_checked()
            page.locator('.create-v2__option-card:has([value="30"])').click()
            expect(page.locator('#create-v2-word-warning-text')).to_have_text('30 seconds will use the first 4 lines of your lyrics. Choose 60 seconds to use more.')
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
            expect(placeholder.locator('[data-cover-placeholder-label]')).to_have_text('Making your cover…')
            expect(placeholder.locator('[data-cover-placeholder-label]')).to_be_visible()
            expect(placeholder).to_have_attribute('data-cover-shimmer', '')
            expect(widget.locator('[data-new-cover]').first).to_be_hidden()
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
            expect(page.locator('[data-cover-asset-card] .studio-asset-card__status')).to_have_text('Generated')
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
                    retry = failed.locator('[data-free-cover]')
                    expect(retry.get_by_role('button', name='New cover')).to_be_visible()
                    expect(retry).to_have_attribute('action', re.compile(r'/cover/automatic$'))
                finally:
                    failed.close()
        item('progress ready + automatic Studio open before cover',open_while_cover_pending)
        def play(target=page,prefix='studio'):
            audio=target.locator('#'+prefix+'Audio')
            target.wait_for_function('(id)=>{const a=document.getElementById(id);return a && a.readyState>=1 && a.duration>0}',arg=prefix+'Audio')
            target.locator('#'+prefix+'PlayBtn').click()
            target.wait_for_function('(id)=>{const a=document.getElementById(id);return !a.paused && a.currentTime>1.2}',arg=prefix+'Audio')
            expect(target.locator('#'+prefix+'Time')).not_to_have_text(re.compile(r'^0:00 /'))
            target.locator('#'+prefix+'PlayBtn').click()
            target.wait_for_function('(id) => document.getElementById(id).paused', arg=prefix+'Audio')
            expect(target.locator('#'+prefix+'PlayBtn')).to_have_attribute('aria-label','Play')
        item('Studio play/time/duration/pause',play)
        def download():
            with page.expect_download() as event:
                page.get_by_role('link',name=re.compile('Download MP3')).click()
            result=event.value
            assert result.failure() is None
            file=result.path();assert file and file.stat().st_size>1000
        item('Download MP3',download)
        def copy():
            page.get_by_role('button',name='Copy Link',exact=True).click()
            expect(page.get_by_role('button',name='Copied!',exact=True)).to_be_visible()
            state['share']=page.evaluate('window.smokeClipboard.at(-1)')
            assert urlsplit(state['share']).path.startswith('/s/')
        item('Copy Link',copy)
        def open_player():
            with page.expect_popup() as opened:
                page.get_by_role('button',name='Open Player',exact=True).click()
            popup=opened.value;popup.wait_for_load_state('domcontentloaded')
            expect(popup.locator('#pubPlayBtn')).to_be_visible()
            play(popup,'pub');popup.close()
        item('Open Player',open_player)
        def shared():
            # New browser context proves logged-out token access, not an owner-session fallback.
            guest=browser.new_context(viewport={'width':width,'height':1000});guest.route('**/*',outbound);guest.on('page',attach)
            target=guest.new_page();response=target.goto(args.origin+'/account',wait_until='domcontentloaded');assert response.status==200
            assert urlsplit(target.url).path=='/login', 'Guest context must be logged out'
            response=target.goto(state['share'],wait_until='domcontentloaded');assert response.status==200
            play(target,'pub')
            page.get_by_role('button', name='Stop sharing', exact=True).click()
            expect(page.get_by_role('dialog')).to_contain_text('Stop sharing this song? The current link will stop working.')
            page.get_by_role('button', name='Confirm', exact=True).click()
            expect(page.get_by_text('Sharing stopped.', exact=True)).to_be_visible()
            expect(page.get_by_role('button', name='Stop sharing', exact=True)).to_be_hidden()
            revoked = guest.request.get(state['share'])
            assert revoked.status == 404 and 'This song is no longer shared' in revoked.text()
            page.get_by_role('button', name='Copy Link', exact=True).click()
            expect(page.get_by_role('button', name='Copied!', exact=True)).to_be_visible()
            new_share = page.evaluate('window.smokeClipboard.at(-1)')
            assert new_share != state['share'] and guest.request.get(new_share).status == 200
            guest.close()
        item('logged-out /s/{token} playback; Stop sharing and re-share',shared)
        def regenerate():
            page.locator('.studio-hero__secondary-grid a[href="#studio-audio-regenerate"]').click()
            page.locator('#audio-regeneration-open').click()
            page.locator('#audio-regeneration-dialog button[type=submit]').click()
            page.wait_for_url('**/progress/*')
            expect(page.locator('#shrang-progress')).to_be_visible()
            ready()
            play()
            expect(page.locator('[data-cover-working]')).to_be_hidden(timeout=15000)
        item('regenerate audio → progress → ready',regenerate)
        def cover():
            page.screenshot(path=str(Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'studio-cover-{width}.png'),full_page=True)
            old_cover = page.locator('[data-selected-cover]').get_attribute('src')
            page.locator('[data-new-cover]').first.click()
            expect(page.locator('[data-cover-submit]')).to_be_enabled()
            page.screenshot(path=str(Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'cover-sheet-{width}.png'))
            page.locator('[data-new-cover-form] button[type=submit]').click()
            page.wait_for_url('**/progress/*')
            expect(page.locator('#shrang-progress')).to_be_visible()
            ready()
            assert urlsplit(page.url).fragment=='studio-cover'
            expect(page.locator('[data-cover-candidate]')).to_be_visible()
            assert page.locator('[data-selected-cover]').get_attribute('src') == old_cover
            page.locator('[data-cover-candidate] form').last.locator('button').click()
            expect(page.locator('[data-cover-candidate]')).to_be_hidden()
            assert page.locator('[data-selected-cover]').get_attribute('src') == old_cover
            advanced = page.locator('[data-cover-advanced]')
            expect(advanced).not_to_have_attribute('open', '')
            expect(advanced.locator('[data-cover-history] summary')).to_be_hidden()
            advanced.locator('summary').first.click()
            advanced.locator('[data-cover-history] summary').click()
            page.locator('[data-cover-history-list] form').first.locator('button').click()
            expect(page.locator('[data-selected-cover]')).to_be_visible()
            assert page.locator('[data-selected-cover]').get_attribute('src') != old_cover
            old_cover = page.locator('[data-selected-cover]').get_attribute('src')
            page.locator('[data-new-cover]').first.click()
            expect(page.locator('[data-cover-submit]')).to_be_enabled()
            page.locator('[data-new-cover-form] button[type=submit]').click()
            page.wait_for_url('**/progress/*'); ready()
            expect(page.locator('[data-cover-candidate]')).to_be_visible()
            assert page.locator('[data-selected-cover]').get_attribute('src') == old_cover
            page.screenshot(path=str(Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / f'cover-candidate-{width}.png'),full_page=True)
            page.locator('[data-cover-candidate] form').first.locator('button').click()
            assert page.locator('[data-selected-cover]').get_attribute('src') != old_cover
            play()
        item('cover → progress → candidate; Use new / Keep old / history; playback',cover)
        def reel():
            page.locator('.studio-hero__actions a[href="#studio-reel-creation"]').first.click()
            page.locator('#studio-reel-creation form[action$="/reel"] button[type=submit]').first.click()
            page.wait_for_url('**/progress/*')
            expect(page.locator('#shrang-progress')).to_be_visible()
            ready()
            assert urlsplit(page.url).fragment=='studio-reel-player'
            fullscreen = page.get_by_role('button', name='Full screen', exact=True)
            video = page.locator('#studioReelVideo')
            play_button = page.locator('#studioReelPlayBtn')
            progress = page.locator('.studio-reel-progress-wrap')
            screenshot_dir = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            expect(fullscreen).to_be_enabled()
            page.wait_for_function("""() => {
                const video = document.getElementById('studioReelVideo');
                return video.videoWidth === 1080 && video.videoHeight === 1920;
            }""")

            def expect_controls(opacity):
                for control in [page.locator('#studioReelFullscreen'), play_button, progress]:
                    expect(control).to_have_css('opacity', opacity)

            play_button.click()
            expect_controls('0')
            page.keyboard.press('Shift')
            expect_controls('1')
            play_button.click()
            assert video.evaluate('(video) => video.paused')
            expect_controls('1')

            for screen_width, screen_height in ([(390, 844)] if width == 390 else [(1920, 1080), (1440, 900)]):
                page.set_viewport_size({'width':screen_width, 'height':screen_height})
                fullscreen.click()
                page.wait_for_function("document.fullscreenElement?.id === 'studio-reel-player'")
                assert video.evaluate("""(video) => {
                    const bounds = video.getBoundingClientRect();
                    const computed = getComputedStyle(video);
                    return video.paused && computed.objectFit === 'contain' && computed.maxHeight === 'none'
                        && bounds.x === 0 && bounds.y === 0
                        && bounds.width === innerWidth && bounds.height === innerHeight;
                }""")
                expect_controls('1')
                shot = screenshot_dir / f'studio-reel-fullscreen-{screen_width}x{screen_height}'
                page.screenshot(path=str(shot) + '.png')
                play_button.click()
                page.wait_for_function("""() => {
                    const video = document.getElementById('studioReelVideo');
                    return video.currentTime > 0 && !video.paused && !video.muted && video.volume > 0
                        && video.captureStream().getAudioTracks().length > 0;
                }""")
                expect_controls('0')
                page.screenshot(path=str(shot) + '-controls-hidden.png')

                if screen_width == 390:
                    touch = context.new_cdp_session(page)
                    touch.send('Input.dispatchTouchEvent', {
                        'type':'touchStart', 'touchPoints':[{'x':195, 'y':422}],
                    })
                    touch.send('Input.dispatchTouchEvent', {'type':'touchEnd', 'touchPoints':[]})
                    touch.detach()
                else:
                    page.mouse.move(screen_width // 2, screen_height // 3)
                expect_controls('1')
                assert video.evaluate('(video) => !video.paused')
                page.get_by_role('button', name='Exit full screen', exact=True).click()
                page.wait_for_function("document.fullscreenElement === null")
                assert video.evaluate('(video) => !video.paused')
                play_button.click()
                assert video.evaluate('(video) => video.paused')
                expect_controls('1')

            page.set_viewport_size({'width':width, 'height':1000})
            if width == 390:
                # Exercise the iPhone video API branch with an instrumented native method.
                context.add_init_script("""Object.defineProperties(HTMLVideoElement.prototype, {
                    webkitSupportsFullscreen: {value: true},
                    webkitEnterFullscreen: {value: function() {
                        this.dataset.nativeFullscreen = navigator.userActivation.isActive ? 'yes' : 'no';
                    }}
                });""")
                page.reload()
                page.get_by_role('button', name='Full screen', exact=True).click()
                expect(video).to_have_attribute('data-native-fullscreen', 'yes')
                assert page.evaluate('document.fullscreenElement === null')
                assert video.evaluate('(video) => video.paused && !video.muted')
        item('reel button → progress → ready',reel)
        def bed():
            visit('/create')
            page.locator('#create-v2-open-bed').click()
            page.locator('#create-v2-bed-title').fill(f'Core bed {width}')
            page.locator('#create-v2-bed-description').fill('A calm synthetic instrumental')
            page.locator('#create-v2-bed-submit').click()
            page.wait_for_url('**/progress/*');ready()
        item('background music → progress → ready',bed)
        def clips():
            visit('/dashboard')
            expect(page.locator('main')).to_contain_text(title)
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
        def account():
            visit('/account')
            form=page.locator('form[action$="/account/profile"]')
            form.locator('[name=name]').fill(f'Core saved {width}')
            form.locator('button[type=submit]').click()
            page.wait_for_url('**/account')
            expect(form.locator('[name=name]')).to_have_value(f'Core saved {width}')
            page.reload();expect(form.locator('[name=name]')).to_have_value(f'Core saved {width}')
        item('Account save + reload',account)
        def logout():
            page.locator('#sh-avatar-btn').click()
            page.locator('#sh-avatar-drop form[action$="/logout"] button[type=submit]').click()
            page.wait_for_url(args.origin+'/')
            visit('/login');expect(page.locator('input[name=email]')).to_be_visible()
        item('logout',logout)
        def public():
            visit('/player/core-smoke-public');play(page,'pub')
        item('public player playback',public)
        item('Admin login',lambda:login(os.environ['SHRANG_SMOKE_ADMIN']))
        if width == 1440:
            visit('/admin/lyrics-writer')
            expect(page.locator('[name="notes"]')).to_have_value(re.compile('rhyme and radif'))
            expect(page.locator('[name="examples"]')).to_have_value('')
            page.screenshot(path=str(Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / 'lyrics-writer-1440.png'))
        for label,path in [('dashboard','/admin'),('jobs','/admin/jobs')]:
            item('Admin '+label,lambda path=path:visit(path))
        def showcase():
            visit('/admin/clips')
            songs_link = page.locator('.admin-sidebar__nav').get_by_role('link', name='User songs', exact=True)
            songs_link.click()
            expect(songs_link).to_have_attribute('aria-current', 'page')
            if width == 1440:
                song = page.locator('[data-user-song]').filter(has_text='Synthetic public song for the admin preview')
                expect(song).to_be_visible()
                expect(song.get_by_role('link')).to_have_attribute('href', re.compile(r'/admin/jobs\?search=.*#job-'))
                song.get_by_role('button', name='Play preview').click()
                page.wait_for_function("document.querySelector('[data-showcase-audio]').currentTime > 0")
                page.get_by_role('button', name='Close preview').click()
                output = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent / 'admin-user-songs-1440.png'
                page.evaluate('window.scrollTo(0, 0)')
                page.screenshot(path=str(output), animations='disabled')
            link = page.locator('.admin-sidebar__nav').get_by_role('link', name='Showcase', exact=True)
            expect(link).to_be_visible()
            expect(link).not_to_have_attribute('aria-current', 'page')
            if width != 1440:
                return
            link.click()
            expect(link).to_have_attribute('aria-current', 'page')
            expect(link).to_have_class(re.compile(r'\bactive\b'))
            evidence = Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
            picker = page.locator('.showcase-song').filter(has_text='Shrang smoke song')
            expect(picker).to_be_visible()
            expect(page.get_by_text('On Discover now', exact=True)).to_be_visible()
            expect(page.get_by_role('link', name='Showcase')).to_be_visible()
            preview = picker.get_by_role('button', name='Preview Shrang smoke song')
            preview.click()
            audio = page.locator('[data-showcase-audio]')
            expect(audio).to_be_visible()
            page.wait_for_function("document.querySelector('[data-showcase-audio]').currentTime > 0")
            page.get_by_role('button', name='Close preview').click()
            page.screenshot(path=str(evidence / 'admin-showcase-discover-1440.png'), full_page=True, animations='disabled')

            picker.get_by_role('button', name='+ Add to Discover').click()
            expect(picker.get_by_role('button', name='✓ On Discover')).to_be_disabled()
            expect(page.locator('[data-showcase-status]')).to_have_text('Saved')
            rows = page.locator('[data-order-id]')
            expect(rows).to_have_count(2)
            rows.filter(has_text='Shrang smoke song').drag_to(rows.first, target_position={'x': 20, 'y': 10})
            expect(rows.first).to_contain_text('Shrang smoke song')
            expect(page.locator('[data-showcase-status]')).to_have_text('Saved')
            rows.filter(has_text='Shrang smoke song').get_by_role('button', name='Remove').click()
            expect(rows).to_have_count(1)
            expect(picker.get_by_role('button', name='+ Add to Discover')).to_be_enabled()

            page.get_by_role('link', name='Homepage', exact=True).click()
            page.get_by_role('link', name=re.compile('Users who allowed')).click()
            page.get_by_role('button', name='Place in selected slot').click()
            hero = page.locator('[data-slot="hero"]')
            expect(hero).to_contain_text('Homepage smoke reel')
            expect(page.locator('[data-showcase-status]')).to_have_text('Saved')
            page.get_by_role('radio', name='Song 3').check()
            page.get_by_role('button', name='Place in selected slot').click()
            slot = page.locator('[data-slot="2"]')
            expect(slot).to_contain_text('Homepage smoke reel')
            page.screenshot(path=str(evidence / 'admin-showcase-homepage-1440.png'), full_page=True, animations='disabled')
            hero.get_by_role('button', name='Remove').click()
            expect(hero).to_contain_text('From Discover')
            slot.get_by_role('button', name='Remove').click()
            expect(slot).to_contain_text('From Discover')
        item('Admin clips, User songs preview and Showcase autosave', showcase)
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
            tabs = page.locator('[data-pashto-tab]')
            expect(tabs).to_have_text(['Where it runs', 'Letter sounds', 'Harakat AI rules', 'Word dictionary'])
            for tab, name in [('where-it-runs', 'Where it runs'), ('letter-sounds', 'Letter sounds'),
                              ('harakat-rules', 'Harakat AI rules'), ('dictionary', 'Word dictionary')]:
                tabs.get_by_text(name, exact=True).click()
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
                with page.expect_response(lambda response: action in response.url and response.request.method == 'POST') as request:
                    button.click()
                assert request.value.status == status
                assert page.evaluate('window.pashtoSameDocument === true')

            tabs.get_by_text('Where it runs', exact=True).click()
            where = page.locator('#where-it-runs')
            expect(where).to_contain_text('Skipped 0 poems that did not look like Pashto.')
            save_action(where.get_by_role('button', name='Save', exact=True), '/pashto-pronunciation/settings')
            expect(where.locator('[data-feedback]')).to_contain_text('Saved')
            tabs.get_by_text('Letter sounds', exact=True).click()
            sounds = page.locator('#letter-sounds')
            letter = sounds.get_by_role('switch').first
            save_action(letter, '/pashto-pronunciation/sounds')
            expect(sounds.locator('[data-feedback]')).to_contain_text('Saved')
            save_action(sounds.get_by_role('button', name='Reset to default'), '/pashto-pronunciation/sounds')
            expect(sounds.locator('[data-feedback]')).to_contain_text('Saved')

            tabs.get_by_text('Harakat AI rules', exact=True).click()
            rules = page.locator('#harakat-rules')
            expect(rules).to_contain_text('Before singing, an AI adds vowel marks (harakat) to Pashto lyrics.')
            expect(rules.locator('.rule-heading').nth(2)).to_have_text('Rule 3 Built-in')
            expect(rules.locator('.rule').nth(0)).to_contain_text('Stops the singer from cutting off vowel endings')
            expect(rules.locator('.rule').nth(1)).to_contain_text("sounding 'che', not 'chi-e'.")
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

            tabs.get_by_text('Word dictionary', exact=True).click()
            editor = dictionary.locator('#word-editor')
            editor.locator('[name=word]').fill('not a Pashto word')
            save_action(editor.get_by_role('button', name='Save word'), '/pashto-pronunciation/words', 422)
            expect(editor.locator('[data-feedback]')).to_contain_text('Enter one word using Pashto letters.')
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
            expect(editor.locator('[name=word]')).to_have_value(waiting)
            if width == 1440:
                editor.locator('[name=sing_as]').fill('منړه')
            save_action(editor.get_by_role('button', name='Save word'), '/pashto-pronunciation/words/')
            expect(row).to_have_count(0)
            expect(editor.locator('[name=marked]')).to_be_focused()
            expect(page).to_have_url(re.compile('source=waiting'))
            approved = dictionary.locator(f'[data-word-row="{approve}"]')
            save_action(approved.get_by_role('button', name='Approve'), '/pashto-pronunciation/words/approve')
            expect(approved).to_have_count(0)

            dictionary.get_by_role('link', name=re.compile('Corrected by admin')).click()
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
            expect(editor.get_by_role('button', name='Delete word')).to_be_visible()
            page.once('dialog', lambda dialog: dialog.accept())
            save_action(editor.get_by_role('button', name='Delete word'), '/pashto-pronunciation/words/admin')
            expect(dictionary.locator(f'[data-word-row="{word}"]')).to_have_count(0)

            dictionary.get_by_role('link', name=re.compile('^Learned')).click()
            learned = dictionary.locator('[data-word-row="اوبه"]')
            learned.get_by_role('link', name='Correct').click()
            expect(editor.locator('[name=word]')).to_have_value('اوبه')
            save_action(editor.get_by_role('button', name='Save word'), '/pashto-pronunciation/words/')
            expect(learned).to_have_count(0)
            dictionary.get_by_role('link', name=re.compile('Corrected by admin')).click()
            learned.get_by_role('link', name='Correct').click()
            expect(editor.get_by_role('button', name='Back to learned')).to_be_visible()
            page.once('dialog', lambda dialog: dialog.accept())
            save_action(editor.get_by_role('button', name='Back to learned'), '/pashto-pronunciation/words')
            expect(learned).to_have_count(0)
            expect(dictionary.locator('[data-feedback]')).to_contain_text('learned version is active')

            removed = dictionary.locator(f'[data-word-row="{waiting}"]')
            removed.get_by_text('Remove', exact=True).click()
            expect(removed).to_contain_text(f'Remove {waiting}? Shrang will stop guiding this word.')
            removed.get_by_role('button', name='Cancel').click()
            expect(removed.get_by_role('button', name='Confirm removal')).to_be_hidden()
            removed.get_by_text('Remove', exact=True).click()
            save_action(removed.get_by_role('button', name='Confirm removal'), '/pashto-pronunciation/words/not-guided')
            expect(removed).to_have_count(0)
            expect(dictionary.locator('[data-feedback]')).to_contain_text('Shrang will stop guiding this word.')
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
                form.locator('button[type=submit]').click()
                expect(page.locator('#sh-action-dialog')).to_be_visible()
                with page.expect_navigation(wait_until='domcontentloaded'):
                    page.locator('#sh-action-confirm').click()
                expect(page.locator('#pricing-credit_cost_song_60')).to_have_value(str(value))
            stale=context.new_page()
            stale.goto(args.origin+'/create',wait_until='domcontentloaded')
            stale.evaluate('sessionStorage.clear()'); stale.reload()
            save_price(9)
            stale.locator('#create-v2-next').click()
            stale.locator('#create-v2-lyrics').fill('Synthetic winter light')
            stale.locator('#create-v2-next').click()
            stale.locator('[data-style-choice=""]').click()
            stale.locator('#create-v2-next').click()
            stale.locator('.create-v2__voice-card:has([value="no_preference"])').click()
            stale.locator('.create-v2__option-card:has([value="60"])').click()
            stale.locator('#create-v2-next').click()
            stale.locator('#create-v2-song-submit').click()
            expect(stale.locator('[data-pricing-message]')).to_contain_text('Prices changed')
            expect(stale.locator('#create-v2-uses-balance')).to_contain_text('9 credits')
            stale.locator('#create-v2-song-submit').click()
            expect(stale.locator('#create-v2-credit-required')).to_have_text('9 credits')
            stale.close()
            visit('/pricing'); expect(page.locator('main')).to_contain_text('≈ 11 songs')
            expect(page.locator('main')).to_contain_text('1 song = 60 seconds with cover')
            save_price(8)
            visit('/pricing'); expect(page.locator('main')).to_contain_text('≈ 12 songs')
            expect(page.locator('main')).to_contain_text('20 free credits')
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
            expect(page.locator('main')).to_contain_text('New accounts get 20 free credits')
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
