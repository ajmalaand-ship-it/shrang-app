"""Run with the isolated Create and Help HTML directories, then a screenshot directory."""
import os
import sys
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect

create, articles, output = map(Path, sys.argv[1:4])
output.mkdir(exist_ok=True)
with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.environ['SHRANG_BROWSER_EXECUTABLE'], args=['--no-sandbox'])
    for lang in ['en', 'ps']:
        page = browser.new_page(viewport={'width': 390, 'height': 844})
        page.set_default_timeout(3000)
        def serve(route):
            path = urlsplit(route.request.url).path
            asset = Path('public'+path)
            if path == '/create':
                route.fulfill(path=create/(lang+'.html'), content_type='text/html')
            elif '/help/' in path:
                name = lang+'-'+path.split('/')[-1]+'.html'
                route.fulfill(path=articles/name, content_type='text/html')
            elif asset.suffix in ['.css', '.woff2', '.js', '.svg', '.png', '.webp'] and asset.is_file():
                route.fulfill(path=asset)
            else:
                route.abort()
        page.route('**/*', serve)
        page.goto('http://localhost/create')
        page.add_style_tag(content='* {transition:none!important; scroll-behavior:auto!important}')
        find = page.locator
        assert find('html').get_attribute('dir') == ('rtl' if lang == 'ps' else 'ltr')
        def snap(name):
            page.screenshot(path=output/(lang+'-'+name+'.png'))
        def open_step(slug):
            with page.expect_response(lambda response: response.url.endswith('/'+slug)):
                find('[data-step-help]').click()
            find('#create-step-help .help-body').wait_for()
            assert page.url.endswith('/create')
        def close():
            find('[data-close-guide]').click()
            expect(find('#create-step-help')).to_be_hidden()
        card = find('[data-first-guide]')
        expect(card).to_be_visible()
        snap('card')
        find('#sh-avatar-btn').click()
        mobile = find('[data-bed-account] + [data-help-account]')
        expect(mobile).to_be_in_viewport()
        assert mobile.get_attribute('href').endswith('/ps/help' if lang == 'ps' else '/help')
        snap('menu')
        page.reload()
        find('[data-read-guide]').click()
        find('#create-step-help ol').wait_for()
        expect(find('#create-step-help li')).to_have_count(6)
        snap('guide')
        with page.expect_response(lambda r: r.url.endswith('/birthday-song')):
            find('[data-guide=birthday-song]').click()
        find('#create-step-help .help-body').wait_for()
        close()
        find('[data-dismiss-guide]').click()
        page.reload()
        expect(card).to_be_hidden()
        open_step('song-languages')
        close()
        find('#create-v2-next').click()
        open_step('create-your-first-song')
        close()
        find('[data-choice=have]').click()
        editor = find('#create-v2-lyrics')
        poem = 'Morning light\nA quiet river' if lang == 'en' else 'د سهار رڼا\nد سیند غاړه'
        editor.fill(poem)
        open_step('paste-your-poem')
        snap('panel')
        page.keyboard.press('Escape')
        expect(editor).to_have_value(poem)
        for slug in ['style-and-voice', 'style-and-voice', 'song-lengths', 'song-privacy']:
            find('#create-v2-next').click()
            open_step(slug)
            close()
        expect(editor).to_have_value(poem)
        page.evaluate("localStorage.clear(); sessionStorage.clear()")
        page.reload()
        find('#create-v2-next').click()
        find('[data-choice=write]').click()
        idea = find('#create-v2-topic')
        idea.fill('Sara')
        open_step('write-for-me')
        with page.expect_response(lambda r: r.url.endswith('/birthday-song')):
            find('[data-guide=birthday-song]').click()
        find('#create-step-help .help-body').wait_for()
        close()
        expect(idea).to_have_value('Sara')
        page.evaluate("localStorage.clear(); sessionStorage.clear()")
        page.reload()
        find('[data-start-bed]').click()
        open_step('background-music')
        close()
        page.set_viewport_size({'width': 1320, 'height': 850})
        nav = find('.sh-nav__links li:has([data-bed-nav]) + li [data-help-nav]')
        expect(nav).to_be_visible()
        assert nav.get_attribute('href') == mobile.get_attribute('href')
        snap('desktop')
        page.close()
        print(lang, 'passed')
    browser.close()
