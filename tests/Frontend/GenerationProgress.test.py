"""Rendered isolated Laravel fixtures; every HTTP request intercepted, no generation calls."""
import argparse
import json
import mimetypes
import os
from html.parser import HTMLParser
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect

parser = argparse.ArgumentParser()
parser.add_argument('fixtures', type=Path)
args = parser.parse_args()
root = Path(__file__).resolve().parents[2]
class StateParser(HTMLParser):
    state = None
    def handle_starttag(self, tag, attrs):
        data = dict(attrs)
        if data.get('id') == 'shrang-progress': self.state = json.loads(data['data-state'])
def read_state(html):
    p = StateParser(); p.feed(html); return p.state
errors, results = [], []
with sync_playwright() as p:
    executable = os.environ.get('SHRANG_BROWSER_EXECUTABLE', '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell')
    browser = p.chromium.launch(executable_path=executable, headless=True, args=['--no-sandbox', '--disable-gpu'])
    for width in [390, 1440]:
        for action in ['song', 'bed', 'song-regeneration', 'bed-regeneration', 'cover', 'reel']:
            for stage in ['queued', 'generating', 'saving', 'delayed', 'done', 'failed']:
                html = (args.fixtures / f'progress-{action}-{stage}.html').read_text().replace('https://shrang.com', 'https://progress.test')
                state = read_state(html)
                context = browser.new_context(viewport={'width': width, 'height': 940})
                page = context.new_page(); page.clock.install()
                page.on('pageerror', lambda error: errors.append(str(error)))
                events, polls = [], []
                def route(r):
                    path = urlsplit(r.request.url).path
                    if r.request.method == 'POST':

                        if not path.endswith('/event'):
                            assert not any(x in path for x in ['/create/song','/create/bed','/retry','/audio/regenerate','/cover','/reel']), 'Unexpected generation POST'
                            r.fulfill(status=200, content_type='application/json', body='{}'); return
                        data = json.loads(r.request.post_data or '{}')
                        assert set(data) == {'event', 'event_id', '_token'}
                        events.append(data['event']); r.fulfill(status=200, content_type='application/json', body='{}'); return
                    if '/job-status/' in path:
                        polls.append(True); r.fulfill(status=200, content_type='application/json', body=json.dumps(state)); return
                    if path.startswith('/progress/'):
                        r.fulfill(status=200, content_type='text/html', body=html); return
                    asset = root / 'public' / path.lstrip('/')
                    r.fulfill(status=200, content_type=mimetypes.guess_type(str(asset))[0] or 'text/plain', body=asset.read_bytes() if asset.is_file() else b'')
                page.route('**/*', route)
                page.goto('https://progress.test/progress/' + state['id'])
                screen = page.locator('#shrang-progress')
                expect(screen.locator('[data-title]')).to_have_text(state['title'])
                expect(screen.locator('[data-stage]')).to_have_count(4)
                assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), (width, action, stage, 'overflow')
                assert screen.bounding_box()['width'] <= 520
                expect(screen.locator('[data-typical]')).to_be_hidden()
                assert not page.locator('[role=progressbar][aria-valuenow]').count()
                if stage == 'delayed':
                    expect(screen.locator('[data-delayed]')).to_be_visible()
                    expect(screen.locator('[data-status]')).to_have_text('Still working…')
                elif stage == 'failed':
                    expect(screen.locator('[data-failure]')).to_be_visible()
                    expect(screen.locator('[data-released]')).to_be_hidden()
                    expect(screen.locator('[data-retry]')).to_be_visible()
                elif stage == 'done':
                    expect(screen.locator('[data-open]')).to_be_visible()
                    expect(screen.locator('[data-icon]')).to_have_text('✓')
                else:
                    expect(screen.locator(f'[data-stage="{stage}"]')).to_have_attribute('data-state', 'current')
                page.screenshot(path=str(args.fixtures / f'progress-{action}-{stage}-{width}.png'), full_page=True)
                if stage in ['done', 'failed']:
                    if stage == 'failed':
                        page.clock.run_for(12000)
                        assert len(polls) == 0
                    else:
                        page.clock.run_for(1600)
                        expect(page).to_have_url(state['result_url'])
                        assert 'progress_auto_opened' in events
                else:
                    page.clock.run_for(10100 if stage == 'delayed' else 3100)
                    expect(screen.locator('[data-title]')).to_have_text(state['title'])
                    assert len(polls) == 1, (stage, len(polls))
                assert 'progress_viewed' in events
                results.append({'width': width, 'action': action, 'stage': stage})
                context.close()
        # Poll transitions, true elapsed timer, 3-minute backoff and hidden-tab pause.
        html = (args.fixtures / 'progress-song-queued.html').read_text().replace('https://shrang.com', 'https://progress.test')
        state = read_state(html); state['elapsed_seconds'] = 179
        html = html.replace(json.dumps(read_state(html), separators=(',', ':')), json.dumps(state, separators=(',', ':')))
        # Set state through DOM before deferred script runs, independent of Blade JSON spacing.
        context = browser.new_context(viewport={'width': width, 'height': 940}, reduced_motion='reduce')
        page = context.new_page(); page.clock.install(); polls = []; events = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        def dynamic(r):
            path = urlsplit(r.request.url).path
            if r.request.method == 'POST':

                if path.endswith('/event'): events.append(json.loads(r.request.post_data or '{}')['event'])
                r.fulfill(status=200, content_type='application/json', body='{}');return
            if '/job-status/' in path:
                polls.append(True);r.fulfill(status=200, content_type='application/json', body=json.dumps(state));return
            if path.startswith('/progress/'):
                r.fulfill(status=200, content_type='text/html', body=html);return
            asset = root / 'public' / path.lstrip('/')
            r.fulfill(status=200, content_type=mimetypes.guess_type(str(asset))[0] or 'text/plain', body=asset.read_bytes() if asset.is_file() else b'')
        page.route('**/*', dynamic)
        page.goto('https://progress.test/progress/' + state['id'])
        assert page.locator('[data-timer]').inner_text() == '02:59'
        assert page.locator('.shrang-progress__ring').evaluate('e=>getComputedStyle(e).animationName') == 'none'
        state['elapsed_seconds'] = 182; state['progress_stage'] = 'generating'; state['status'] = 'running'
        page.clock.run_for(3100)
        expect(page.locator('[data-stage="generating"]')).to_have_attribute('data-state', 'current')
        assert len(polls) == 1
        page.clock.run_for(9000); assert len(polls) == 1
        page.clock.run_for(2100); page.wait_for_timeout(100); assert len(polls) == 2, ('backoff',len(polls))
        page.evaluate("Object.defineProperty(document,'hidden',{configurable:true,get:()=>window.testHidden});window.testHidden=true;document.dispatchEvent(new Event('visibilitychange'))")
        page.clock.run_for(30000); assert len(polls) == 2
        state['progress_stage'] = 'saving'
        page.evaluate("window.testHidden=false;document.dispatchEvent(new Event('visibilitychange'))")
        expect(page.locator('[data-stage="saving"]')).to_have_attribute('data-state', 'current')
        assert len(polls) == 3
        state.update(status='failed',progress_stage='failed',failed_stage='saving',can_retry=True,failure_presentation={'message':'Synthetic restricted-content hint','credits_released':True},title="We couldn't make this song")
        page.clock.run_for(11100)
        expect(page.locator('[data-failure-message]')).to_have_text('Synthetic restricted-content hint')
        expect(page.locator('[data-released]')).to_be_visible()
        page.clock.run_for(30000); assert len(polls) == 4
        retries = []
        def retry(r):
            from urllib.parse import parse_qs
            data = parse_qs(r.request.post_data or '')
            assert set(data) == {'_token'}
            retries.append(True)
            r.fulfill(status=204, body='')
        page.route('**/retry', retry)
        page.locator('[data-retry]').evaluate('(form)=>{form.requestSubmit();form.requestSubmit()}')
        expect(page.locator('[data-retry] button')).to_be_disabled()
        page.wait_for_timeout(100)
        assert len(retries) == 1
        assert 'progress_retry_clicked' in events
        context.close()
        # Failed-job edit prefill must override an unrelated stale wizard draft.
        import re
        prefill = (args.fixtures / 'progress-edit-song.html').read_text().replace('https://shrang.com', 'https://progress.test')
        draft_key = re.search(r'data-draft-key="([^"]+)"', prefill).group(1)
        context = browser.new_context(viewport={'width': width, 'height': 940})
        context.add_init_script("sessionStorage.setItem(" + json.dumps(draft_key) + "," + json.dumps(json.dumps({'step':6,'bedMode':True,'language':'ar','lyrics':'Stale unrelated lyrics','submission_token':'00000000-0000-4000-8000-000000000000'})) + ")")
        page = context.new_page()
        page.on('pageerror', lambda error: errors.append(str(error)))
        def edit_route(r):
            path = urlsplit(r.request.url).path
            if r.request.method == 'POST':
                assert path not in ['/create/song','/create/bed']
                r.fulfill(status=200, content_type='application/json', body='{}');return
            if path == '/create':
                r.fulfill(status=200, content_type='text/html', body=prefill);return
            asset = root / 'public' / path.lstrip('/')
            r.fulfill(status=200, content_type=mimetypes.guess_type(str(asset))[0] or 'text/plain', body=asset.read_bytes() if asset.is_file() else b'')
        page.route('**/*',edit_route)
        page.goto('https://progress.test/create')
        expect(page.locator('[data-step="2"]')).to_be_visible()
        expect(page.locator('#create-v2-lyrics')).to_have_value('Synthetic test text')
        expect(page.locator('#create-v2-direction')).to_have_value('Synthetic direction')
        expect(page.locator('[name="song_length"][value="180"]')).to_be_checked()
        expect(page.locator('[name="voice"][value="female"]')).to_be_checked()
        assert page.locator('#create-v2-song-form [name="submission_token"]').input_value() != '00000000-0000-4000-8000-000000000000'
        page.locator('#create-v2-next').click()
        expect(page.locator('[data-step="3"]')).to_be_visible()
        context.close()
    browser.close()
assert not errors, errors
print(json.dumps({'cases': len(results), 'widths':[390,1440], 'polling_checks':2, 'edit_prefill_checks':2, 'js_errors':errors}))
