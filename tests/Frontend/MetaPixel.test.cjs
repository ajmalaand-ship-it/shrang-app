// Execute only the rendered measurement script, with no network or checkout.
const assert = require('node:assert/strict');
const vm = require('node:vm');
const script = require('node:fs').readFileSync(0, 'utf8');
if (process.argv[2] === 'signup') {
    const counts = JSON.parse(script).map(source => {
        const window = {addEventListener() {}};
        const document = {
            head: {appendChild() {}}, createElement: () => ({}),
            addEventListener() {}, getElementById: () => ({}),
        };
        vm.runInNewContext(source, {window, document, location: {protocol: 'https:', search: ''}, URLSearchParams});
        return [
            window.dataLayer.filter(c => c[0] === 'event' && c[1] === 'sign_up').length,
            window.dataLayer.filter(c => c[0] === 'event' && c[1] === 'conversion' && c[2].send_to === 'signup-fixture').length,
            window.fbq.queue.filter(c => c[0] === 'track' && c[1] === 'CompleteRegistration').length,
        ];
    });
    assert.deepEqual(counts, [[1,1,1], [0,0,0], [0,0,0], [0,0,0]]);
    process.exit(0);
}

function page(choice, events = [], internal = false) {
    const tags = [];
    const handlers = [];
    const document = {
        head: { appendChild: tag => tags.push(tag.src) },
        createElement: () => ({}),
        addEventListener: (name, handler) => { if (name === 'click') handlers.push(handler); },
        getElementById: () => ({}),
    };
    const window = {addEventListener() {}};
    const location = {protocol: 'https:', search: '', reload() {}};
    const source = script.slice(0, script.lastIndexOf('})(window, document,'))
        + '})(window, document, consent, events, config);';
    vm.runInNewContext(source, {document, window, location, URLSearchParams,
        consent: {default: 'denied', choice}, events, config: {internal}});
    return {
        tags,
        calls: () => JSON.parse(JSON.stringify((window.fbq?.queue ?? []).map(args => Array.from(args)))),
        choose: measurementChoice => handlers.at(-1)({target: {closest: () => ({dataset: {measurementChoice}})}}),
    };
}

const denied = page('denied');
assert.equal(denied.tags.length, 0);
assert.equal(page('granted', [], true).tags.length, 0);
denied.choose('granted');
denied.choose('granted');
assert.equal(denied.tags.filter(url => url.endsWith('/fbevents.js')).length, 1);
assert.deepEqual(denied.calls().filter(c => c[0] === 'track'), [['track', 'PageView']]);
denied.choose('denied');
assert.deepEqual(denied.calls().at(-1), ['consent', 'revoke']);

const member = page('granted', [
    {event: 'sign_up'},
    {event: 'purchase', value: 5.25, currency: 'USD', transaction_id: 'example-order'},
]);
assert.deepEqual(member.calls().filter(c => c[0] === 'track'), [
    ['track', 'PageView'],
    ['track', 'CompleteRegistration'],
    ['track', 'Purchase', {value: 5.25, currency: 'USD'}, {eventID: 'example-order'}],
]);
assert.deepEqual(page('granted').calls().filter(c => c[0] === 'track'), [['track', 'PageView']]);
