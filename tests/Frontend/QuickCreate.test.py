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
            expect(page.locator('[data-choice-screen]')).to_be_hidden()
            expect(page.locator('#create-v2-prev')).to_be_visible()
            expect(page.locator('#create-v2-selected-language')).to_have_attribute('data-language', 'fa_af' if locale == 'fa' else locale)
            shot('language')
            page.click('#create-v2-next')
            expect(page.locator('[data-choice]')).to_have_count(3)
            shot('choice')
            page.click('[data-choice=have]')
            expect(page.locator('#create-v2-quick, [data-quick-cost]')).to_have_count(0)
            expect(page.locator('#create-v2-next')).to_be_in_viewport()
            shot('lyrics')
            page.close()
        print('PASS localized layouts', width, flush=True)

    width = 390
    for locale, instruction in [('en', 'Write a song about my mother'), ('ps', 'سندره جوړه کړه'),
                                ('fa', 'یک آهنگ بساز'), ('ur', 'گانا لکھو'), ('ar', 'اكتب أغنية عن أمي')]:
        page = start()
        page.click('#create-v2-next')
        page.click('[data-choice=write]')
        topic = page.locator('#create-v2-topic')
        editor = page.locator('#create-v2-lyrics')
        poem = page.locator('#create-v2-idea-poem')
        idea = page.locator('#create-v2-lyrics-idea')
        lines = ['The sun is rising', 'Above the hill', 'I hear your voice', 'The air is still']
        for i, line in enumerate(lines):
            if i:
                topic.press('Enter')
            topic.press_sequentially(line)
            expect(poem).to_be_hidden()
        page.click('#create-v2-next')
        expect(poem).to_be_visible()
        shot('poem-check')
        page.click('#create-v2-use-poem')
        expect(editor).to_have_value('\n'.join(lines))
        editor.fill(instruction)
        expect(idea).to_be_hidden()
        page.click('#create-v2-next')
        expect(idea).to_be_visible()
        shot('idea-check')
        page.click('#create-v2-move-idea')
        expect(topic).to_have_value(instruction)
        for value in ['A quiet evening', '\n'.join(lines[:2]), '\n'.join(lines[:3]), '\n'.join(lines)]:
            page.close()
            page = start()
            page.click('#create-v2-next')
            page.click('[data-choice=write]')
            page.fill('#create-v2-topic', value)
            page.click('#create-v2-next')
            if value.count('\n') == 3:
                page.click('#create-v2-keep-idea')
            expect(page.locator('#create-v2-idea-poem')).to_be_hidden()
            expect(page.locator('#create-v2-topic')).to_have_value(value)
            expect(page.locator('#create-v2-lyrics')).to_have_value(sample)
        page.click('[data-change-choice]')
        page.click('[data-choice=have]')
        for value in [sample, '\n'.join(lines[:3]), instruction]:
            page.fill('#create-v2-lyrics', value)
            page.click('#create-v2-next')
            if value == instruction:
                page.click('#create-v2-keep-lyrics')
            expect(page.locator('[data-step="3"]')).to_be_visible()
            page.click('#create-v2-prev')
            expect(page.locator('#create-v2-lyrics')).to_have_value(value)
        page.close()
    print('PASS Continue only, both switches and both keep actions, short poems and ideas', flush=True)

    page = start()
    page.click('#create-v2-next')
    page.click('[data-choice=have]')
    page.fill('#create-v2-lyrics', sample)
    page.locator('[data-edit-step="1"]').first.click()
    page.click('.create-v2__language-row:has(input[value="ps"])')
    expect(page.locator('#create-v2-lyrics')).to_have_value(sample)
    expect(page.locator('#create-v2-lyrics')).to_be_visible()
    assert 'سهار' in page.get_attribute('#create-v2-lyrics', 'placeholder')
    page.close()
    for option in ['write', 'have', 'bed']:
        page = start()
        page.click('#create-v2-next')
        page.click(f'[data-choice={option}]')
        page.click('#create-v2-close-bed' if option == 'bed' else '#create-v2-prev')
        expect(page.locator('[data-choice-screen]')).to_be_visible()
        page.click(f'[data-choice={option}]')
        page.go_back()
        expect(page.locator('[data-choice-screen]')).to_be_visible()
        page.close()
    print('PASS first-step and browser Back for all choices', flush=True)

    def lyrics_step():
        if not page.locator('[data-choice-screen]').is_visible():
            page.click('#create-v2-next')
        page.click('[data-choice=have]')
        page.fill('#create-v2-lyrics', sample)

    def review():
        for step in range(3, 7):
            page.click('#create-v2-next')
            expect(page.locator(f'[data-step="{step}"]')).to_be_visible()

    page = start()
    lyrics_step()
    review()
    for step in range(5, 1, -1):
        page.go_back()
        expect(page.locator(f'[data-step="{step}"]')).to_be_visible()
    page.go_back()
    page.click('[data-choice=write]')
    expect(page.locator('#create-v2-quick')).to_be_hidden()
    page.fill('#create-v2-topic', 'Synthetic idea')
    page.go_back()
    page.click('[data-choice=have]')
    expect(page.locator('#create-v2-lyrics')).to_have_value(sample)
    page.go_back()
    page.click('[data-choice=write]')
    expect(page.locator('#create-v2-topic')).to_have_value('Synthetic idea')
    page.click('#create-v2-next')
    expect(page.locator('#create-v2-lyrics')).to_have_value(sample)
    expect(page.locator('#create-v2-quick, [data-quick-cost]')).to_have_count(0)
    review()
    expect(page.locator('#create-v2-song-submit')).to_be_visible()
    expect(page.locator('[data-step="6"] [data-legal-acceptance]')).to_be_visible()
    assert not submissions
    page.close()
    print('PASS seven steps, browser history, separate drafts and writer review', flush=True)

    page = start()
    page.click('[data-start-bed]')
    page.fill('#create-v2-bed-description', 'Quiet')
    page.click('#create-v2-close-bed')
    lyrics_step()
    page.fill('#create-v2-lyrics', '')
    page.click('#create-v2-next')
    expect(page.locator('#create-v2-lyrics-error')).to_be_visible()
    page.locator('#create-v2-lyrics').evaluate('el=>el.dataset.characterLimit="5"')
    page.fill('#create-v2-lyrics', sample)
    page.click('#create-v2-next')
    expect(page.locator('#create-v2-lyrics-error')).to_be_visible()
    assert not submissions
    page.go_back()
    page.click('[data-choice=bed]')
    expect(page.locator('#create-v2-bed-description')).to_have_value('Quiet')
    page.close()
    print('PASS background music draft and empty or over-limit lyrics', flush=True)
    assert not errors
    browser.close()
