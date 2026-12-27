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
        studio=case(8)
        visit('/create?lang=en&fresh=1&seconds=180')
        page.click('#create-v2-next')
        page.click('[data-choice="have"]')
        lines=('Evening rain and light again'+chr(10))*21
        page.fill('#create-v2-lyrics',lines)
        for i in range(3): page.click('#create-v2-next')
        shot('long')
        page.locator('label:has([name=song_length][value="180"])').click()
        expect(page.locator('#song-offer')).to_be_visible()
        page.keyboard.press('Escape')
        page.locator('label:has([name=song_length][value="30"])').click()
        expect(page.locator('#create-v2-word-warning')).to_be_visible()
        assert page.input_value('#create-v2-lyrics')==lines
        shot('warning')
        page.click('#create-v2-next')
        expect(page.locator('[data-review-fit]')).to_be_visible()
        shot('review-fit')
        print('PASS long lyrics unchanged, warning at duration and final review',flush=True)
        visit(studio)
        player=page.locator('video').first
        player.evaluate('el=>{window.original=el;el.loop=true;el.muted=true;return el.play()}')
        page.wait_for_function("original.currentTime>0")
        page.evaluate('window.editorState=document.querySelector("[data-song-rename]")')
        new=ctx.new_page()
        new.goto(origin+studio)
        new.click('[data-change-card=studio-audio-regenerate]')
        new.click('[data-other-packs]')
        new.locator('form[action$="/credits/buy"] button').first.click()
        new.wait_for_url('**/__smoke/checkout')
        assert new.evaluate("JSON.parse(sessionStorage.getItem(Object.keys(sessionStorage).find(k=>k.startsWith('shrang.conversion.checkout.')))).source")== 'result'
        pending=orders()['pending']
        tab=ctx.new_page()
        tab.goto(origin+'/credits')
        tab.locator('form[action$="/credits/buy"] button').first.click()
        tab.wait_for_url('**/__smoke/checkout')
        assert orders()['count']==1
        tab.goto(origin+'/credits?cancelled=1')
        tab.locator('form[action$="/credits/buy"] button').first.click()
        tab.wait_for_url('**/__smoke/checkout')
        assert orders()['count']==1
        tab.close()
        assert ctx.request.get(origin+'/__smoke/expire').json()['expired']
        new.goto(origin+'/credits')
        new.locator('form[action$="/credits/buy"] button').first.click()
        new.wait_for_url('**/__smoke/checkout')
        assert orders()['count']==2 and orders()['pending']!=pending
        print('PASS two tabs and cancel reuse one pending session, expiry permits fresh order',flush=True)
        new.goto(origin+'/__smoke/paid')
        expect(new.locator('[data-checkout-status=confirmed]')).to_be_visible()
        assert new.evaluate("dataLayer.filter(e=>e[1]==='purchase_return').length")==1
        new.reload()
        assert new.evaluate("dataLayer.filter(e=>e[1]==='purchase_return').length")==0
        page.bring_to_front()
        expect(page.locator('[data-another-song] a[href*="create"]')).to_have_count(1)
        expect(page.locator('[data-another-song]')).to_have_attribute('data-available','38')
        expect(page.locator('[data-reel-upgrade]')).to_have_attribute('data-paid','1')
        assert page.evaluate("original===document.querySelector('video') && !original.paused && editorState===document.querySelector('[data-song-rename]')")
        shot('refreshed')
        print('PASS result source, one confirmation, balance 8 to 38, reel unlocked, player still playing and editor retained',flush=True)
        new.evaluate("document.cookie='shrang_measurement_consent=denied; path=/';localStorage.setItem('shrang.measurement.changed','deny')")
        assert page.evaluate("()=>{let n=dataLayer.length;shrangConversion('invite_selected','create');return !dataLayer.slice(n).some(e=>e[1]==='invite_selected')}")
        new.evaluate("document.cookie='shrang_measurement_consent=granted; path=/';localStorage.setItem('shrang.measurement.changed','allow')")
        assert page.evaluate("()=>{let n=dataLayer.length;shrangConversion('invite_selected','create');return dataLayer.slice(n).filter(e=>e[1]==='invite_selected').length===1}")
        tabs = [page, new]
        for tab in tabs:
            tab.evaluate("window.startIndex=dataLayer.length;shrangConversion('credit_shortfall','home')")
        for tab in tabs:
            tab.evaluate("navigator.locks.request('shrang.journey.v1',()=>true)")
        assert sum(tab.evaluate("dataLayer.slice(startIndex).filter(e=>e[1]==='credit_shortfall').length") for tab in tabs) == 1
        print('PASS one passive shortfall across tabs', flush=True)
        new.close()
        print('PASS cross-tab decline and consent restoration',flush=True)
        case(14)
        visit('/create?lang=ps&fresh=1&seconds=180')
        page.click('#create-v2-next')
        page.click('[data-choice="have"]')
        page.fill('#create-v2-lyrics','باران')
        corrected='د باران څاڅکي'+chr(10)+'شُپَه'
        page.fill('#create-v2-lyrics',corrected)
        page.click('#create-v2-next')
        page.locator('[data-style-choice]:not([data-style-choice=""])').first.click()
        page.locator('[name=occasion]').first.evaluate("el=>{el.value='none';el.dispatchEvent(new Event('change',{bubbles:true}))}")
        page.locator('#create-v2-direction').evaluate("el=>{el.value='نرم';el.dispatchEvent(new Event('input',{bubbles:true}))}")
        page.click('#create-v2-next')
        page.locator('input[name=voice]').last.evaluate("el=>el.click()")
        page.click('#create-v2-next')
        page.locator('#create-v2-more-options summary').click()
        page.fill('#create-v2-title','ماښام')
        def snapshot(): return page.evaluate("JSON.parse(sessionStorage.getItem(document.querySelector('#create-v2').dataset.draftKey))")
        saved=snapshot()
        assert saved['style'] and saved['occasion']=='none' and saved['language']=='ps' and saved['lengths']['ps']=='180' and saved['voice']!='no_preference'
        page.click('.sh-nav__credits-pill')
        buy()
        assert orders()['count']==3
        visit('/credits?cancelled=1')
        page.click('[data-return-draft]')
        expect(page.locator('#create-v2-song-submit')).to_be_visible()
        assert saved==snapshot(),[k for k in saved if snapshot().get(k)!=saved[k]]
        page.click('.sh-nav__credits-pill')
        buy()
        visit('/__smoke/paid')
        page.wait_for_url('**/create*')
        expect(page.locator('#create-v2-song-submit')).to_be_visible()
        assert saved==snapshot(),[k for k in saved if snapshot().get(k)!=saved[k]]
        assert page.input_value('#create-v2-lyrics')==corrected
        assert orders()['count']==3 and orders()['paid']==2
        shot('pashto')
        print('PASS repeat after payment, Pashto manual lyric edit, selected voice/style/occasion override/title/direction/step and draft equality after both returns',flush=True)
        case(100)
        visit('/create?lang=en&fresh=1&seconds=30')
        page.click('#create-v2-next')
        page.click('[data-choice="have"]')
        page.fill('#create-v2-lyrics','Synthetic evening rain'+chr(10)+'A gentle wind')
        for i in range(4):page.click('#create-v2-next')
        jobs=orders()['jobs']
        page.locator('#create-v2-song-submit').evaluate('el=>{el.click();el.click()}')
        page.wait_for_url('**/progress/*')
        page.go_back()
        page.wait_for_timeout(500)
        assert orders()['jobs']==jobs+1
        print('PASS rapid double click and history back created one job',flush=True)
        assert not errors
        ctx.close()
    browser.close()
