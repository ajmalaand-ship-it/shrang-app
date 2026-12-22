import os,sys
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
sys.stderr=sys.stdout
origin=sys.argv[1]
out=Path(os.environ['SHRANG_CORE_SMOKE_LOG']).parent
before=os.environ['SHRANG_CONVERSION'].startswith('before')
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ['SHRANG_BROWSER_EXECUTABLE'],args=['--no-sandbox','--disable-gpu'])
    for width in [int(os.getenv('WIDTH','390'))]:
        ctx=browser.new_context(viewport={'width':width,'height':844 if width==390 else 900})
        ctx.route('**/*',lambda r:r.continue_() if r.request.url.startswith(origin+'/') else r.fulfill(status=200,body=''))
        ctx.add_cookies([dict(name='shrang_measurement_consent',value='granted',url=origin)])
        loc=os.getenv('LOCALE','en')
        ctx.add_init_script("window.__sent=0; navigator.canShare=()=>true; navigator.share=async()=>{window.__sent++}")
        page=ctx.new_page()
        page.set_default_timeout(5000)
        errors=[]
        page.on('pageerror',lambda err: errors.append(type(err).__name__))
        def visit(path):
            resp=page.goto(origin+path,wait_until='domcontentloaded')
            assert resp and resp.ok,(resp.status,path.split('/')[1])
        visit('/login')
        page.fill('input[name=email]',os.environ['SHRANG_SMOKE_USER'])
        page.fill('input[name=password]','Smoke-password-2026')
        page.click('form button[type=submit]')
        page.wait_for_url('**/create')
        import time,statistics,json
        version=os.environ['SHRANG_CONVERSION']
        fixed=version=='fixed'
        def case(b):
            return ctx.request.get(origin+'/__smoke/case/'+loc+'/'+str(b)).json()['studio']
        def orders(): return ctx.request.get(origin+'/__smoke/orders').json()
        def shot(name,full=True):
            if full:page.evaluate("window.scrollTo({top:0,behavior:'instant'})")
            page.evaluate("document.fonts.ready")
            assert 'conversion.' not in page.locator('body').inner_text()
            assert page.evaluate("document.documentElement.scrollWidth<=innerWidth+2"),name
            assert not page.evaluate("Array.from(document.body.innerText.matchAll(/(?:ui|conversion)\\.[a-z_]+\\./g)).length"),name
            size=page.viewport_size
            if full:
                height=page.evaluate('document.documentElement.scrollHeight')
                if height>size['height']:
                    page.set_viewport_size({'width':width,'height':min(12000,height+48)})
            page.screenshot(path=str(out/(name+'.jpg')),type='jpeg',quality=74,animations='disabled',full_page=full)
            if full: page.set_viewport_size(size)
            print('screen',name,flush=True)
        def buy():
            page.locator('form[action$="/credits/buy"] button').first.click()
            page.wait_for_url('**/__smoke/checkout')
        def editor(b,steps=False):
            case(b)
            page.evaluate('sessionStorage.clear()')
            visit('/create?lang='+('ps' if loc=='ps' else 'en'))
            if steps:shot('step1')
            page.click('#create-v2-next')
            if steps:shot('choice')
            page.click('[data-choice="have"]')
            page.fill('#create-v2-lyrics','د باران څاڅکي' if loc=='ps' else 'Evening rain')
            if steps:shot('step2')
            page.click('#create-v2-next')
            page.locator('#create-v2-direction').evaluate("el=>{el.value='Rain';el.dispatchEvent(new Event('input',{bubbles:true}))}")
            if steps:shot('step3')
            page.click('#create-v2-next')
            if steps:shot('step4')
            page.locator('input[name=voice]').last.evaluate("el=>el.click()")
            page.locator('label:has([name=song_length][value="180"])').click()
            if steps:
                shot('step5')
                shot('duration-viewport',False)
            elif b==14:shot('enough5')
            page.click('#create-v2-next')
            if steps or b==14:shot('step6' if steps else 'enough6')

        studio=case(14)
        editor(14,True)
        oldKey=page.locator('#create-v2').get_attribute('data-draft-key')
        page.click('.sh-nav__credits-pill')
        buy()
        pending=orders()['pending']
        visit('/credits?cancelled=1')
        page.locator('#sh-avatar-drop form[action$="/logout"]').evaluate('f=>f.requestSubmit()')
        page.wait_for_url(origin+'/')
        visit('/login')
        page.fill('input[name=email]','other-smoke@example.test')
        page.fill('input[name=password]','Smoke-password-2026')
        page.click('form button[type=submit]')
        page.wait_for_url('**/create')

        visit('/credits'); visit('/create#resume-create')
        assert oldKey!=page.locator('#create-v2').get_attribute('data-draft-key')
        assert not page.input_value('#create-v2-lyrics')
        visit('/credits?success=1&order='+pending)
        assert not page.locator('[data-return-draft]').is_visible()
        assert not page.locator('[data-checkout-status]').count()
        assert ctx.request.get(origin+studio).status in (403,404)
        visit('/credits')
        buy()
        assert orders()['count']==1
        print('PASS second account sees no original draft, order status, Studio, or return link and has independent checkout',flush=True)
        print('Prior local draft retained in same browser session',page.evaluate('k=>!!sessionStorage.getItem(k)',oldKey),flush=True)
        ctx.close()
    browser.close()
