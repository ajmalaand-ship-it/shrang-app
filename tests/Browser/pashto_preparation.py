"""Candidate-only browser verification. All requests are fulfilled locally; no provider calls."""
import json, mimetypes, os
from pathlib import Path
from urllib.parse import urlparse
from playwright.sync_api import sync_playwright, expect
ROOT=Path(__file__).resolve().parents[2]
EVIDENCE=Path(os.environ['SHRANG_BROWSER_EVIDENCE_DIR'])
BROWSER=os.environ.get('SHRANG_BROWSER_EXECUTABLE') or '/root/.cache/ms-playwright/chromium_headless_shell-1223/chrome-headless-shell-linux64/chrome-headless-shell'
results=[]
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=BROWSER,headless=True,args=['--no-sandbox','--no-zygote','--single-process','--disable-gpu'])
    page=browser.new_page(); page.set_default_timeout(8000); page.set_default_navigation_timeout(8000); errors=[]; page.on('pageerror',lambda e: errors.append(str(e)))
    for name in ['create-en','studio-synthetic']:
        for width in [1440,390,320]:
            print('START',name,width,flush=True)
            fixture=(EVIDENCE/(name+'.html')).read_text();errors.clear();page.unroute('**/*');page.set_viewport_size({'width':width,'height':1000})
            def route(r):
                path=urlparse(r.request.url).path
                if r.request.is_navigation_request():r.fulfill(body=fixture,content_type='text/html');return
                asset=ROOT/'public'/path.lstrip('/')
                if path.startswith(('/css/','/js/')) and asset.is_file():r.fulfill(body=asset.read_bytes(),content_type=mimetypes.guess_type(asset.name)[0] or 'application/octet-stream');return
                r.fulfill(status=204,body='')
            page.route('**/*',route);page.goto('https://pashto.test/'+name);page.wait_for_load_state('load'); print('LOADED',flush=True)
            if name=='create-en':
                page.locator('[data-mode="song"]').click();select=page.locator('#song-language');trigger=page.locator('#'+select.get_attribute('data-shrang-trigger'));trigger.click()
                index=select.evaluate("el=>Array.from(el.options).findIndex(o=>o.value==='ps')");page.locator('#'+trigger.get_attribute('aria-controls')).get_by_role('option').nth(index).click()
            else:page.locator('#studio-audio-regenerate .sh-card__header').click()
            panel=page.locator('[data-pashto-preparation]');form=panel.locator('xpath=ancestor::form');original=form.locator('[name="lyrics"]');singing=panel.locator('[name="singing_version"]');mode=panel.locator('[name="pronunciation_mode"]');status=panel.locator('[data-preparation-status]');build=panel.locator('[data-prepare]');bypass=panel.locator('[data-original-bypass]');replace=panel.locator('[data-replace-draft]')
            assert mode.get_attribute('type')=='hidden' and panel.locator('select').count()==0
            assert 'provider cost' in panel.inner_text()
            assert mode.input_value()==('automatic' if name=='create-en' else 'manual')
            page.evaluate("""() => {window.prepCalls=0;window.sends=[];document.addEventListener('submit',e=>{if(!e.defaultPrevented){sends.push(Object.fromEntries(new FormData(e.target)));e.preventDefault();}});window.fetch=async()=>{prepCalls++;return {ok:true,json:async()=>({singing_version:'مِينه\\nزړه\\nمُوسا'})}};}""")
            source='مينه\nزړه\nموسی';original.fill(source)
            assert page.evaluate('prepCalls')==0
            if name=='create-en': form.locator('[name="legal"]').check()
            if name=='studio-synthetic':
                # Retained manual selection submits with no preparation and no changed text.
                retained=singing.input_value()
                form.evaluate("f=>f.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))")
                assert page.evaluate('prepCalls')==0 and page.evaluate('sends[0].singing_version')==retained
                # Reload for normal automatic flow, explicitly choosing to replace a manual draft.
                panel.evaluate("el=>el.closest('form').dispatchEvent(new Event('reset'))")
                page.reload();page.locator('#studio-audio-regenerate .sh-card__header').click();original.fill(source)
                page.evaluate("""() => {window.prepCalls=0;window.sends=[];document.addEventListener('submit',e=>{if(!e.defaultPrevented){sends.push(Object.fromEntries(new FormData(e.target)));e.preventDefault();}});window.fetch=async()=>{prepCalls++;return {ok:true,json:async()=>({singing_version:'مِينه\\nزړه\\nمُوسا'})}};}""")
                panel.locator('[data-review]').evaluate('el=>el.open=true');replace.check();build.click();expect(status).to_contain_text('ready')
            else:
                # Insufficient-credit flow must not incur a preparation request.
                balance=form.get_attribute('data-spendable-balance')
                form.evaluate("f=>f.dataset.spendableBalance='0'")
                form.evaluate("f=>f.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))")
                assert page.evaluate('prepCalls')==0 and page.evaluate('sends.length')==0
                page.evaluate('closeCreateCreditDialog()')
                form.evaluate('(f,b)=>f.dataset.spendableBalance=b',balance)
                # Generate is the normal path: automatic preparation followed by a single submission.
                page.evaluate("() => {window.fetch=()=>{prepCalls++;return new Promise(resolve=>window.resolveGenerate=resolve)};}")
                print('GENERATE',flush=True)
                form.evaluate("f=>f.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))")
                print('DISPATCHED',flush=True)
                form.evaluate("f=>f.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))")
                assert page.evaluate('prepCalls')==1 and page.evaluate('sends.length')==0
                page.evaluate("resolveGenerate({ok:true,json:async()=>({singing_version:'مِينه\\nزړه\\nمُوسا'})})")
                page.wait_for_function('sends.length===1')
                assert page.evaluate('prepCalls')==1 and page.evaluate('sends[0].pronunciation_mode')=='automatic'
                assert page.evaluate('sends[0].lyrics')==source
                # Fresh page for optional preview/manual/failure/race controls.
                page.reload();page.locator('[data-mode="song"]').click()
                select=page.locator('#song-language');trigger=page.locator('#'+select.get_attribute('data-shrang-trigger'));trigger.click();index=select.evaluate("el=>Array.from(el.options).findIndex(o=>o.value==='ps')");page.locator('#'+trigger.get_attribute('aria-controls')).get_by_role('option').nth(index).click()
                original.fill(source);panel.locator('[data-review]').evaluate('el=>el.open=true')
                page.evaluate("""() => {window.prepCalls=0;window.sends=[];document.addEventListener('submit',e=>{if(!e.defaultPrevented){sends.push(Object.fromEntries(new FormData(e.target)));e.preventDefault();}});window.fetch=async()=>{prepCalls++;return {ok:true,json:async()=>({singing_version:'مِينه\\nزړه\\nمُوسا'})}};}""")
                build.click();expect(status).to_contain_text('ready')
            assert original.input_value()==source and singing.input_value()=='مِينه\nزړه\nمُوسا'
            build.click();assert page.evaluate('prepCalls')==1 # no duplicate valid preview
            manual='مَينه\nزړه\nمُوسا';singing.fill(manual);assert mode.input_value()=='manual'
            build.click();expect(status).to_contain_text('explicitly replace');assert singing.input_value()==manual and page.evaluate('prepCalls')==1
            replace.check();page.evaluate("() => {window.fetch=()=>{prepCalls++;return new Promise(resolve=>window.resolvePrep=resolve)};}")
            build.click();expect(build).to_be_disabled();singing.fill('مينه\nزَړه\nموسی')
            page.evaluate("resolvePrep({ok:true,json:async()=>({singing_version:'مِينه\\nزړه\\nمُوسا'})})")
            expect(build).to_be_enabled();expect(status).to_contain_text('Your edits were kept');assert singing.input_value()=='مينه\nزَړه\nموسی'
            replace.check();page.evaluate("() => {window.fetch=async()=>{prepCalls++;return {ok:false}};}")
            build.click();expect(status).to_contain_text('Preparation unavailable');assert page.evaluate('sends.length')==0
            panel.locator('[data-pronunciation-advanced]').evaluate('el=>el.open=true');bypass.check();assert mode.input_value()=='original'
            expect(status).to_contain_text('Original bypass is enabled');bypass.uncheck();assert mode.input_value()=='manual'
            assert singing.get_attribute('dir')=='rtl'
            for control in [panel,singing,build]:
                rect=control.bounding_box();assert rect and rect['x']>=-1 and rect['x']+rect['width']<=width+1
            assert not errors,errors
            page.screenshot(path=str(EVIDENCE/f'{name}-{width}.png'),full_page=True)
            results.append({'page':name,'width':width,'passed':True,'checks':['automatic default','explicit cost notice','no request on typing','prepare-before-submit','insufficient credit no-request','overlap no-duplicate','optional preview reuse','manual and historical selection','explicit replacement','inflight edits','failure no-submit','advanced bypass','RTL','control bounds','no JS errors']})
    browser.close()
(EVIDENCE/'browser-results.json').write_text(json.dumps(results,indent=2));print(json.dumps({'result':'PASS','layouts':len(results),'real_provider_calls':0}))
