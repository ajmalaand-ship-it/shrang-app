import test from 'node:test';
import assert from 'node:assert/strict';
import { safeUrl, scrub, analyticsOptions } from '../../resources/js/analytics.js';

const base = 'https://shrang.example';

test('auth URLs, query secrets and fragments are removed while campaign attribution stays useful', () => {
    const url = safeUrl('/reset-password/secret-reset?email=private&token=secret&utm_source=newsletter#secret', base);
    assert.equal(url, base + '/reset-password/[redacted]?utm_source=newsletter');
    assert.equal(safeUrl('/email/verify/user-id/secret-hash?signature=secret', base), base + '/email/verify/[redacted]');
    assert.equal(safeUrl('https://name:password@site.test/a?client_secret=secret', base), 'https://site.test/a');
    assert.equal(safeUrl('javascript:secret', base), '[redacted]');
});

test('nested sensitive properties and URL-valued attributes are removed', () => {
    const clean = scrub({password:'secret', api_key:'secret', nested:{client_secret:'secret', safe:'button'}, href:'/login?token=secret', $pathname:'/reset-password/secret'}, '', base);
    assert.deepEqual(clean, {nested:{safe:'button'}, href:base+'/login', $pathname:'/reset-password/[redacted]'});
});

test('every event has web context, sanitized URLs and the required public ingestion token', () => {
    const options = analyticsOptions({host:base, base, onLoaded:()=>{}});
    const event = options.before_send({event:'$pageview',properties:{token:'public-project-token', $current_url:base+'/?auth=secret', secret:'private'}});
    assert.equal(event.properties.token,'public-project-token');
    assert.equal(event.properties.platform,'web');
    assert.equal(event.properties.$current_url,base+'/');
    assert.equal(event.properties.secret,undefined);
    assert.equal(options.capture_heatmaps,true);
    assert.equal(options.disable_session_recording,true);
    assert.equal(options.persistence,'memory');
    assert.equal(options.disable_persistence,true);
    assert.equal(event.properties.$geoip_disable,true);
    assert.equal(options.session_recording.maskAllInputs,true);
    assert.equal(options.session_recording.recordBody,false);
    assert.equal(options.session_recording.recordHeaders,false);
});

test('identified user switches reset before identification and pageview', () => {
    const calls=[];
    const client={get_property:()=> 'user-A',reset:()=>calls.push('reset'),register:()=>calls.push('platform'),identify:id=>calls.push(id)};
    analyticsOptions({host:base,userId:'user-B',base,onLoaded:()=>calls.push('ready')}).loaded(client);
    assert.deepEqual(calls,['reset','platform','user-B','ready']);
});

test('return to a guest page clears a persisted identity without identifying the guest', () => {
    const calls=[];
    const client={get_property:()=> 'user-A',reset:()=>calls.push('reset'),register:()=>calls.push('platform'),identify:()=>calls.push('identify')};
    analyticsOptions({host:base,userId:null,base,onLoaded:()=>{}}).loaded(client);
    assert.deepEqual(calls,['reset','platform']);
});

async function fixture(loadSdk, userId='user-A') {
    const {startAnalytics}=await import('../../resources/js/analytics.js?case='+Math.random());
    const listeners={};
    const doc={querySelector:()=>({content:userId}), addEventListener:(name,fn)=>listeners[name]=fn};
    const win={location:{origin:base}};
    return {start:()=>startAnalytics({token:'public-project-token',host:base,document:doc,window:win,loadSdk}),listeners};
}

test('initializes once even when the entrypoint is called twice', async () => {
    let imports=0,initializations=0;
    const f=await fixture(async()=>{imports++;return {default:{init:()=>initializations++}};});
    await Promise.all([f.start(),f.start()]);
    assert.equal(imports,1);assert.equal(initializations,1);
});

test('logout resets identity without blocking the existing form, including SDK failure', async () => {
    let resets=0;
    const f=await fixture(async()=>({default:{init:(token,options)=>options.loaded({get_property:()=>null,register:()=>{},identify:()=>{},reset:()=>{resets++;throw Error('storage unavailable');}})}}));
    await f.start();
    assert.doesNotThrow(()=>f.listeners.submit({target:{tagName:'FORM',action:base+'/logout'},preventDefault:()=>assert.fail('Must not block logout')}));
    assert.equal(resets,1);
});

test('unavailable SDK cannot reject into application code', async () => {
    const f=await fixture(async()=>{throw Error('network blocked');});
    await assert.doesNotReject(f.start());
});

test('logout while SDK is loading prevents late identification', async () => {
    let release,initialized=false;
    const f=await fixture(()=>new Promise(resolve=>release=resolve));
    const pending=f.start();
    await Promise.resolve();
    f.listeners.submit({target:{tagName:'FORM',action:base+'/logout'}});
    release({default:{init:()=>initialized=true}});
    await pending;
    assert.equal(initialized,false);
});


test('top-level person properties and serialized autocapture links are sanitized', () => {
    const options=analyticsOptions({host:base,base,currentUrl:base+'/?token=secret',onLoaded:()=>{}});
    const result=options.before_send({event:'$identify',$set:{$initial_current_url:base+'/?token=secret'},properties:{token:'public', $elements_chain:'a:href="/next?token=secret";button'}});
    assert.equal(result.$set.$initial_current_url,base+'/');
    assert.equal(result.properties.$elements_chain,'a:href="'+base+'/next";button');
    assert.deepEqual(options.custom_personal_data_properties,['token']);
});


test('event timestamps retain their SDK Date value', () => {
    const timestamp=new Date('2026-09-15T00:00:00Z');
    const options=analyticsOptions({host:base,base,onLoaded:()=>{}});
    assert.equal(options.before_send({event:'$pageview',timestamp,properties:{token:'public'}}).timestamp,timestamp);
});
