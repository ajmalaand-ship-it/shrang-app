"""Real Chromium audio playback. Synthetic fixtures or an explicitly read-only LIVE bridge.
Never submits play counters, analytics, shares or generation actions; never prints media URLs/text.
"""
import argparse
import json
import mimetypes
import os
import re
import urllib.error
import urllib.request
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect

parser = argparse.ArgumentParser()
parser.add_argument('fixtures', type=Path)
parser.add_argument('--readonly-live-bridge')
args = parser.parse_args()
root = Path(__file__).resolve().parents[2]
selection = json.loads((args.fixtures / 'selection.json').read_text()) if args.readonly_live_bridge else None
results = []
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get('SHRANG_BROWSER_EXECUTABLE', '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell'), headless=True, args=['--no-sandbox', '--disable-gpu'])
    for width in [390, 1440]:
        for kind in ['studio', 'public', 'share']:
            if selection:
                path = {'studio':'/studio/'+selection['studio'], 'public':'/player/'+selection['public'], 'share':'/s/'+selection['share']}[kind]
            else:
                path = {'studio':'/studio/synthetic', 'public':'/player/synthetic', 'share':'/s/'+'a'*24}[kind]
            context = browser.new_context(viewport={'width':width, 'height':940})
            page = context.new_page()
            errors, media = [], []
            page.on('pageerror', lambda e: errors.append({'message':re.sub(r'https?://\S+', '[url]', str(e).splitlines()[0])}))
            page.on('console', lambda m: errors.append({'console_error':re.sub(r'https?://\S+', '[url]', m.text)}) if m.type == 'error' else None)
            def route(r):
                u = urlsplit(r.request.url)
                if r.request.method != 'GET':
                    # Play counters and analytics must not write LIVE data.
                    r.fulfill(status=200, content_type='application/json', body='{}');return
                asset = root / 'public' / u.path.lstrip('/')
                if u.path.startswith(('/css/','/js/','/build/','/fonts/','/images/','/favicons/','/favicon.ico')) and asset.is_file():
                    r.fulfill(status=200, content_type=mimetypes.guess_type(str(asset))[0] or 'application/octet-stream', body=asset.read_bytes());return
                if u.hostname != 'shrang.com':
                    r.fulfill(status=200, content_type='text/css', body='');return
                if selection:
                    request = urllib.request.Request(args.readonly_live_bridge + u.path + ('?' + u.query if u.query else ''), headers={'Range':r.request.headers['range']} if 'range' in r.request.headers else {})
                    try:
                        with urllib.request.urlopen(request, timeout=15) as response:
                            body, status, headers = response.read(), response.status, dict(response.headers)
                    except urllib.error.HTTPError as e:
                        body, status, headers = e.read(), e.code, dict(e.headers)
                    content_type = next((v for k,v in headers.items() if k.lower() == 'content-type'), '')
                    if 'audio' in content_type: media.append({'status':status,'content_type':content_type})
                    r.fulfill(status=status, headers={k:v for k,v in headers.items() if k.lower() not in ['connection','transfer-encoding','content-length']}, body=body);return
                if u.path == path:
                    r.fulfill(status=200, content_type='text/html', body=(args.fixtures/(kind+'.html')).read_text());return
                if u.path.startswith(('/storage/', '/s/')):
                    body = (args.fixtures/'audio.mp3').read_bytes()
                    media.append({'status':206,'content_type':'audio/mpeg'})
                    r.fulfill(status=206, headers={'Content-Type':'audio/mpeg','Accept-Ranges':'bytes','Content-Range':f'bytes 0-{len(body)-1}/{len(body)}'}, body=body);return
                r.fulfill(status=200, body='')
            page.route('**/*', route)
            page.goto('https://shrang.com'+path, wait_until='domcontentloaded')
            prefix = 'studio' if kind == 'studio' else 'pub'
            audio = page.locator('#'+prefix+'Audio')
            audio.wait_for(state='attached')
            page.wait_for_function('(id)=>{const a=document.getElementById(id);return a && a.readyState>=1 && Number.isFinite(a.duration) && a.duration>0}', arg=prefix+'Audio')
            assert audio.evaluate('a=>!!a.currentSrc && (!!a.getAttribute("src") || !!a.querySelector("source")?.getAttribute("src"))')
            time = page.locator('#'+prefix+'Time')
            expect(time).not_to_have_text('0:00 / 0:00')
            page.locator('#'+prefix+'PlayBtn').click()
            page.wait_for_function('(id)=>{const a=document.getElementById(id);return !a.paused && a.currentTime>1.2}', arg=prefix+'Audio')
            expect(time).not_to_have_text(re.compile(r'^0:00 /'))
            metrics = audio.evaluate('a=>({playing:!a.paused,current_time:a.currentTime,duration:a.duration})')
            page.locator('#'+prefix+'PlayBtn').click()
            expect(page.locator('#'+prefix+'PlayBtn')).to_have_attribute('aria-label','Play')
            assert audio.evaluate('a=>a.paused')
            assert media and all(m['status'] in [200,206] and m['content_type'].startswith('audio/') for m in media)
            assert not errors, {'kind':kind,'width':width,'errors':errors}
            results.append({'kind':kind,'width':width,**metrics,'media':media,'js_errors':len(errors)})
            context.close()
    browser.close()
print(json.dumps({'result':'PASS','mode':'read-only LIVE owner/guest bridge' if selection else 'isolated synthetic','cases':results,'js_errors':0}))
