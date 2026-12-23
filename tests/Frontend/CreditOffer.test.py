"""Run against PricingTest's isolated fixtures. All navigation and requests stay local."""
import mimetypes
import os
import sys
from pathlib import Path
from urllib.parse import urlsplit, parse_qs
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[2]
fixtures = Path(sys.argv[1])
posts = []

def intercept(route):
    req = route.request
    path = urlsplit(req.url).path
    if req.method == 'POST':
        if path == '/credits/buy':
            posts.append(parse_qs(req.post_data)['package_id'][0])
        return route.fulfill(json={})
    if req.is_navigation_request():
        return route.fulfill(content_type='text/html', body=fixture.read_text())
    asset = root / 'public' / path.lstrip('/')
    if asset.is_file():
        return route.fulfill(content_type=mimetypes.guess_type(str(asset))[0] or 'application/octet-stream',body=asset.read_bytes())
    return route.fulfill(body='')

def launch():
    page = browser.new_page(viewport={'width':360,'height':640})
    page.route('**/*',intercept)
    page.set_default_timeout(3000)
    path = {'studio':'studio/example','dialog':'credits','song':'create','bed':'create?mode=bed'}[kind]
    page.goto('http://localhost/'+path)
    page.add_style_tag(content='*{transition:none!important;animation:none!important}')
    if kind == 'studio':
        page.locator('[data-change-kind=studio-cover][data-charge]').first.click()
    if kind == 'dialog':
        page.evaluate('''action=>{
            const a = document.createElement('a');
            a.href = action==='bed' ? '/create?mode=bed' : '/create';
            if(action==='cover') {
                a.dataset.changeKind='studio-cover';
                a.dataset.charge='3';
                a.href='#studio-cover';
            }
            document.body.append(a);
            a.click();
        }''',action)
    return page

with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.environ.get('SHRANG_BROWSER_EXECUTABLE','/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell'),args=['--no-sandbox'])
    for lang in ['en','ps','ar','de','es','fa','fa-ir','fr','hi','ja','ko','pt','ur']:
        for balance in [0,2]:
            for kind,action in [('song','song'),('bed','bed'),('dialog','song'),('dialog','bed'),('dialog','cover')]:
                if action=='cover' and lang in ['en','ps']:
                    kind='studio'
                fixture = fixtures/f'{lang}-{balance}-{kind}.html'
                page = launch()
                offer = page.locator('#song-offer')
                assert offer.is_visible()
                page.screenshot(path=str(fixtures/f'{lang}-{balance}-{kind}-{action}.png'))
                title = offer.locator('#offer-title').inner_text()
                if lang in ['en','ps'] and balance == 0:
                    assert title == ("You're out of credits. Get more." if lang=='en' else 'کریډیټ مو تمام دی، نور وپېرئ')
                elif lang in ['en','ps']:
                    assert str(3 if action == 'cover' else 6) in title and '2' in title
                if lang=='ps' and action=='song':
                    assert offer.locator('[data-action-line]').inner_text()=='د بلې سندرې تر جوړولو یوازې یو ګام پاتې دی.'
                assert offer.locator('form').count()==3
                assert offer.evaluate('''el=>el.scrollWidth<=el.clientWidth && el.scrollHeight<=el.clientHeight &&
                    [...el.querySelectorAll('button,a')].every(b=>{
                        const r=b.getBoundingClientRect();
                        return r.top>=0 && r.bottom<=innerHeight && r.height>=44 &&
                            b.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height/2));
                    })'''),(lang,balance,kind,action,offer.bounding_box())
                if lang in ['en','ps']:
                    assert offer.locator('form button').all_inner_texts()[0].find('1.49')>=0
                page.close()
                print('PASS',lang,balance,kind,action)
    for kind,action,expected in [('studio','cover','/studio/example'),('song','song','/create'),('bed','bed','/create?mode=bed'),('dialog','bed','/create?mode=bed')]:
        fixture = fixtures/f'en-2-{kind}.html'
        for index in range(3):
            page = launch()
            form = page.locator('#song-offer form').nth(index)
            package = form.locator('[name=package_id]').input_value()
            with page.expect_request('**/credits/buy'):
                form.locator('button').click()
            page.wait_for_url('**/credits/buy')
            assert posts[-1]==package
            assert page.evaluate('''([pack,url])=>Object.keys(sessionStorage).some(k=>k.startsWith('shrang.returnToCreate.') &&
                JSON.parse(sessionStorage[k]).pack===pack && JSON.parse(sessionStorage[k]).url===url)''',[package,expected])
            page.close()
        assert len(set(posts[-3:]))==3
        print('PASS checkout return',kind)
    browser.close()
