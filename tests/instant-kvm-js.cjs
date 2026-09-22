// Synthetic DOM and responses only: no provider script/network execution.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const code = fs.readFileSync(__dirname + '/../templates/js/instant-kvm.js', 'utf8');
let assertions = 0;
async function run(url, responseOk = true) {
    let submit, requests = 0;
    const button = {disabled: false};
    const status = {};
    const state = {hidden: false};
    const scripts = [];
    const form = {dataset: {origins: '["https://kvmproxy-ny1.reliablesite.net"]'}, querySelector: () => button, addEventListener: (_, fn) => { submit = fn; }};
    const context = {URL, Error, TypeError, FormData: class {}, window: {location: {href: 'https://billing.example/modules/addons/rspanel/instant-kvm.php?mode=client&id=1'}}, document: {
        getElementById: id => id === 'console-launch' ? form : id === 'console-state' ? state : status,
        createElement: () => ({dataset: {}}), body: {appendChild: el => scripts.push(el)}
    }, fetch: async (path, options) => {
        requests++;
        assert.equal(options.method, 'POST'); assert.equal(options.cache, 'no-store'); assert.equal(options.referrerPolicy, 'no-referrer'); assertions += 3;
        return {ok: responseOk, headers: {get: () => 'application/json'}, json: async () => ({JavascriptUrl: url, error: 'Synthetic failure'})};
    }};
    vm.runInNewContext(code, context);
    assert.equal(requests, 1, 'opening the page automatically sends one POST'); assertions++;
    await submit({preventDefault() {}}); // A duplicate action while pending must not launch again.
    await new Promise(resolve => setImmediate(resolve));
    return {button, status, state, scripts, submit, requests: () => requests};
}
(async () => {
    const url = 'https://kvmproxy-ny1.reliablesite.net/embed/v1/kvm.js?token=SYNTHETIC%2B&x=1';
    const good = await run(url);
    assert.equal(good.scripts[0].src, url);
    assert.equal(good.scripts[0].dataset.target, 'instant-kvm');
    assert.equal(good.scripts[0].referrerPolicy, 'no-referrer');
    await good.submit({preventDefault() {}});
    assert.equal(good.requests(), 1);
    assert.equal(good.button.hidden, true);
    good.scripts[0].onload();
    assert.equal(good.state.hidden, true, 'loaded provider owns the full viewport');
    good.scripts[0].onerror();
    assert.equal(good.state.hidden, false); assertions += 3;
    assert.match(good.status.textContent, /Close this tab/);
    assert.equal(good.button.disabled, true); assertions += 6;
    for (const bad of ['http://kvmproxy-ny1.reliablesite.net/a', 'https://kvmproxy-ny1.reliablesite.net.evil/a', 'https://user@kvmproxy-ny1.reliablesite.net/a']) {
        const result = await run(bad);
        assert.equal(result.scripts.length, 0); assert.equal(result.button.disabled, false); assertions += 2;
    }
    const failure = await run('', false);
    assert.equal(failure.scripts.length, 0); assert.equal(failure.requests(), 1); assert.equal(failure.button.disabled, false); assertions += 3;
    assert.equal(failure.button.hidden, false); assertions++;
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(failure.requests(), 1, 'no automatic retries'); assertions++;
    await failure.submit({preventDefault() {}});
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(failure.requests(), 2, 'explicit retry only'); assertions++;
    console.log(`PASS ${assertions} JavaScript assertions (synthetic)`);
})().catch(error => { console.error(error); process.exitCode = 1; });
