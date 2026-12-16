// Deterministic regression tests of the actual AMD monitor. No real browser or network.
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const source = fs.readFileSync(path.join(__dirname, process.argv.includes('--built') ?
    '../amd/build/monitor.min.js' : '../amd/src/monitor.js'), 'utf8');
async function flush() { for (let i = 0; i < 40; i++) { await Promise.resolve(); } }
class Element {
    constructor(tag) {
        this.tagName = tag; this.listeners = {}; this.children = []; this.attributes = {}; this.open = false;
        this.classList = {toggle() {}, add() {}, remove() {}};
    }
    append(...children) { this.children.push(...children); }
    prepend(...children) { this.children.unshift(...children); }
    setAttribute(k, v) { this.attributes[k] = v; }
    addEventListener(name, fn) { (this.listeners[name] ||= []).push(fn); }
    showModal() { this.open = true; }
    close() { this.open = false; }
    closest() { return null; }
    emit(name, event = {}) { (this.listeners[name] || []).forEach(fn => fn(event)); }
}
function create(options = {}) {
    const events = {}, calls = [], beacons = [], server = new Map(), storage = options.storage || new Map();
    let storageReads = 0, storageWrites = 0;
    const timers = new Map(); let seq = 0, network = true, loseAcknowledgement = false;
    let focused = true, visible = 'visible', full = false;
    const document = new Element('document'); document.body = new Element('body');
    document.documentElement = {lang: 'fr', requestFullscreen() {
        if (options.fullscreenDenied) { return Promise.reject(new Error('Denied')); }
        full = true; document.emit('fullscreenchange'); return Promise.resolve();
    }};
    Object.defineProperties(document, {visibilityState: {get: () => visible}, fullscreenElement: {get: () => full ? {} : null}});
    document.hasFocus = () => focused; document.querySelector = () => null;
    document.createElement = tag => new Element(tag);
    const window = {crypto, location: {href: 'http://moodle.test/mod/quiz/attempt.php?attempt=7',
        origin: 'http://moodle.test', assign() {}},
        addEventListener(name, fn) { (events[name] ||= []).push(fn); },
        setTimeout(fn) { timers.set(++seq, fn); return seq; },
        setInterval(fn) { timers.set(++seq, fn); return seq; }};
    const strings = Object.fromEntries(['gateTitle','gateText','start','resume','warningTitle','warningText',
        'statusActive','statusOffline','statusPending','policy','fullscreenUnavailable','syncRequired','technicalError',
        'noPenalty','close','statusSending'].map(key => [key, key]));
    Object.assign(strings, {counter: 'Sorties {count}', totalPenalty: '−{points}',
        deductionNotice: '{count}: −{points}; total {total}', mode: 'SIMULATION', simulateLoss: 'Trigger alert',
        withoutFullscreen: 'Try without fullscreen'});
    const ajax = {call(requests) { return requests.map(({args}) => {
        calls.push(args);
        if (!network) { return Promise.reject(new Error('Offline')); }
        if (['lost', 'returned'].includes(args.action) && !server.has(args.eventuuid)) {
            const ordinal = server.size + 1;
            server.set(args.eventuuid, {ordinal, penalty: ordinal === 1 ? 0 : ordinal === 2 ? 2 : 3});
        }
        const event = server.get(args.eventuuid);
        const response = {accepted: true, incidentcount: server.size,
            penalty: [...server.values()].reduce((sum, e) => sum + e.penalty, 0),
            eventordinal: event?.ordinal || 0, eventpenalty: event?.penalty || 0};
        if (loseAcknowledgement && args.action === 'lost') {
            loseAcknowledgement = false; return Promise.reject(new Error('Lost acknowledgement'));
        }
        return Promise.resolve(response);
    }); }};
    const collectorCalls = [];
    window.fetch = async (url, request) => {
        collectorCalls.push({url, request});
        const data = await ajax.call([{args: JSON.parse(request.body).payload}])[0];
        return {ok: true, json: async () => data};
    };
    let module;
    const sandbox = {window, document, navigator: {onLine: true, ...options.device, sendBeacon(...args) { beacons.push(args); return true; }},
        localStorage: {getItem: k => { storageReads++; return storage.get(k); },
            setItem: (k, v) => { storageWrites++; storage.set(k, v); }},
        HTMLInputElement: Element, Blob, URL, Intl, Date,
        M: {cfg: {wwwroot: 'http://moodle.test', sesskey: 'test'}},
        clearTimeout: id => timers.delete(id), define: (...args) => { module = args.at(-1)(ajax); }};
    vm.runInNewContext(source, sandbox);
    const monitor = module.init({attemptId: 7, cmId: 9, rates: options.rates || [0,2,3], gradeMax: 20,
        collectorUrl: options.collector, queueScope: options.queueScope,
        simulation: options.simulation === true, withoutFullscreenUrl: 'http://moodle.test/simulation.php?cmid=9&fullscreen=0',
        requireFullscreen: options.fullscreen !== false, penaltiesEnabled: options.penalties !== false,
        gracePeriodMs: options.grace || 0, heartbeatMs: 10000, strings});
    const dialogs = document.body.children.filter(el => el.tagName === 'dialog');
    const button = dialog => dialog.children[0].children.find(el => el.tagName === 'button');
    return {monitor, calls, collectorCalls, beacons, server, dialogs, document, storage, timers,
        storageActivity: () => ({reads: storageReads, writes: storageWrites}),
        async trigger() { document.body.children[0].children.find(el => el.tagName === 'button').emit('click'); await flush(); },
        async start() { button(dialogs[0]).emit('click'); await flush(); },
        async resume() { button(dialogs[1]).emit('click'); await flush(); },
        emit(name, event = {}) { (events[name] || []).forEach(fn => fn(event)); },
        focus(value) { focused = value; this.emit(value ? 'focus' : 'blur'); },
        visibility(value) { visible = value; document.emit('visibilitychange'); },
        fullscreen(value) { full = value; document.emit('fullscreenchange'); },
        network(value) { network = value; sandbox.navigator.onLine = value; this.emit(value ? 'online' : 'offline'); },
        dropAck() { loseAcknowledgement = true; }};
}
(async function() {
    let tests = 0;
    let t = create(); assert(t.dialogs[0].open); assert(!t.monitor.getState().active); tests++;
    await t.start(); assert(t.monitor.getState().active); assert(!t.dialogs[0].open); tests++;
    t.focus(false); t.visibility('hidden'); t.fullscreen(false); await flush();
    assert.equal(t.server.size, 1); assert.equal(t.monitor.getState().penalty, 0); tests++;
    t.visibility('visible'); t.focus(true); await t.resume();
    t.focus(false); await flush(); assert.equal(t.monitor.getState().penalty, 2); tests++;
    t.focus(true); await t.resume(); t.focus(false); await flush(); assert.equal(t.monitor.getState().penalty, 5); tests++;
    t = create(); await t.start(); t.network(false); t.focus(false); t.focus(true); await flush();
    assert.equal(t.monitor.getState().pending, 2); t.network(true); await flush();
    assert.equal(t.monitor.getState().pending, 0); assert.equal(t.server.size, 1); tests++;
    t = create(); await t.start(); t.dropAck(); t.focus(false); await flush();
    assert.equal(t.server.size, 1); assert.equal(t.monitor.getState().pending, 1);
    await t.monitor.flush(); assert.equal(t.server.size, 1); assert.equal(t.monitor.getState().pending, 0); tests++;
    t = create({fullscreenDenied: true}); await t.start(); assert(!t.monitor.getState().active);
    assert(t.dialogs[0].open); assert.equal(t.server.size, 0); tests++;
    for (const device of [
        {userAgent: 'iPhone', platform: 'iPhone', maxTouchPoints: 5},
        {userAgent: 'Macintosh', platform: 'MacIntel', maxTouchPoints: 5},
    ]) {
        t = create({device, fullscreenDenied: true, collector: '/local/xirhexpress/signal.php'});
        await t.start();
        assert(t.monitor.getState().active); assert(!t.dialogs[0].open);
        t.fullscreen(false); await flush(); assert.equal(t.server.size, 0);
        t.visibility('hidden'); await flush(); assert.equal(t.server.size, 1);
        assert.equal(t.calls.at(-1).reason, 'visibility_hidden');
        t.visibility('visible'); await t.resume(); assert(!t.dialogs[1].open); tests++;
    }
    t = create({grace: 1000}); await t.start(); t.focus(false); t.focus(true); await flush();
    assert.equal(t.server.size, 0); tests++;
    t = create(); await t.start();
    const input = new Element('input'); input.type = 'file'; t.document.emit('pointerdown', {target: input});
    t.focus(false); t.focus(true); await flush(); assert.equal(t.server.size, 0); tests++;
    t = create(); await t.start();
    const link = {href: 'http://moodle.test/mod/quiz/summary.php?attempt=7', target: ''};
    t.document.emit('click', {target: {closest: () => link}}); t.emit('pagehide'); await flush();
    assert.equal(t.server.size, 0); tests++;
    t = create(); await t.start(); t.emit('pagehide'); await flush();
    assert.equal(t.server.size, 1); tests++;

    // A rehearsal reuses the monitor but cannot read, send or overwrite a real attempt's queued events.
    const pendingReal = new Map([['xirh-examfocus-v2-7', JSON.stringify([{id: 'real', payload: {action: 'lost'}}])]]);
    t = create({simulation: true, storage: pendingReal}); await t.start();
    t.focus(false); t.visibility('hidden'); t.fullscreen(false); await flush();
    assert.equal(t.monitor.getState().count, 1); assert.equal(t.monitor.getState().penalty, 0);
    t.visibility('visible'); t.focus(true); await t.resume();
    t.focus(false); t.focus(true); await t.resume();
    t.focus(false); t.focus(true); await t.resume();
    assert.equal(t.monitor.getState().count, 3); assert.equal(t.monitor.getState().penalty, 5);
    assert.equal(t.monitor.getState().pending, 0); t.emit('pagehide'); await flush();
    assert.equal(t.calls.length, 0); assert.equal(t.beacons.length, 0);
    assert.deepEqual(t.storageActivity(), {reads: 0, writes: 0});
    assert.equal(JSON.parse(pendingReal.get('xirh-examfocus-v2-7'))[0].id, 'real'); tests++;

    t = create({simulation: true, rates: [1,4,6], fullscreen: false, fullscreenDenied: true});
    await t.start(); assert(t.monitor.getState().active);
    for (let index = 0; index < 4; index++) { await t.trigger(); await t.resume(); }
    assert.equal(t.monitor.getState().count, 4); assert.equal(t.monitor.getState().penalty, 17);
    assert.equal(t.calls.length, 0); assert.equal(t.dialogs[1].open, false); tests++;

    t = create({simulation: true, penalties: false}); await t.start();
    for (let index = 0; index < 3; index++) { await t.trigger(); assert(t.dialogs[1].open); await t.resume(); }
    assert.equal(t.monitor.getState().count, 3); assert.equal(t.monitor.getState().penalty, 0); tests++;

    t = create({simulation: true, fullscreenDenied: true}); await t.start();
    assert(!t.monitor.getState().active); assert(t.dialogs[0].open); assert.equal(t.calls.length, 0);
    assert(t.dialogs[0].children[0].children.some(el => el.tagName === 'a' && el.href.includes('fullscreen=0'))); tests++;

    t = create({simulation: true, grace: 3000, fullscreen: false}); await t.start(); await t.trigger();
    assert.equal(t.monitor.getState().count, 1); assert(t.dialogs[1].open); assert.equal(t.calls.length, 0); tests++;
    t = create({collector: 'http://moodle.test/local/xirhexpress/signal.php', queueScope: 'express-test-'});
    await t.start(); t.focus(false); await flush(); t.focus(true); await t.resume();
    assert.equal(t.monitor.getState().count, 1);
    assert(t.collectorCalls.every(c => c.url.endsWith('/local/xirhexpress/signal.php')));
    assert.equal(JSON.parse(t.collectorCalls[0].request.body).sesskey, 'test');
    assert([...t.storage.keys()].some(k => k.startsWith('xirh-examfocus-v2-express-test-'))); tests++;

    assert.throws(() => create({collector: 'https://other.example/local/xirhexpress/signal.php'}), /Invalid public assessment collector/); tests++;
    assert.throws(() => create({collector: 'http://moodle.test/unrelated.php'}), /Invalid public assessment collector/); tests++;

    t = create({collector: 'http://moodle.test/local/xirhexpress/signal.php'}); await t.start();
    t.network(false); t.focus(false); await flush(); t.emit('pagehide'); await flush();
    assert(t.beacons.length > 0);
    assert(t.beacons.every(b => b[0].endsWith('/local/xirhexpress/signal.php'))); tests++;
    console.log('PASS: ' + tests + ' browser monitor scenarios (actual AMD source, simulated DOM/network).');
})().catch(error => { console.error(error); process.exitCode = 1; });
