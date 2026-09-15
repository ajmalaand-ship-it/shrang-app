from pathlib import Path
from playwright.sync_api import sync_playwright
from urllib.parse import urlparse,parse_qs,unquote
import json,gzip,base64,os
r=Path(__file__).resolve().parents[2]
manifest=json.loads((r/'public/build/manifest.json').read_text());entry=manifest['resources/js/app.js']['file']
config={'autocapture_opt_out':False,'sessionRecording':{'endpoint':'/s/','minimumDurationMilliseconds':0,'sampleRate':1,'version':'v2'},'surveys':False,'hasFeatureFlags':False,'supportedCompression':['gzip-js']}
checks=0
def check(value,label):
 global checks
 if not value:raise AssertionError(label)
 checks+=1

def html(user):
 return '''<!DOCTYPE html><html><head><meta name="csrf-token" content="PRIVATE_CSRF_SENTINEL"><meta name="shrang-analytics-user" content="'''+user+'''"><script type="module" src="/build/'''+entry+'''"></script></head><body><h1>Shrang fixture</h1><button id="action" onclick="this.textContent='Clicked'">Try button</button><input type="password" name="password" value="PRIVATE_PASSWORD_SENTINEL"><input autocomplete="cc-number" value="4111111111111111"><input type="hidden" name="token" value="PRIVATE_AUTH_SENTINEL"><textarea id="song-lyrics">PRIVATE_LYRICS_SENTINEL</textarea><p class="lyrics">PRIVATE_RENDERED_LYRICS_SENTINEL</p><a id="safe-link" href="/next?token=PRIVATE_URL_SENTINEL">Next</a><form method="POST" action="/logout"><input type="hidden" name="_token" value="PRIVATE_CSRF_SENTINEL"><button id="logout">Log out</button></form></body></html>'''

def decode(request):
 raw=request.post_data_buffer
 if not raw:
  values=parse_qs(urlparse(request.url).query)
  if 'data' not in values:return None
  try:return json.loads(base64.b64decode(values['data'][0]))
  except Exception:return None
 try:
  if raw[:2]==b'\x1f\x8b':raw=gzip.decompress(raw)
  return json.loads(raw)
 except Exception:
  try:
   values=parse_qs(raw.decode());data=values.get('data',[''])[0]
   return json.loads(base64.b64decode(data))
  except Exception:return None

def run_case(browser,blocked=False,block_sdk=False):
 context=browser.new_context(user_agent='Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36')
 context.add_init_script("Object.defineProperty(navigator, 'webdriver', {get: () => false}); Object.defineProperty(navigator, 'userAgentData', {get: () => undefined});")
 events=[];errors=[];requests=[];unknown_assets=[]
 def route_handler(route):
  req=route.request;u=urlparse(req.url)
  if u.hostname=='shrang.test':
   if u.path.startswith('/build/'):
    f=r/'public'/u.path.lstrip('/')
    if block_sdk and f.name.startswith('module-'):route.abort();return
    if f.is_file():route.fulfill(path=str(f),content_type='text/javascript' if f.suffix=='.js' else 'text/css');return
   user='' if u.path in ['/logout','/guest'] else 'synthetic-user-A'
   route.fulfill(body=html(user),content_type='text/html');return
  if 'posthog.com' in (u.hostname or ''):
   requests.append((req.method,u.path.split('/')[-1]))
   if blocked:route.abort();return
   cors={'Access-Control-Allow-Origin':'*','Access-Control-Allow-Headers':'*'}
   if req.method=='OPTIONS':route.fulfill(status=200,headers=cors);return
   if '/array/' in u.path and u.path.endswith('config.js'):
    route.fulfill(body='window._POSTHOG_REMOTE_CONFIG=window._POSTHOG_REMOTE_CONFIG||{};window._POSTHOG_REMOTE_CONFIG['+json.dumps(u.path.split('/')[2])+']={config:'+json.dumps(config)+'};',content_type='text/javascript',headers=cors);return
   if '/array/' in u.path and u.path.endswith('config'):
    route.fulfill(json=config,headers=cors);return
   if '/static/' in u.path and u.path.endswith('.js'):
    f=r/'node_modules/posthog-js/dist'/Path(u.path).name
    if f.is_file():route.fulfill(path=str(f),content_type='text/javascript',headers=cors);return
    unknown_assets.append(Path(u.path).name);route.abort();return
   data=decode(req)
   if data:
    if isinstance(data,list):events.extend(data)
    elif 'batch' in data:events.extend(data['batch'])
    else:events.append(data)
   route.fulfill(json={'status':1},headers=cors);return
  route.abort()
 context.route('**/*',route_handler)
 page=context.new_page();page.on('pageerror',lambda ex:errors.append(str(ex)))
 page.goto('https://shrang.test/create?token=PRIVATE_QUERY_SENTINEL#PRIVATE_HASH_SENTINEL')
 page.locator('#action').click();check(page.locator('#action').inner_text()=='Clicked','existing interaction works')
 page.wait_for_timeout(4000)

 if blocked:
  page.locator('#logout').click();page.wait_for_url('**/logout')
  check(page.locator('h1').inner_text()=='Shrang fixture','logout form works with analytics blocked')
  check(not errors,'blocked analytics no uncaught JS errors')
 else:
  page.locator('#safe-link').click();page.wait_for_timeout(2500)
  page.locator('#logout').click();page.wait_for_url('**/logout');page.wait_for_timeout(3500)
  # Page exit flushes final replay and pageleave buffers.
  page.goto('https://shrang.test/guest');page.wait_for_timeout(2500)
  check(not errors,'no uncaught JS errors')
  check(not unknown_assets,'recorder dependencies served from installed package')
  pvs=[x for x in events if x.get('event')=='$pageview']
  check(len(pvs)==4,'exactly one automatic pageview per document')
  check(pvs[0]['properties']['distinct_id']=='synthetic-user-A','first pageview identified before capture')
  check(pvs[-1]['properties']['distinct_id']!='synthetic-user-A','logout guest identity reset')
  check(all(x['properties'].get('platform')=='web' for x in events if 'properties' in x),'web platform on events')
  check(any(x.get('event')=='$autocapture' for x in events),'autocapture working')
  check(any(x.get('event')=='$snapshot' for x in events),'replay captured with project enabled')
  check(any(x.get('event') in ['$heatmaps_data','$$heatmap'] for x in events),'heatmaps captured')
  frames=[frame for event in events if event.get('event')=='$snapshot' for frame in event['properties']['$snapshot_data']]
  def expand(value):
   if isinstance(value,dict):return {key:expand(item) for key,item in value.items()}
   if isinstance(value,list):return [expand(item) for item in value]
   if isinstance(value,str):
    if value.startswith('\x1f\x8b'):return expand(json.loads(gzip.decompress(value.encode('latin1'))))
    try:
     binary=base64.b64decode(value,validate=True)
     if binary[:2]==b'\x1f\x8b':return expand(json.loads(gzip.decompress(binary)))
    except Exception:pass
   return value
  decoded=expand(events)
  frames=[frame for event in decoded if event.get('event')=='$snapshot' for frame in event['properties']['$snapshot_data']]
  check(any(frame.get('type')==2 and isinstance(frame.get('data'),dict) for frame in frames),'decoded full DOM snapshots inspected')
  serialized=json.dumps(decoded)
  check('PRIVATE_' not in serialized,'sensitive fixture sentinels absent from analytics payloads')
  check('4111111111111111' not in serialized,'card input masked')
 context.close()
 return {'blocked':blocked,'events':len(events),'event_types':sorted(set(x.get('event','unknown') for x in events)),'requests':len(requests),'uncaught_errors':len(errors)}
with sync_playwright() as p:
 browser=p.chromium.launch(headless=True,args=['--no-sandbox'])
 result={'available':run_case(browser),'unavailable':run_case(browser,True),'sdk_unavailable':run_case(browser,True,True),'checks':checks,'network':'all mocked; no real event sent'}
 browser.close()
print(json.dumps(result))
