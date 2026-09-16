"""Run after SharedInteractionTest. Synthetic fixtures; all outbound requests blocked."""
import json
from pathlib import Path
from urllib.parse import urlparse
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[2]
FIXTURES = Path('/tmp/shrang-interaction-fixtures')
WIDTHS = [1440, 1024, 768, 390, 320]
counts = {'header_layouts': 0, 'confirmation_cases': 0, 'unchanged_cases': 0, 'copy_cases': 0}
errors, native = [], []
with sync_playwright() as p:
    browser = p.chromium.launch(headless=True, args=['--no-sandbox'])
    page = browser.new_page()
    current = ''
    def route(r):
        path = urlparse(r.request.url).path
        if r.request.method != 'GET':
            raise AssertionError('Unexpected outbound action')
        if path in ['/css/shrang.css', '/js/shrang-ui.js'] or path.startswith('/favicons/'):
            f = ROOT / 'public' / path.lstrip('/')
            if f.is_file():
                r.fulfill(path=str(f)); return
        if r.request.resource_type == 'document':
            r.fulfill(body=current, content_type='text/html')
        else:
            r.abort()
    page.route('**/*', route)
    page.on('pageerror', lambda e: errors.append(str(e)))
    page.on('dialog', lambda d: (native.append(d.type), d.dismiss()))
    def load(name):
        global current
        current = (FIXTURES / (name+'.html')).read_text()
        page.goto('https://interaction.test/'+name, wait_until='load')
    def fitted(locator):
        b = locator.bounding_box()
        return b and b['x'] >= -1 and b['x']+b['width'] <= page.viewport_size['width']+1
    for width in WIDTHS:
        page.set_viewport_size({'width':width, 'height':900})
        for locale in ['en','ps','fa']:
            load('create-'+locale)
            for name in ['lang','avatar']:
                button = page.locator('#sh-'+name+'-btn'); menu = page.locator('#sh-'+name+'-drop')
                assert button.get_attribute('aria-expanded') == 'false'
                button.click(); assert menu.is_visible() and fitted(menu)
                assert button.get_attribute('aria-expanded') == 'true'
                button.click(); assert not menu.is_visible()
                assert button.get_attribute('aria-expanded') == 'false'
                button.click(); page.keyboard.press('Escape')
                assert not menu.is_visible() and button.evaluate('e=>e===document.activeElement')
                button.click(); page.mouse.click(width/2, 880)
                assert not menu.is_visible() and button.get_attribute('aria-expanded') == 'false'
            page.locator('#sh-lang-btn').click(); page.locator('#sh-avatar-btn').click()
            assert not page.locator('#sh-lang-drop').is_visible()
            assert page.locator('#sh-lang-btn').get_attribute('aria-expanded') == 'false'
            assert page.locator('#sh-avatar-drop').is_visible()
            page.keyboard.press('Escape')
            page.locator('[data-mode="song"]').click()
            page.locator('#song-language').select_option('ps')
            page.locator('#pronunciation-mode').select_option('automatic')
            for select in page.locator('select:visible').all():
                assert fitted(select)
                css = select.evaluate('e=>{let s=getComputedStyle(e);return {image:s.backgroundImage,pos:s.backgroundPosition,pad:s.paddingInlineEnd}}')
                assert 'svg' in css['image'] and float(css['pad'].replace('px','')) >= 40
                assert ('100%' in css['pos']) == (locale == 'en'), css
            label = page.locator('.sh-selected-label')
            if width <= 480:
                assert label.is_visible() and fitted(label)
                assert label.inner_text() == 'Build from approved pronunciation rules'
                assert label.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
            if width in [1440,390,320] and locale in ['en','ps']:
                page.screenshot(path='/tmp/interactions-'+locale+'-'+str(width)+'.png', full_page=True)
            counts['header_layouts'] += 1
        load('actions')
        # Observe native form submission after inline handlers, but never send it.
        page.evaluate('''() => {window.actions=[]; document.addEventListener('submit', e=>{
            if (!e.defaultPrevented) actions.push({id:e.target.id,action:e.target.getAttribute('action'),method:e.target.method,
                fields:Object.fromEntries(new FormData(e.target,e.submitter))});
            e.preventDefault();
        });}''')
        for index in range(18):
            form = page.locator('#case-'+str(index)); button = form.locator('button')
            before = page.evaluate('actions.length')
            button.click(); dialog=page.locator('#sh-action-dialog')
            assert dialog.is_visible() and fitted(dialog), (width,index)
            assert page.locator('#sh-action-cancel').evaluate('e=>e===document.activeElement')
            page.keyboard.press('Shift+Tab')
            assert page.locator('#sh-action-confirm').evaluate('e=>e===document.activeElement')
            page.locator('#sh-action-cancel').click()
            assert page.evaluate('actions.length') == before and not dialog.is_visible()
            assert button.evaluate('e=>e===document.activeElement')
            button.click(); page.keyboard.press('Escape')
            assert page.evaluate('actions.length') == before and not dialog.is_visible()
            button.click(); page.locator('#sh-action-confirm').click()
            assert page.evaluate('actions.length') == before+1
            result = page.evaluate('actions.at(-1)')
            assert result['action'].endswith('/actions/'+str(index)) and result['method']=='post'
            assert result['fields']['_method']=='DELETE' and result['fields']['_token']=='synthetic-only'
            assert result['fields']['intent']=='original' and result['fields']['amount']=='12'
            button.click(); assert page.evaluate('actions.length') == before+1
            counts['confirmation_cases'] += 1
        plain=page.locator('#plain-select')
        for direction in ['ltr','rtl']:
            page.evaluate('(d)=>document.documentElement.dir=d',direction)
            assert fitted(plain)
            assert 'svg' in plain.evaluate('e=>getComputedStyle(e).backgroundImage')
            assert ('100%' in plain.evaluate('e=>getComputedStyle(e).backgroundPosition')) == (direction=='ltr')
        # Unchanged settings/AI/financial values still follow their original no-dialog path.
        load('actions')
        page.evaluate('''() => {window.actions=[];document.addEventListener('submit',e=>{if(!e.defaultPrevented)actions.push(e.target.id);e.preventDefault()});}''')
        for form in page.locator('form').all():
            handler=form.get_attribute('onsubmit')
            if 'confirmChanged' in handler:
                form.locator('[name="value"]').fill('old')
            elif 'confirmMaterialEdit' in handler:
                page.evaluate('editingPackage={credits:20,price:"2.00"}')
            else: continue
            before=page.evaluate('actions.length');form.locator('button').click()
            assert page.evaluate('actions.length')==before+1 and not page.locator('#sh-action-dialog').is_visible()
            counts['unchanged_cases']+=1
        # Required inputs remain mandatory before opening confirmation.
        form=page.locator('#case-0');form.locator('[name="reason"]').fill('')
        before=page.evaluate('actions.length');form.locator('button').click()
        assert not page.locator('#sh-action-dialog').is_visible() and page.evaluate('actions.length')==before
        # Successful clipboard behavior is unchanged; unavailable API gets manual copy UI.
        page.evaluate("Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:url=>{window.copied=url;return Promise.resolve()}}})")
        page.locator('#share').click();assert page.evaluate('window.copied')=='https://example.test/already-authorized-link'
        assert not page.locator('#sh-action-dialog').is_visible()
        page.evaluate("Object.defineProperty(navigator,'clipboard',{configurable:true,value:undefined})")
        page.locator('#share').click();assert page.locator('#sh-action-dialog').is_visible()
        assert page.locator('#sh-copy-link').input_value()=='https://example.test/already-authorized-link'
        assert page.locator('#sh-copy-link').evaluate('e=>e.selectionEnd-e.selectionStart===e.value.length')
        assert fitted(page.locator('#sh-copy-link'))
        page.locator('#sh-action-cancel').click();assert page.locator('#sh-copy-link').input_value()==''
        counts['copy_cases']+=1
    browser.close()
assert not errors, errors
assert not native, native
print(json.dumps({'passed':counts,'browser_errors':errors,'native_popups':native}))
