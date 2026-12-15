"""Run with the SHRANG_WRITER_BROWSER_DIR fixtures from CreateV2Test. All traffic is intercepted."""
import os
import sys
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

root = Path(__file__).resolve().parents[2]
fixtures = Path(sys.argv[1]).resolve()
shots = Path(sys.argv[2]) if len(sys.argv) > 2 else None
submissions = []
errors = []
balance = 14
price = 6
sample = 'A light above the city\nA shadow on the road'


def serve(route):
    request = route.request
    path = urlsplit(request.url).path
    if request.method == 'POST':
        if path == '/create/song':
            submissions.append(parse_qs(request.post_data, keep_blank_values=True))
            return route.fulfill(status=200, body='Intercepted')
        if path.endswith('/intent'):
            return route.fulfill(json={'intent': 'unsure'})
        if path.endswith('/lyrics'):
            return route.fulfill(json={'lyrics': sample, 'writer_link': 'fixture'})
        return route.fulfill(json={})
    if path == '/create/pricing':
        return route.fulfill(json={'prices': {'credit_cost_song_30': price, 'credit_cost_song_60': 8,
                                              'credit_cost_song_180': 10, 'credit_cost_bed': 5}, 'spendable': balance})
    if path == '/create':
        return route.fulfill(content_type='text/html', body=(fixtures / f'{locale}.html').read_text())
    asset = root / 'public' / path.lstrip('/')
    if asset.is_file() and '..' not in path:
        return route.fulfill(path=asset)
    return route.fulfill(status=204)


with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.getenv('SHRANG_BROWSER_EXECUTABLE'), args=['--no-sandbox'])

    def start():
        page = browser.new_page(viewport={'width': width, 'height': 900})
        page.set_default_timeout(4000)
        page.on('pageerror', lambda exc: errors.append(exc.name))
        page.route('**/*', serve)
        page.goto('http://localhost/create')
        return page

    def shot(stage):
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        if shots and locale in ['en', 'ps', 'ar']:
            shots.mkdir(exist_ok=True, parents=True)
            page.evaluate("Promise.all(document.getAnimations().filter(a=>a.effect.getTiming().iterations !== Infinity).map(a=>a.finished.catch(()=>{})))")
            page.screenshot(path=str(shots / f'{locale}-{width}-{stage}.png'))

    for width in [390, 1440]:
        for locale in ['ps', 'ar', 'fa', 'ur', 'en']:
            page = start()
            expect(page.locator('html')).to_have_attribute('dir', 'ltr' if locale == 'en' else 'rtl')
            shot('choice')
            page.click('[data-choice=have]')
            expect(page.locator('#create-v2-prev')).to_be_visible()
            expect(page.locator('#create-v2-selected-language')).to_have_attribute('data-language', 'fa_af' if locale == 'fa' else locale)
            shot('language')
            page.click('#create-v2-next')
            expect(page.locator('[data-quick-notice] a')).to_be_visible()
            expect(page.locator('#create-v2-quick')).to_be_in_viewport()
            assert page.locator('#create-v2-quick').evaluate('el=>el.scrollWidth <= el.clientWidth')
            shot('lyrics')
            page.close()
        print('PASS localized layouts', width, flush=True)

    for option in ['write', 'have', 'bed']:
        page = start()
        page.click(f'[data-choice={option}]')
        page.click('#create-v2-close-bed' if option == 'bed' else '#create-v2-prev')
        expect(page.locator('[data-choice-screen]')).to_be_visible()
        page.click(f'[data-choice={option}]')
        page.go_back()
        expect(page.locator('[data-choice-screen]')).to_be_visible()
        page.close()
    print('PASS first-step and browser Back for all choices', flush=True)

    def lyrics_step():
        page.click('[data-choice=have]')
        page.click('#create-v2-next')
        page.fill('#create-v2-lyrics', sample)

    def review():
        for step in range(3, 7):
            page.click('#create-v2-next')
            expect(page.locator(f'[data-step="{step}"]')).to_be_visible()

    page = start()
    lyrics_step()
    review()
    for step in range(5, 0, -1):
        page.go_back()
        expect(page.locator(f'[data-step="{step}"]')).to_be_visible()
    page.go_back()
    page.click('[data-choice=write]')
    page.click('#create-v2-next')
    expect(page.locator('#create-v2-quick')).to_be_hidden()
    page.fill('#create-v2-topic', 'Synthetic idea')
    page.go_back()
    page.go_back()
    page.click('[data-choice=have]')
    page.click('#create-v2-next')
    expect(page.locator('#create-v2-lyrics')).to_have_value(sample)
    page.go_back()
    page.go_back()
    page.click('[data-choice=write]')
    page.click('#create-v2-next')
    expect(page.locator('#create-v2-topic')).to_have_value('Synthetic idea')
    page.click('#create-v2-next')
    expect(page.locator('#create-v2-quick')).to_be_visible()
    page.click('#create-v2-quick')
    page.wait_for_url('**/create/song')
    assert submissions.pop()['writer_link'] == ['fixture']
    page.close()
    print('PASS six steps, browser history, separate drafts and writer shortcut', flush=True)

    page = start()
    page.click('[data-choice=bed]')
    page.fill('#create-v2-bed-description', 'Quiet')
    page.click('#create-v2-close-bed')
    lyrics_step()
    page.fill('#create-v2-lyrics', '')
    page.click('#create-v2-quick')
    expect(page.locator('#create-v2-lyrics-error')).to_be_visible()
    page.locator('#create-v2-lyrics').evaluate('el=>el.dataset.characterLimit="5"')
    page.fill('#create-v2-lyrics', sample)
    page.click('#create-v2-quick')
    expect(page.locator('#create-v2-lyrics-error')).to_be_visible()
    assert not submissions
    page.go_back()
    page.go_back()
    page.click('[data-choice=bed]')
    expect(page.locator('#create-v2-bed-description')).to_have_value('Quiet')
    page.close()
    print('PASS background music draft and empty or over-limit lyrics', flush=True)

    page = start()
    lyrics_step()
    balance = 1
    page.click('#create-v2-quick')
    expect(page.locator('#create-v2-credit-backdrop')).to_be_visible()
    assert not submissions
    page.close()
    balance = 14
    price = 7
    page = start()
    lyrics_step()
    page.click('#create-v2-quick')
    expect(page.locator('[data-pricing-message]')).to_be_visible()
    expect(page.locator('[data-quick-cost]')).to_contain_text('7')
    assert not submissions
    page.close()
    print('PASS insufficient credits and refreshed quote', flush=True)

    for quick in [False, True]:
        page = start()
        lyrics_step()
        page.click('#create-v2-next')
        page.fill('#create-v2-direction', 'Gentle')
        if quick:
            page.click('[data-style-choice]:not([data-style-choice=""])')
            page.click('#create-v2-prev')
            button = '#create-v2-quick'
        else:
            for step in [4, 5]:
                page.click('#create-v2-next')
            page.click('label:has([name=song_length][value="30"])')
            page.click('#create-v2-next')
            button = '#create-v2-song-submit'
        page.click(button)
        expect(page.locator('[data-pricing-message]')).to_be_visible()
        page.click(button)
        page.wait_for_url('**/create/song')
        page.close()
    assert len(submissions) == 2 and submissions[0] == submissions[1]
    for key, expected in {'style': '', 'voice': 'no_preference', 'song_length': '30', 'quoted_cost': '7',
                          'language': 'en', 'creative_direction': 'Gentle', 'lyrics': sample.replace('\n', '\r\n')}.items():
        assert submissions[1][key] == [expected], key
    assert len(submissions[1]['legal_version']) == 1
    assert not errors
    print('PASS identical form payload including legal version, direction, automatic defaults and live cost')
    browser.close()
