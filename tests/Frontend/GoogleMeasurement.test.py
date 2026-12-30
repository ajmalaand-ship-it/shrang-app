"""Isolated browser check using the normal signup, checkout and verified webhook paths."""
import hashlib
import hmac
import json
import os
import sys
import time
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright

origin = sys.argv[1]
assert urlsplit(origin).hostname == '127.0.0.1'
with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.environ['SHRANG_BROWSER_EXECUTABLE'], args=['--no-sandbox'])
    context = browser.new_context(viewport={'width': 390, 'height': 900})
    context.add_cookies([{'name': 'shrang_measurement_consent', 'value': 'granted', 'url': origin}])

    pixel = 'https://bzrcdn.openai.com/sdk/oaiq.min.js'
    def route(request):
        if request.request.url.startswith(origin + '/'):
            request.continue_()
        elif request.request.url == pixel:
            request.fulfill(status=200, content_type='application/javascript', body='''
                window.adsCalls = Array.from(window.oaiq.q, args => Array.from(args));
                window.oaiq = (...args) => window.adsCalls.push(args);
            ''')
        elif request.request.resource_type == 'script':
            request.fulfill(status=200, content_type='application/javascript', body='')
        elif request.request.resource_type == 'stylesheet':
            request.fulfill(status=200, content_type='text/css', body='')
        else:
            request.fulfill(status=200, body='')

    context.route('**/*', route)
    page = context.new_page()
    landing = origin + '/ar?utm_source=first-ad&oppref=abc&oppcref=def&oaiq_test_session_id=test123&oaiq_test_pixel_id=5xivfeorqCed3V17TUHhLH'
    assert page.goto(landing).ok and page.url == landing
    assert page.locator('html').get_attribute('lang') == 'ar'
    assert page.evaluate('window.adsCalls') == [
        ['consent', True], ['init', {'pixelId': '5xivfeorqCed3V17TUHhLH', 'debug': True}]]
    assert page.locator(f'script[src="{pixel}"]').count() == 1
    assert page.goto(origin + '/ar/register?utm_source=later-ad').ok
    for name, value in {
        'name': 'Measurement Listener', 'email': 'measurement-browser@example.test',
        'password': 'fixture-password', 'password_confirmation': 'fixture-password',
    }.items():
        page.locator(f'form input[name="{name}"]').fill(value)
    page.locator('form button[type=submit]').click()
    page.wait_for_url('**/song-language')
    def events(name):
        return page.evaluate("(name) => window.dataLayer.filter(item => item[0] === 'event' && item[1] === name).map(item => item[2] || {})", name)

    assert page.evaluate("typeof window.gtag === 'function'")
    assert events('sign_up') == [{}]
    assert events('conversion') == [{'send_to': 'AW-18626482689/VOPCCIyT3skdEIGk5rFF'}]
    assert not page.evaluate("window.adsCalls.some(c => c[0] === 'measure')")
    page.locator('#song_language').select_option('en')
    page.locator('form[action$="/song-language"] button[type=submit]').click()
    page.wait_for_url('**/create')
    assert events('sign_up') == []
    page.reload()
    assert events('sign_up') == []
    assert events('conversion') == []
    assert page.goto(origin + '/credits').ok
    pack = page.locator('form[action$="/credits/buy"] input[name=package_id]').first.input_value()
    page.locator('form[action$="/credits/buy"] button').first.click()
    page.wait_for_url('**/__smoke/checkout')
    order = context.request.get(origin + '/__measurement/order').json()
    assert order['reference'].startswith('smoke-session-')
    assert page.goto(origin + '/credits?success=1&order=' + order['id']).ok
    assert events('purchase') == []
    assert events('conversion') == []

    assert not page.evaluate("window.adsCalls.some(c => c[0] === 'measure')")
    payload = json.dumps({'id': 'evt_test_measurement_browser', 'type': 'payment_intent.succeeded',
                          'livemode': False, 'data': {'object': {'id': 'pi_test_measurement_browser',
                          'amount_received': 525, 'currency': 'usd', 'payment_details': {'order_reference': order['reference']}}}})
    timestamp = int(time.time())
    signature = hmac.new(b'whsec_measurement_fixture', f'{timestamp}.{payload}'.encode(), hashlib.sha256).hexdigest()
    for _ in range(2):
        response = context.request.post(origin + '/webhooks/stripe', data=payload, headers={
            'Content-Type': 'application/json', 'Stripe-Signature': f't={timestamp},v1={signature}',
        })
        assert response.ok
    # Simulate the pending page fetching confirmed HTML without executing it.
    poll = context.request.get(page.url)
    assert poll.ok and 'data-checkout-status="confirmed"' in poll.text()
    assert events('purchase') == []
    context.add_cookies([{'name': 'shrang_measurement_consent', 'value': 'denied', 'url': origin}])
    page.reload()
    assert events('purchase') == []
    assert events('conversion') == []
    assert not page.locator('script[src*="googletagmanager.com"]').count()
    assert not page.locator(f'script[src="{pixel}"]').count()
    context.add_cookies([{'name': 'shrang_measurement_consent', 'value': 'granted', 'url': origin}])
    # A cancelled navigation response and a blocked pixel cannot consume Meta.
    assert context.request.get(page.url).ok
    page.route('**/fbevents.js', lambda r: r.abort())
    page.evaluate('''pack => {
        window.shrangConversion('checkout_started', 'create');
        const key = Object.keys(sessionStorage).find(k => k.startsWith('shrang.conversion.checkout.'));
        sessionStorage.setItem(key.replace('conversion.checkout', 'returnToCreate'), JSON.stringify({
            pack, url: location.origin + '/create', expires: Date.now() + 60000
        }));
    }''', pack)
    page.reload(wait_until='commit')
    page.wait_for_url('**/create#resume-create')
    page.wait_for_function("window.dataLayer.some(c => c[1] === 'purchase')")
    assert not page.evaluate("window.fbq.queue.some(c => c[1] === 'Purchase')")
    purchase = {'value': 5.25, 'currency': 'USD', 'transaction_id': order['id']}
    assert events('purchase') == [purchase]
    assert events('conversion') == [{**purchase, 'send_to': 'AW-18626482689/Ya47CI-T3skdEIGk5rFF'}]
    page.wait_for_load_state('networkidle')
    assert page.evaluate("window.adsCalls.filter(c => c[0] === 'measure')") == [
        ['measure', 'order_created', {'type': 'contents', 'amount': 525, 'currency': 'USD'}, {'event_id': order['id']}]]
    page.unroute('**/fbevents.js')
    assert page.goto(origin + '/dashboard').ok
    page.wait_for_function("window.fbq.queue.some(c => c[1] === 'Purchase')")
    assert page.evaluate("window.fbq.queue.filter(c => c[1] === 'Purchase').map(c => Array.from(c))") == [
        ['track', 'Purchase', {'value': 5.25, 'currency': 'USD'}, {'eventID': order['id']}]]
    assert events('purchase') == []
    assert events('conversion') == []
    page.wait_for_load_state('networkidle')
    assert not page.evaluate("window.adsCalls.some(c => c[0] === 'measure')")
    page.reload()
    page.wait_for_load_state('networkidle')
    assert not page.evaluate("window.adsCalls.some(c => c[0] === 'measure')")
    assert events('purchase') == []
    assert events('conversion') == []
    assert not page.evaluate("window.fbq.queue.some(c => c[1] === 'Purchase')")
    context.close()

    context = browser.new_context()
    context.route('**/*', route)
    admin = context.new_page()
    assert admin.goto(origin + '/login').ok
    admin.locator('form input[name=email]').fill(os.environ['SHRANG_SMOKE_ADMIN'])
    admin.locator('form input[name=password]').fill('fixture-password')
    admin.locator('form button[type=submit]').click()
    admin.wait_for_url('**/create')
    assert admin.goto(origin + '/admin').ok
    assert 'GTM-MR3CRWQ5' not in admin.content()
    assert pixel not in admin.content()
    browser.close()
print('PASS Arabic visitor → signup and Ads conversion once → signed Stripe test webhook → purchase and Google, Meta and OpenAI Ads conversions once → Admin tag absent', flush=True)
