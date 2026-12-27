"""Run against the isolated ClipSharingPrivacyTest fixture directory."""
import sys
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect

fixtures = Path(sys.argv[1])
assets = Path(__file__).resolve().parents[2] / 'public'
with sync_playwright() as pw:
    browser = pw.chromium.launch(args=['--no-sandbox', '--disable-gpu'])
    for role in ('admin', 'user'):
        for width in (390, 1440):
            page = browser.new_page(viewport={'width': width, 'height': 844})
            page.set_default_timeout(3500)
            def serve(route):
                url = urlsplit(route.request.url)
                if url.hostname != 'localhost' or route.request.method != 'GET':
                    return route.abort()
                if url.path == '/studio-fixture':
                    return route.fulfill(path=fixtures / ('link-' + role + '.html'))
                if url.path == '/dashboard':
                    return route.fulfill(body='Dashboard')
                if url.path.startswith('/storage/'):
                    return route.fulfill(path=fixtures / 'audio.mp3')
                path = assets / url.path.lstrip('/')
                if path.suffix in ('.css', '.js', '.woff2', '.png', '.svg') and path.is_file():
                    return route.fulfill(path=path)
                route.abort()
            page.route('**/*', serve)
            page.add_init_script("""
                Object.defineProperty(navigator, 'clipboard', {value: {writeText: async text => {
                    if (window.blocked) throw Error();
                    window.copied = text;
                }}});
            """)
            page.goto('http://localhost/studio-fixture')
            expect(page.locator('[data-send-file],[data-share-reel],a[href*="wa.me"]')).to_have_count(0)
            if role == 'admin':
                page.locator('.ws-options summary').first.click()
            button = page.locator('[data-copy-player]')
            url = button.get_attribute('data-copy-player')
            assert url.startswith('http://localhost/player/')
            button.click()
            expect(button).to_have_text('Link copied')
            assert page.evaluate('window.copied') == url
            page.evaluate('window.blocked=true')
            button.click()
            field = page.locator('.song-link input')
            expect(field).to_be_visible()
            expect(field).to_have_value(url)
            assert field.evaluate('e => e.selectionEnd - e.selectionStart') == len(url)
            if role == 'admin':
                page.go_back()
                expect(button).to_be_hidden()
            for panel in ('studio-cover', 'studio-audio-regenerate'):
                if role == 'admin':
                    page.locator('#ws-improve > summary').click()
                page.locator('[data-change-card="' + panel + '"]').click()
                target = page.locator('#' + panel)
                expect(target).to_be_visible()
                if width == 390:
                    page.go_back()
                else:
                    target.locator('[data-panel-back]').click()
                expect(target).to_be_hidden()
            page.locator('[data-open-reel]').first.click()
            expect(page.locator('#studio-reel-creation')).to_be_visible()
            page.go_back()
            expect(page.locator('#studio-reel-creation')).to_be_hidden()
            page.locator('[data-song-back]').click()
            expect(page).to_have_url('http://localhost/dashboard')
            page.close()
            print('PASS', role, width)
