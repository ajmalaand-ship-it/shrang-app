"""New Create journey, including the actual old and new native submission bodies. No network."""
import json
import os
import mimetypes
import sys
from pathlib import Path
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[2]
fixtures = Path(sys.argv[1])
poem = 'د سهار رڼا په غرونو کې ده\nد باران سندره په باغ کې ده\nد سپرلي وږمه په کلي راغله\nد سپوږمۍ رڼا په سیند کې ده'
idea = 'زما د مور د زوکړې ورځ'
requests, submissions, errors = [], [], []

def intercept(route):
    req = route.request
    path = urlsplit(req.url).path
    if req.method == 'POST':
        if path == '/create/lyrics':
            requests.append(json.loads(req.post_data))
            return route.fulfill(json={'lyrics':poem, 'writer_link':'fixture-link'})
        if path in ('/create/song','/create/bed','/create/narration'):
            data = parse_qs(req.post_data, keep_blank_values=True)
            for key in ['_token','submission_token']:
                data.pop(key, None)
            submissions.append((path,data))
            return route.fulfill(content_type='text/html',body='OK')
        if 'generateContent' in path:
            errors.append('External generation attempt')
        return route.fulfill(json={})
    if path == '/create/pricing':
        return route.fulfill(json={'prices':{'credit_cost_song_30':6,'credit_cost_song_60':8,
            'credit_cost_song_180':10,'credit_cost_bed':6}, 'spendable':200})
    if path == '/create':
        return route.fulfill(content_type='text/html',body=(fixtures/f'{variant}-{lang}.html').read_text().replace('http://localhost','https://wizard.test'))
    asset = root / 'public' / path.lstrip('/')
    if asset.is_file():
        return route.fulfill(content_type=mimetypes.guess_type(str(asset))[0] or 'application/octet-stream',body=asset.read_bytes())
    return route.fulfill(content_type='text/plain',body='')

def launch(version):
    global page, variant
    variant = version
    page = browser.new_page(viewport={'width':width,'height':800})
    page.set_default_timeout(3000)
    page.route('**/*',intercept)
    page.on('pageerror',lambda error: errors.append(str(error)))
    page.add_init_script("""document.addEventListener('DOMContentLoaded',()=>{
        const s=document.createElement('style');s.textContent='* {scroll-behavior:auto!important;transition:none!important;animation:none!important}'; document.head.append(s)
    })""")
    page.goto('https://wizard.test/create'+('?mode=bed' if version=='bed' else ''))
    assert not errors,errors

def check(name, capture=False):
    assert not errors, errors
    page.wait_for_selector(f'#create-v2[data-page="{name}"]')
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'),name
    if capture:
        page.evaluate('window.scrollTo(0,0)')
        page.screenshot(path=str(fixtures/f'{lang}-{width}-{track}-{name}.png'))

def tap(selector):
    page.locator(selector).first.click()
    assert not errors, errors

def pick(name,value):
    tap(f'label:has([name="{name}"][value="{value}"])')

def advance():
    tap('[data-advance]')

def journey(mode, exercise):
    global track
    track = mode
    launch('steps')
    names = ['start','language','words']
    if mode=='bed':
        names = ['start','purpose','mood','culture','describe','review']
    else:
        names += (['idea','length'] if mode=='write' else []) + ['lyrics','style','describe','voice']
        names += ([] if mode=='write' else ['length']) + ['visibility','review']
    for i,name in enumerate(names):
        check(name)
        if name == 'start':
            assert not page.is_visible('#steps-count') and not page.is_visible('#steps-top progress')
        else:
            left,right = [page.locator(key).bounding_box() for key in ['[data-back]','[data-advance]']]
            assert left['height'] == right['height'] and left['y'] == right['y'],(name,left,right)
        if name=='start':
            tap('[data-kind="bed"]' if mode=='bed' else '[data-kind="song"]')
        elif name=='language':
            pick('language','ps')
            for part in ['native','english']:
                spans = page.locator('.create-v2__language-row .create-v2__language-'+part)
                assert spans.evaluate_all('els=>els.every(el=>el.offsetWidth && getComputedStyle(el).textAlign===(document.dir==="rtl"?"right":"left"))')
        elif name=='words':
            tap(f'[data-choice="{mode}"]')
        elif name=='idea':
            page.fill('#create-v2-topic',idea)
        elif name=='lyrics':
            if mode=='have':
                page.fill('#create-v2-lyrics',poem)
            if mode == 'write':
                copy = json.loads(page.get_attribute('#steps-top','data-copy'))
                assert page.inner_text('#create-v2-heading-2') == copy['ready']
                assert page.inner_text('#create-v2-written') == copy['change']
            assert page.input_value('#create-v2-lyrics')==poem
        elif name=='style':
            assert page.locator('[data-style-choice]').first.bounding_box()['width'] > width*.8
            assert page.locator('[data-style-choice="fast_ghazal"] small').count() == 2
            tap('[data-style-choice="slow_ghazal"]')
        elif name=='describe':
            if mode=='bed':
                assert page.locator('#create-v2-bed-description').get_attribute('placeholder')
                page.screenshot(path=str(fixtures/f'{lang}-{width}-bed-example.png'))
                tap('[data-bed-chip]')
                assert page.input_value('#create-v2-bed-description')
            page.fill('#create-v2-bed-description' if mode=='bed' else '#create-v2-direction','Warm piano')
        elif name=='voice':
            pick('voice','duet')
        elif name=='length':
            pick('song_length','180')
        elif name=='visibility':
            assert not page.locator('[name=visibility]:checked').count()
            advance()
            assert page.is_visible('#steps-alert')
            pick('visibility','private')
            assert page.locator('[data-song-choice] label:has(:checked) strong').evaluate("el=>getComputedStyle(el).color") == 'rgb(33, 20, 8)'
        elif name in ['purpose','mood','culture']:
            page.locator('[data-option]:visible').nth(1).click()
        check(name,True)
        if name=='review':
            if mode != 'bed':
                assert page.is_visible('[data-cover-included]')
            page.evaluate('window.scrollTo(0,document.body.scrollHeight)')
            page.screenshot(path=str(fixtures/f'{lang}-{width}-{mode}-bottom.png'))
            break
        if exercise and name=='describe':
            page.reload()
            check(name)
            assert page.input_value('#create-v2-bed-description' if mode=='bed' else '#create-v2-direction')=='Warm piano'
        advance()
        if exercise:
            check(names[i+1])
            if i % 2:
                page.go_back()
            else:
                tap('[data-back]')
            check(name)
            advance()
    for key in names[1:-1] if exercise else ['describe']:
        tap(f'[data-edit="{key}"]')
        check(key)
        assert not page.is_visible('[data-back]')
        if key == 'describe':
            page.screenshot(path=str(fixtures/f'{lang}-{width}-{mode}-edit.png'))
        advance()
        check('review')
    advance()
    page.wait_for_url('**/create/'+('bed' if mode=='bed' else 'song'))
    page.close()
    return submissions[-1]

def old(mode):
    launch('old')
    if page.locator('[name=language][value=ps]').first.is_checked():
        tap('#create-v2-next')
    else:
        pick('language','ps')
    tap(f'[data-choice="{mode}"]')
    if mode=='bed':
        for field in ['purpose','mood','language']:
            page.select_option('#create-v2-bed-'+field,index=1)
        page.fill('#create-v2-bed-description','Warm piano')
        tap('#create-v2-bed-submit')
    else:
        if mode=='write':
            page.fill('#create-v2-topic',idea)
            tap('[data-writer-length="180"]')
            tap('#create-v2-next')
            page.wait_for_function('document.querySelector("#create-v2-lyrics").value.length>0')
        else:
            page.fill('#create-v2-lyrics',poem)
        tap('#create-v2-next')
        tap('[data-style-choice="slow_ghazal"]')
        page.fill('#create-v2-direction','Warm piano')
        tap('#create-v2-next')
        pick('voice','duet')
        pick('song_length','180')
        tap('#create-v2-next')
        pick('visibility','private')
        tap('#create-v2-song-submit')
    page.wait_for_url('**/create/'+('bed' if mode=='bed' else 'song'))
    page.close()
    return submissions[-1]


def questions():
    launch('steps')
    page.evaluate('''() => {
        const a = document.createElement('a');
        a.href = '/create';
        a.dataset.available = '0';
        document.body.prepend(a);
        a.click();
        a.remove();
    }''')
    assert page.is_visible('#song-offer[open]')
    page.keyboard.press('Escape')
    tap('[data-kind=song]')
    advance()
    pick('language','ps')
    advance()
    tap('[data-choice=have]')
    advance()
    editor = page.locator('#create-v2-lyrics')
    joined = 'په غرونو کې راځي رڼا؟ په سیند کې ځلېږي رڼا؟'
    def paste(value):
        editor.evaluate('''(el,text) => {
            el.select();
            const clipboardData = new DataTransfer();
            clipboardData.setData('text/plain',text);
            el.dispatchEvent(new ClipboardEvent('paste',{clipboardData,cancelable:true}));
        }''',value)
    raw = '  ' + joined + '  \n  ' + joined + '  '
    editor.fill(raw)
    assert page.locator('#steps-lines mark').count() == 2
    page.screenshot(path=str(fixtures/f'{lang}-{width}-joined.png'))
    advance()
    assert editor.input_value() == joined + '\n' + joined
    check("style")
    tap("[data-back]")
    check("lyrics")
    paste(raw)
    assert editor.input_value() == joined + '\n' + joined
    tap('#create-v2-cleaned button')
    assert editor.input_value() == raw
    advance()
    check('style')
    assert editor.input_value() == raw
    tap('[data-back]')
    check('lyrics')
    page.fill('#create-v2-lyrics',(poem+'\n'+poem))
    advance()
    check('style')
    tap('[data-style-choice=slow_ghazal]')
    advance()
    advance()
    advance()
    check('length')
    page.evaluate("document.querySelector('#create-v2-song-form').dataset.spendableBalance=8")
    pick('song_length','180')
    reason = page.locator('#song-offer[open] #offer-title')
    assert '10' in reason.inner_text() and '8' in reason.inner_text()
    if lang == 'en':
        assert reason.inner_text() == 'This song needs 10 credits. You have 8.'
    page.screenshot(path=str(fixtures/f'{lang}-{width}-credits.png'))
    page.keyboard.press('Escape')
    page.evaluate("document.querySelector('#create-v2-song-form').dataset.spendableBalance=200")
    pick('song_length','30')
    advance()
    pick('visibility','private')
    advance()
    check('length')
    page.screenshot(path=str(fixtures/f'{lang}-{width}-ghazal.png'))
    tap('#create-v2-couplets button')
    assert page.is_checked('[name=song_length][value="180"]')
    advance()
    tap('[data-proceed]')
    check('review')
    tap('[data-edit=language]')
    pick('language','en')
    advance()
    check('style')
    assert page.is_visible('#steps-alert')
    tap('[data-style-choice=""]')
    advance()
    check('review')
    page.close()
    print('PASS questions',width,lang)


def confirmed_duration():
    launch('steps')
    tap('[data-kind=song]')
    advance()
    pick('language','ps')
    advance()
    tap('[data-choice=have]')
    advance()
    page.fill('#create-v2-lyrics',poem+'\n'+poem.splitlines()[0])
    for _ in range(4):
        advance()
    check('length')
    assert page.is_checked('[name=song_length][value="60"]')
    advance()
    pick('visibility','private')
    advance()
    for change in [False, True]:
        if change:
            tap('[data-edit=language]')
            pick('language','en')
            pick('language','ps')
            advance()
        page.reload()
        check('review')
        assert page.is_checked('[name=song_length][value="60"]')
        assert page.input_value('#create-v2-song-form [name=quoted_cost]')=='8'
    advance()
    page.wait_for_url('**/create/song')
    assert submissions[-1][1]['song_length']==['60']
    assert submissions[-1][1]['quoted_cost']==['8']
    page.close()


def narration():
    global track
    track = 'narration'
    launch('steps')
    check('start',True)
    assert page.locator('[data-kind]').evaluate_all('els=>els.map(e=>e.dataset.kind)') == ['song','narration','bed']
    tap('[data-kind=narration]')
    advance()
    check('reading',True)
    tap('[data-pick=story]')
    advance()
    check('language',True)
    tap('[data-pick=ps]')
    advance()
    check('text')
    field = page.locator('#reading-text textarea')
    field.fill('سلام ' * 600)
    advance()
    assert page.is_visible('#reading-estimate.reading-error')
    check('text')
    page.screenshot(path=str(fixtures/f'{lang}-360-narration-long.png'))
    field.fill('')
    field.evaluate("""el=>{ const d=new DataTransfer();d.setData('text/plain','**سلامونه**');el.dispatchEvent(new ClipboardEvent('paste',{clipboardData:d,cancelable:true})); }""")
    assert field.input_value() == 'سلامونه'
    tap('#reading-text button')
    assert field.input_value() == '**سلامونه**'
    advance()
    check('voice')
    page.go_back()
    check('text')
    assert field.input_value() == '**سلامونه**'
    field.fill('هر سهار چې لمر راوخېژي، زموږ د کلي کوڅې له رڼا ډکې شي.')
    check('text',True)
    advance()
    check('voice',True)
    assert page.locator('#reading-options [data-pick]').count() == 15
    page.evaluate("""() => { window.samples=[]; window.Audio=class {
        constructor() {samples.push(this)} play(){this.active=true;return Promise.resolve()} pause(){this.active=false}
    }}""")
    page.locator('.reading-voice button:last-child').nth(0).click()
    page.locator('.reading-voice button:last-child').nth(1).click()
    assert page.evaluate('samples.map(x=>x.active)') == [False,True]
    assert not page.locator('#reading-options [data-pick][aria-pressed=true]').count()
    assert page.locator('.reading-voice button:last-child[aria-pressed=true]').count()==1
    page.screenshot(path=str(fixtures/f'{lang}-360-narration-playing.png'))
    tap('[data-pick=firm]')
    page.reload()
    check('voice')
    assert page.get_attribute('[data-pick=firm]','aria-pressed') == 'true'
    advance()
    check('feeling',True)
    advance()
    check('music',True)
    advance()
    check('visibility',True)
    tap('#reading-options [data-pick=private]')
    advance()
    check('review',True)
    assert page.locator('#reading-review input[name=title]').input_value().startswith('هر سهار')
    for key in ['reading','language','text','voice','feeling','music','visibility']:
        tap(f'#reading-rows [data-edit="{key}"]')
        check(key)
        assert not page.is_visible('[data-back]')
        advance()
        check('review')
    page.reload()
    check('review')
    advance()
    page.wait_for_url('**/create/narration')
    data = submissions[-1][1]
    for key,val in dict(voice='firm',feeling='warm',language='ps',reading='story',music='soft',visibility='private',quoted_cost='6').items():
        assert data[key]==[val],key
    page.close()
    print('PASS narration',lang)


with sync_playwright() as playwright:
    browser=playwright.chromium.launch(executable_path=os.environ.get('SHRANG_BROWSER_EXECUTABLE','/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell'),args=['--no-sandbox','--disable-gpu'])
    width = 360
    for lang in ['en','ps','fa','fa-ir']:
        narration()
    for width in [360,390]:
        for lang in ['en','ps','fa','fa-ir','ur']:
            confirmed_duration()
            questions()
            for mode in ['have','write','bed']:
                requests.clear()
                modern = journey(mode,True)
                assert len(requests)==int(mode=='write'), (mode,len(requests))
                original = old(mode)
                assert original == modern, (mode, [key for key in set(original[1])|set(modern[1]) if original[1].get(key)!=modern[1].get(key)])
                if mode=='write':
                    assert requests[0]==requests[1]
                print('PASS',width,lang,mode)
            launch('bed')
            check('purpose')
            page.close()
    browser.close()
