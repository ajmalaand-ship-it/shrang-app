import os,sys
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
sys.stderr=sys.stdout
origin=sys.argv[1]
out=Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
before=os.environ['SHRANG_CONVERSION']=='before'
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ['SHRANG_BROWSER_EXECUTABLE'],args=['--no-sandbox','--disable-gpu'])
    for width in (390,1440):
        ctx=browser.new_context(viewport={'width':width,'height':844 if width==390 else 900})
        ctx.route('**/*',lambda r:r.continue_() if r.request.url.startswith(origin+'/') else r.fulfill(status=200,body=''))
        ctx.add_cookies([dict(name='shrang_measurement_consent',value='granted',url=origin)])
        page=ctx.new_page()
        page.set_default_timeout(5000)
        errors=[]
        page.on('pageerror',lambda err: errors.append(type(err).__name__))
        def visit(path):
            resp=page.goto(origin+path,wait_until='domcontentloaded')
            assert resp and resp.ok,(resp.status,path.split('/')[1])
        def shot(name):
            print(name,width,flush=True)
            page.screenshot(path=str(out/f'{name}-{loc}-{width}.png'),animations='disabled')
        for loc in ('en','ps'):
            visit('/' if loc=='en' else '/'+loc)
            shot('home')
            if not before:
                link=page.locator('[data-invite=home]')
                assert link.bounding_box()['y'] < 800
                expect(page.locator('[data-invite=home]')).to_be_in_viewport()
                if loc=='ps':
                    page.evaluate("navigator.locks.request('shrang.journey.v1',()=>true)")
                    assert not page.evaluate("dataLayer.some(e=>e[1]==='invite_visible' && e[2].surface==='home')")
                else:
                    page.wait_for_function("dataLayer.some(e=>e[1]==='invite_visible' && e[2].surface==='home')")
                media=page.locator('.ws-public [data-row-play]').first
                if loc=='en':
                    media.click()
                    expect(media).to_have_attribute('aria-pressed','true')
                link.click()
                if loc=='en':
                    expect(media).to_have_attribute('aria-pressed','true')
                    print('PASS uninterrupted sample',width,flush=True)
                assert page.evaluate("dataLayer.filter(e=>e[1]==='invite_selected' && e[2].surface==='home').length===1")
                page.wait_for_url('**/#home-pricing' if loc=='en' else '**/ps#home-pricing')
                expect(page.locator('#home-pricing')).to_be_visible()
        visit('/login')
        page.fill('input[name=email]',os.environ['SHRANG_SMOKE_USER'])
        page.fill('input[name=password]','Smoke-password-2026')
        page.click('form button[type=submit]')
        page.wait_for_url('**/create')
        for loc in ('en','ps'):
            studio=ctx.request.get(origin+'/__smoke/case/'+loc+'/6').json()['studio']
            page.evaluate('sessionStorage.clear()')
            visit('/create?lang='+loc)
            page.click('#create-v2-next')
            page.click('[data-choice="have"]')
            page.fill('#create-v2-lyrics','Evening rain')
            page.click('#create-v2-next')
            if not before:
                page.locator('#create-v2-direction').evaluate("el=>{el.value='Rain';el.dispatchEvent(new Event('input',{bubbles:true}))}")
            page.click('#create-v2-next')
            if not before:
                page.locator('input[name=voice]').last.evaluate("el=>el.click()")
            else:
                page.click('#create-v2-next')
            page.locator('label:has([name=song_length][value="30"])').click()
            page.evaluate('window.scrollTo(0,0)')
            page.wait_for_timeout(300)
            shot('create')
            if not before:
                def state():
                    return page.evaluate("JSON.parse(sessionStorage.getItem(document.querySelector('#create-v2').dataset.draftKey))")
                expect(page.locator('[data-quote]')).to_be_hidden()
                for outcome in ['cancel','paid']:
                    snapshot=state()
                    assert snapshot['lengths'][loc]=='30'
                    assert snapshot['creative_direction']=='Rain'
                    page.locator('label:has([name=song_length][value="180"])').click()
                    expect(page.locator('#song-offer')).to_be_visible()
                    page.click('[data-other-packs]')
                    expect(page.locator('[data-return-draft]')).to_be_visible()
                    form=page.locator('form[action$="/credits/buy"]').first
                    # Repost the identical rendered attempt to exercise the server guard too.
                    attempt=form.evaluate("f=>Array.from(new FormData(f))")
                    form.evaluate('f=>{ f.requestSubmit(); f.requestSubmit(); }')
                    page.wait_for_url('**/__smoke/checkout')
                    assert page.evaluate("Object.keys(sessionStorage).some(k=>k.startsWith('shrang.conversion.checkout.'))")
                    duplicate=ctx.request.post(origin+'/credits/buy',form=dict(attempt),max_redirects=0)
                    assert duplicate.status==302 and duplicate.headers['location'].endswith('/credits')
                    assert ctx.request.get(origin+'/credits').ok
                    if outcome=='cancel':
                        visit('/credits?cancelled=1')
                        shot('cancel')
                        page.click('[data-return-draft]')
                    else:
                        visit('/__smoke/paid')
                    expect(page.locator('[data-quote]')).to_be_hidden()
                    assert page.evaluate("!Object.keys(sessionStorage).some(k=>k.startsWith('shrang.conversion.checkout.'))")
                    assert snapshot==state(),[key for key in snapshot if state().get(key)!=snapshot[key]]
                    expect(page.locator('#create-v2-lyrics')).to_have_value('Evening rain')
                    expect(page.locator('input[name=song_length]:checked')).to_have_value('30')
                    if outcome=='paid':
                        expect(page.locator('form[data-spendable-balance]').first).to_have_attribute('data-spendable-balance','106')
                        shot('paid')
                    print('PASS',outcome,'draft',loc,width,flush=True)
                ctx.request.get(origin+'/__smoke/case/'+loc+'/4')
            visit(studio)
            page.locator('[data-another-song]').evaluate("el=>el.scrollIntoView({block:'center'})")
            page.wait_for_timeout(350)
            shot('studio')
            visit('/pricing' if loc=='en' else '/ps/pricing')
            shot('pricing')
            if not before:
                block=page.locator('.sh-card').filter(has=page.locator('ul li')).last
                block.evaluate("el=>el.scrollIntoView({block:'center'})")
                page.wait_for_timeout(350)
                shot('examples')
        if not before:
            for loc in 'en ps fa fa-ir ar ur hi de es fr pt ja ko'.split():
                studio=ctx.request.get(origin+'/__smoke/case/'+loc+'/8').json()['studio']
                page.evaluate('sessionStorage.clear()')
                visit('/create?lang=en')
                page.click('#create-v2-next')
                page.click('[data-choice="have"]')
                expect(page.locator('[data-quote]')).to_be_hidden()
                assert page.evaluate("document.documentElement.dir") == ('rtl' if loc in ['ps','fa','fa-ir','ar','ur'] else 'ltr'),loc
                for path in [None,studio,('/' if loc=='en' else '/'+loc),('/pricing' if loc=='en' else '/'+loc+'/pricing')]:
                    if path: visit(path)
                    assert page.evaluate("document.documentElement.scrollWidth<=innerWidth+1"), (loc,path==studio)
                    assert 'conversion.' not in page.locator('body').inner_text()
                    if path==studio:
                        expect(page.locator('[data-another-song] a')).to_have_count(1)
                        expect(page.locator('[data-result-cost]')).to_have_count(0)
                print('PASS layout',loc,width,flush=True)
            loc='en'
            for balance in [0,1,2,4,6,8,10,14,16,50,100]:
                studio=ctx.request.get(origin+'/__smoke/case/en/'+str(balance)).json()['studio']
                visit('/create?lang=en&fresh=1&seconds=180')
                if balance < 6:
                    expect(page.locator('section#song-offer')).to_be_visible()
                    expect(page.locator('#create-v2')).to_have_count(0)
                    visit(studio)
                    expect(page.locator('[data-get-credits]')).to_be_visible()
                    continue
                page.click('#create-v2-next')
                page.click('[data-choice="have"]')
                page.fill('#create-v2-lyrics','Evening rain')
                for _ in range(3): page.click('#create-v2-next')
                for seconds,cost in [(180,10),(60,8),(30,6)]:
                    option=page.locator(f'label:has([name=song_length][value="{seconds}"])')
                    expect(option).to_contain_text(f'{cost} credits')
                    option.click()
                    if balance < cost:
                        expect(page.locator('#song-offer')).to_be_visible()
                        page.keyboard.press('Escape')
                    else:
                        expect(page.locator('#song-offer')).to_be_hidden()
                        assert str(balance-cost) in page.locator('#create-v2-uses-balance').text_content()
                visit(studio)
                expect(page.locator('[data-another-song] a')).to_have_count(1)
                expect(page.locator('[data-get-credits]')).to_have_count(0)
                print('PASS prices',balance,width,flush=True)
            visit("/")
            expect(page.locator("[data-invite=home]")).to_have_count(0)
            ctx.clear_cookies()
            ctx.add_cookies([dict(name='shrang_measurement_consent',value='denied',url=origin)])
            visit('/')
            page.click('[data-invite=home]')
            assert page.evaluate("!dataLayer.some(e=>['invite_visible','invite_selected'].includes(e[1]))")
            print('PASS consent checks',width,flush=True)
        assert not errors,errors
        print('PASS no JS errors',width,flush=True)
        ctx.close()
    browser.close()
