"""Run after isolated AccountDeletionTest; never connects to the application/server.
Uses its synthetic rendered HTML, local CSS, and intercepted browser requests.
"""
import asyncio
import json
import os
from pathlib import Path
from urllib.parse import parse_qs, urlparse
from playwright.async_api import async_playwright

ROOT = Path(__file__).resolve().parents[2]
checks = 0

def check(value, label):
    global checks
    assert value, label
    checks += 1

async def main():
    for key, value in {'APP_ENV': 'testing', 'SHRANG_TEST_ENVIRONMENT': 'isolated',
                       'DB_CONNECTION': 'sqlite', 'DB_DATABASE': ':memory:'}.items():
        check(os.environ.get(key) == value, 'Isolation: '+key)
    google = os.environ.get('GOOGLE_DELETE_VERIFIED') == '1'
    filename = 'account-google-confirmation.html' if google else 'account-confirmation.html'
    html = (ROOT/'storage/framework/testing'/filename).read_text()
    css = (ROOT/'public/css/shrang.css').read_text()
    async with async_playwright() as p:
        browser = await p.chromium.launch(headless=True, args=['--no-sandbox'])
        for width, direction, activation in [(1280, 'ltr', 'click'), (390, 'ltr', 'enter'), (390, 'rtl', 'click')]:
            context = await browser.new_context(viewport={'width': width, 'height': 844})
            requests, popups, errors = [], [], []
            async def intercept(route):
                req = route.request
                if req.url == 'https://confirmation.example.test/account' and req.method == 'POST':
                    requests.append(parse_qs(req.post_data, keep_blank_values=True))
                    await route.fulfill(status=200, content_type='text/html', body='Synthetic submission received')
                elif req.resource_type == 'stylesheet':
                    await route.fulfill(status=200, content_type='text/css', body='')
                else:
                    await route.abort()
            await context.route('**/*', intercept)
            page = await context.new_page()
            page.on('dialog', lambda dialog: popups.append(dialog.type))
            page.on('pageerror', lambda error: errors.append(str(error)))
            await page.set_content(html, wait_until='domcontentloaded')
            await page.add_style_tag(content=css)
            await page.evaluate('(dir) => document.documentElement.dir = dir', direction)
            check(not await page.locator('#account-delete-backdrop').is_visible(), 'Initially hidden')
            check((await page.locator('#account-delete-password').get_attribute('required') is not None) == (not google), 'Password requirement matches authentication proof')
            if google:
                check(not await page.locator('#account-delete-password').is_visible(), 'Linked Google password hidden by default')
                check(await page.locator('#account-delete-password').is_disabled(), 'Hidden password not submitted')
                await page.locator('#account-delete-password-option summary').click()
                await page.wait_for_function("() => !document.getElementById('account-delete-password').disabled")
                check(await page.locator('#account-delete-password').is_visible(), 'Optional password opens')
                await page.locator('#account-delete-password-option summary').click()
                await page.wait_for_function("() => document.getElementById('account-delete-password').disabled")
            check(await page.locator('#account-delete-password').evaluate("e => !e.closest('[role=dialog]')"), 'Password stays on page')
            action = await page.locator('#account-delete-form').get_attribute('action')
            check(urlparse(action).path == '/account', 'Existing account action')
            # Only the test fixture action/target changes; submission uses the real view JS/native form path.
            await page.evaluate('''() => {
                const frame = document.createElement('iframe'); frame.name = 'synthetic-result';
                frame.hidden = true; document.body.append(frame);
                const form = document.getElementById('account-delete-form');
                form.action = 'https://confirmation.example.test/account'; form.target = frame.name;
            }''')
            if not google:
                await page.locator('#account-delete-open').click()
                check(not await page.locator('#account-delete-backdrop').is_visible(), 'Empty password prevents opening')
                await page.locator('#account-delete-password').fill('synthetic-password')
            else:
                check(await page.locator('button:has-text("Verify with Google sign-in")').count() == 1, 'Google verification option present')
            if activation == 'enter':
                await page.locator('#account-delete-open' if google else '#account-delete-password').press('Enter')
            else:
                await page.locator('#account-delete-open').click()
            check(await page.locator('#account-delete-dialog').is_visible(), 'Opens on submission')
            check(await page.locator('#account-delete-cancel').evaluate('e => e === document.activeElement'), 'Cancel initial focus '+str(await page.evaluate('document.activeElement.id')))
            check(len(requests) == 0, 'Opening never submits')
            for text in ['Delete your account?', 'This cannot be undone.', 'Delete My Account', 'Cancel']:
                check(text in await page.locator('#account-delete-dialog').inner_text(), 'Wording: '+text)
            box = await page.locator('#account-delete-dialog').bounding_box()
            check(box['x'] >= 0 and box['x']+box['width'] <= width+1, 'Dialog fits viewport')
            await page.keyboard.press('Shift+Tab')
            check(await page.locator('#account-delete-confirm').evaluate('e => e === document.activeElement'), 'Reverse tab contained')
            await page.keyboard.press('Tab')
            check(await page.locator('#account-delete-cancel').evaluate('e => e === document.activeElement'), 'Forward tab contained')
            await page.locator('#account-delete-open').evaluate('e => e.focus()')
            check(await page.locator('#account-delete-cancel').evaluate('e => e === document.activeElement'), 'Background focus contained')
            await page.locator('#account-delete-cancel').click()
            check(not await page.locator('#account-delete-backdrop').is_visible(), 'Cancel closes')
            check(len(requests) == 0, 'Cancel no submission')
            check(await page.locator('#account-delete-open').evaluate('e => e === document.activeElement'), 'Focus restored')
            await page.locator('#account-delete-open').click()
            await page.keyboard.press('Escape')
            check(not await page.locator('#account-delete-backdrop').is_visible() and not requests, 'Escape cancels')
            await page.locator('#account-delete-open').dblclick()
            check(await page.locator('#account-delete-dialog').is_visible() and not requests, 'Double opening click does not submit or close')
            check(await page.locator('#account-delete-dialog').evaluate('e => e.contains(document.activeElement)'), 'Double opening click keeps focus in dialog')
            await page.locator('#account-delete-backdrop').dispatch_event('click')
            check(await page.locator('#account-delete-backdrop').is_visible() and not requests, 'Backdrop does not dismiss destructive confirmation')
            await page.screenshot(path=str(ROOT/f'storage/framework/testing/account-confirmation-{width}-{direction}.png'))
            await page.locator('#account-delete-confirm').dblclick()
            await page.wait_for_function("() => document.querySelector('#account-delete-dialog').getAttribute('aria-busy') === 'true'")
            await page.wait_for_timeout(150)
            # Repeated synthetic events also exercise the JS latch after controls disable.
            await page.locator('#account-delete-confirm').dispatch_event('click')
            await page.locator('#account-delete-form').dispatch_event('submit')
            await page.wait_for_timeout(150)
            check(len(requests) == 1, 'Exactly one native form request')
            check(requests[0].get('_method') == ['DELETE'], 'DELETE override preserved')
            check(requests[0].get('password') == (None if google else ['synthetic-password']), 'Password or Google-only submission preserved')
            check(bool(requests[0].get('_token')), 'CSRF preserved')
            for element in ['open', 'cancel', 'confirm']:
                check(await page.locator('#account-delete-'+element).is_disabled(), 'Submission lock '+element)
            check(not popups, 'No browser confirm or alert')
            check(not errors, 'No JavaScript errors')
            await page.set_content((ROOT/'storage/framework/testing/account-deletion-error.html').read_text(), wait_until='domcontentloaded')
            await page.add_style_tag(content=css)
            check(await page.locator('#delete-account #account-delete-error').is_visible(), 'Deletion error visible in section')
            check(await page.locator('#account-delete-error').evaluate('e => e === document.activeElement'), 'Error receives focus after redirect')
            check(await page.locator('#account-delete-error').get_attribute('role') == 'alert', 'Error announced accessibly')
            check('Permanently delete your account and clips. This cannot be undone.' in await page.locator('#delete-account').inner_text(), 'Concise page copy')
            await context.close()
        await browser.close()
    print(json.dumps({'scenarios': 3, 'assertions': checks, 'result': 'PASS', 'google_verified': google, 'real_network_requests': 0}))

asyncio.run(main())
