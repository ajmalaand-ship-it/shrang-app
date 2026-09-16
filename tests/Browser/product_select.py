"""Isolated browser verification; run ProductSelectTest and SharedInteractionTest first."""
from pathlib import Path
from urllib.parse import urlparse
from playwright.sync_api import sync_playwright, expect
import json
ROOT=Path(__file__).resolve().parents[2]
fixtures=Path('/tmp/shrang-interaction-fixtures');html='';errors=[];native=[];counts={'create_layouts':0,'other_controls':0,'edge_scroll_keyboard':0,'full_page_layouts':0,'touch_scroll':0}
with sync_playwright() as p:
 browser=p.chromium.launch(headless=True,args=['--no-sandbox']);page=browser.new_page()
 page.add_init_script("""window.submissions=[];HTMLFormElement.prototype.submit=function(){submissions.push(Object.fromEntries(new FormData(this)))};HTMLSelectElement.prototype.showPicker=function(){throw Error('Native picker must never be called')};document.addEventListener('submit',e=>{e.preventDefault();submissions.push(Object.fromEntries(new FormData(e.target)))})""")
 def route(r):
  path=urlparse(r.request.url).path
  assert r.request.method=='GET','Unexpected outgoing action'
  if path.startswith(('/css/','/js/','/favicons/')):
   f=ROOT/'public'/path.lstrip('/')
   if f.is_file():r.fulfill(path=str(f));return
  if r.request.resource_type=='document':r.fulfill(body=html,content_type='text/html')
  else:r.abort()
 page.route('**/*',route);page.on('pageerror',lambda e:errors.append(str(e)));page.on('dialog',lambda d:(native.append(d.type),d.dismiss()))
 def load(name,direction=None):
  global html
  html=(fixtures/(name+'.html')).read_text();page.goto('https://select.test/'+name,wait_until='load')
  if direction:page.evaluate('(d)=>document.documentElement.dir=d',direction)
 def button(select):return page.locator('#'+select.get_attribute('data-shrang-trigger'))
 def menu(btn):return page.locator('#'+btn.get_attribute('aria-controls'))
 def fits(loc):
  r=loc.bounding_box();v=page.viewport_size
  assert r and r['x']>=-1 and r['y']>=-1 and r['x']+r['width']<=v['width']+1 and r['y']+r['height']<=v['height']+1,r
 def choose(select,value):
  idx=select.evaluate('(e,v)=>Array.from(e.options).findIndex(o=>o.value===v)',value);btn=button(select);btn.click();lst=menu(btn);fits(lst);lst.get_by_role('option').nth(idx).click();assert select.input_value()==value;assert btn.get_attribute('aria-expanded')=='false'
 def hidden(select):
  assert select.get_attribute('tabindex')=='-1' and select.get_attribute('aria-hidden')=='true'
  assert select.evaluate('e=>e.hidden&&getComputedStyle(e).display==="none"&&e.getClientRects().length===0')
  select.evaluate('e=>e.focus()');assert not select.evaluate('e=>e===document.activeElement')
 for width in [1440,1024,768,390,320]:
  page.set_viewport_size({'width':width,'height':850})
  for locale in ['en','ps','fa']:
   load('create-'+locale);page.locator('[data-mode="song"]').click()
   for select in page.locator('select[data-shrang-select]').all():hidden(select)
   language=page.locator('#song-language');style=page.locator('#song-style');pron=page.locator('#pronunciation-mode')
   assert language.input_value()=='en'
   assert style.input_value()==page.evaluate('Object.keys(styles.en)[0]')
   choose(language,'fa_ir')
   expected=['persian_classical','persian_ghazal','iranian_pop','romantic','sad','cinematic']
   assert style.locator('option').evaluate_all('es=>es.map(e=>e.value)')==expected
   btn=button(style);btn.click();lst=menu(btn);fits(lst)
   assert lst.get_by_role('option').all_text_contents()==['Persian classical','Persian ghazal','Iranian pop','Romantic','Sad and reflective','Cinematic']
   assert lst.get_by_role('option').first.get_attribute('aria-selected')=='true'
   btn.click();assert not lst.is_visible()
   btn.click();page.keyboard.press('Escape');assert not lst.is_visible() and btn.evaluate('e=>e===document.activeElement')
   btn.click();page.locator('.create-page__header').click();assert not lst.is_visible()
   btn.focus();page.keyboard.press('Enter');page.keyboard.press('ArrowDown');page.keyboard.press(' ')
   assert style.input_value()=='persian_ghazal'
   choose(style,'iranian_pop')
   payload=page.locator('#create-song-form').evaluate('e=>Object.fromEntries(new FormData(e))')
   assert payload['language']=='fa_ir' and payload['style']=='iranian_pop'
   # Language changes still drive the original style table and pronunciation visibility.
   choose(language,'ps');assert style.input_value()==page.evaluate('Object.keys(styles.ps)[0]')
   choose(pron,'automatic');assert button(pron).inner_text()=='Build from approved pronunciation rules'
   assert button(pron).evaluate('e=>e.scrollWidth<=e.clientWidth+1')
   payload=page.locator('#create-song-form').evaluate('e=>Object.fromEntries(new FormData(e))')
   assert payload['language']=='ps' and payload['pronunciation_mode']=='automatic'
   assert payload['style']==page.evaluate('Object.keys(styles.ps)[0]')
   assert page.locator('input[type="radio"][name="voice"]').count()>0
   button(pron).click();fits(menu(button(pron)))
   for opt in menu(button(pron)).get_by_role('option').all():assert opt.evaluate('e=>e.scrollWidth<=e.clientWidth+1&&e.getBoundingClientRect().height>=44')
   if width in [390,320] and locale in ['en','ps']:page.screenshot(path='/tmp/product-select-'+locale+'-'+str(width)+'.png')
   page.keyboard.press('Escape')
   page.locator('#song-lyrics').fill('Synthetic pronunciation input')
   page.evaluate("() => { window.fetch=async (url,options)=>{window.previewRequest=JSON.parse(options.body);return {ok:true,json:async()=>({singing_version:'Synthetic derived version'})}}; }")
   page.locator('#build-singing-version').click()
   expect(button(pron)).to_have_text('Use my edited Singing Version')
   assert pron.input_value()=='manual' and page.locator('#singing-version').input_value()=='Synthetic derived version'
   assert page.evaluate('previewRequest.lyrics')=='Synthetic pronunciation input'
   counts['create_layouts']+=1
  for direction in ['ltr','rtl']:
   load('product-selects',direction)
   for select in page.locator('select').all():
    hidden(select);btn=button(select);initial=select.input_value();values=select.locator('option').evaluate_all('es=>es.map(e=>e.value)')
    expect(btn).to_have_text(select.locator('option:checked').inner_text())
    choose(select,values[-1]);expect(btn).to_have_text(select.locator('option:checked').inner_text())
    form=select.locator('xpath=ancestor::form');name=select.get_attribute('name')
    assert form.evaluate('(e,n)=>new FormData(e).get(n)',name)==values[-1]
    form.locator('[type="reset"]').click();page.wait_for_timeout(5);assert select.input_value()==initial
    expect(btn).to_have_text(select.locator('option:checked').inner_text())
    counts['other_controls']+=1
   assert len(page.evaluate('submissions'))==3 # Existing Discover auto-submit once per changed filter.
   reason=page.locator('#report-reason');form=reason.locator('xpath=ancestor::form');before=len(page.evaluate('submissions'))
   form.locator('[type="submit"]').click();assert len(page.evaluate('submissions'))==before
   assert button(reason).get_attribute('aria-invalid')=='true' and button(reason).evaluate('e=>e===document.activeElement')
   choose(reason,'spam');form.locator('[type="submit"]').click();assert page.evaluate('submissions.at(-1).reason')=='spam'
   # Stress one shared instance with a long list and a viewport-edge anchor.
   reason.evaluate('e=>{e.replaceChildren(...Array.from({length:40},(_,i)=>new Option("Long option "+i+" — readable label","v"+i)));e.value="v35"}')
   page.wait_for_timeout(10);btn=button(reason)
   btn.locator('..').evaluate('e=>{e.style.position="fixed";e.style.bottom="8px";e.style.left="8px";e.style.width="240px";e.style.zIndex="500"}')
   btn.click();lst=menu(btn);fits(lst)
   assert lst.bounding_box()['y']<btn.bounding_box()['y']
   assert lst.evaluate('e=>e.scrollHeight>e.clientHeight&&getComputedStyle(e).touchAction==="pan-y"')
   active=lst.locator('[aria-selected="true"]');a=active.bounding_box();b=lst.bounding_box();assert a['y']>=b['y'] and a['y']+a['height']<=b['y']+b['height']+1
   if width==390 and direction=='ltr':
    session=page.context.new_cdp_session(page)
    session.send('Emulation.setTouchEmulationEnabled',{'enabled':True})
    x=b['x']+b['width']/2; y=b['y']+60; before_scroll=lst.evaluate('e=>e.scrollTop')
    session.send('Input.dispatchTouchEvent',{'type':'touchStart','touchPoints':[{'x':x,'y':y}]})
    for step in range(1,8):
     session.send('Input.dispatchTouchEvent',{'type':'touchMove','touchPoints':[{'x':x,'y':y+step*18}]});page.wait_for_timeout(20)
    session.send('Input.dispatchTouchEvent',{'type':'touchEnd','touchPoints':[]});page.wait_for_timeout(100)
    assert lst.is_visible() and lst.evaluate('e=>e.scrollTop')<before_scroll
    session.send('Emulation.setTouchEmulationEnabled',{'enabled':False});counts['touch_scroll']+=1
   page.keyboard.press('Home');page.keyboard.press('ArrowDown');page.keyboard.press('Enter');assert reason.input_value()=='v1'
   btn.click();page.keyboard.press('End');page.keyboard.press('Enter');assert reason.input_value()=='v39'
   btn.click();page.keyboard.press('Tab');assert not lst.is_visible()
   reason.evaluate('e=>e.disabled=true');page.wait_for_timeout(5);assert btn.is_disabled()
   counts['edge_scroll_keyboard']+=1
  for product in ['account','discover','support']:
   for direction in ['ltr','rtl']:
    load('full-'+product,direction)
    if product=='discover' and page.locator('.discover-filter-toggle').is_visible():page.locator('.discover-filter-toggle').click()
    for select in page.locator('select[data-shrang-select]').all():
     hidden(select);btn=button(select);btn.scroll_into_view_if_needed();fits(btn)
     btn.click();fits(menu(btn));page.keyboard.press('Escape')
    counts['full_page_layouts']+=1
 browser.close()
assert not errors,errors
assert not native,native
result={'passed':counts,'javascript_errors':errors,'native_dialogs':native,'interactive_native_selects':0}
Path('/tmp/product-select-browser-results.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
