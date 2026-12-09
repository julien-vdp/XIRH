const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const assert = require('node:assert/strict');
const source = fs.readFileSync(path.join(__dirname, process.argv.includes('--built') ? '../amd/build/attempt.min.js' : '../amd/src/attempt.js'), 'utf8');
async function drain() { for (let i=0;i<50;i++) { await Promise.resolve(); } }
function fixture(monitored = true) {
    const formEvents = {}, events = {}, timers = new Map(), requests = [], fields = new Map();
    let serial = 0, submissions = 0, confirmation = true, flushCalls = 0, release;
    let flushPromise = Promise.resolve();
    fields.set('q1:1_:sequencecheck', {value:'1'}); fields.set('q1:1_choice', {value:'0'});
    const form = {dataset:{},elements:{namedItem:n=>fields.get(n)},
        addEventListener:(name,fn)=>{(formEvents[name] ||= []).push(fn);},
        requestSubmit() { const e={defaultPrevented:false,preventDefault(){this.defaultPrevented=true;}};
            for(const fn of formEvents.submit||[]) { fn(e); } if(!e.defaultPrevented) { submissions++; } return e; }};
    class Data extends Map { constructor() {super([...fields].map(([k,v])=>[k,v.value]));} }
    const status={textContent:''};
    const window={clearTimeout:id=>timers.delete(id),setTimeout:(fn)=>{timers.set(++serial,fn);return serial;},
        setInterval:()=>{},addEventListener:(name,fn)=>{(events[name] ||= []).push(fn);},
        confirm:()=>confirmation,location:{reload(){}},
        fetch:(url,request)=>new Promise((resolve,reject)=>requests.push({url,request,resolve,reject}))};
    const sandbox={window,FormData:Data,M:{cfg:{wwwroot:'http://moodle.test'},
        local_xirhexpressStrings:{saving:'saving',saved:'saved',failed:'failed',pending:'pending',confirm:'confirm'}},
        document:{getElementById:id=>id==='xe-answer-form'?form:status},
        define:(...args)=>{sandbox.module=args.at(-1)({init:()=>({flush:()=>{flushCalls++;return flushPromise;}})});}};
    vm.runInNewContext(source,sandbox); sandbox.module.init(7,monitored);
    return {form,status,requests,fields,
        emit(name,e={}) {for(const fn of events[name]||[]) {fn(e);}return e;},
        change(value) {fields.get('q1:1_choice').value=value;for(const fn of formEvents.input||[]) {fn();}},
        async tick() {const pending=[...timers.values()];timers.clear();for(const fn of pending){fn();}await drain();},
        async acknowledge(i,sequence='2') {requests[i].resolve({ok:true,json:async()=>({ok:true,state:'inprogress',sequences:{'q1:1_:sequencecheck':sequence}})});await drain();},
        blockFlush() {flushPromise=new Promise(r=>{release=r;});},releaseFlush(){release();},
        cancelConfirmation(){confirmation=false;},submissions:()=>submissions,flushCalls:()=>flushCalls};
}
(async()=>{
    let n=0,t=fixture();t.change('1');await t.tick();assert.equal(t.requests.length,1);
    await t.acknowledge(0);assert.equal(t.fields.get('q1:1_:sequencecheck').value,'2');assert.equal(t.status.textContent,'saved');n++;

    t=fixture();t.change('1');await t.tick();t.change('2');await t.acknowledge(0);assert.equal(t.status.textContent,'pending');
    await t.tick();assert.equal(t.requests[1].request.body.get('q1:1_choice'),'2');
    assert.equal(t.requests[1].request.body.get('q1:1_:sequencecheck'),'2');n++;

    t=fixture();t.change('1');await t.tick();t.requests[0].reject(new Error('offline'));await drain();assert.equal(t.status.textContent,'failed');
    let prevented=false;t.emit('beforeunload',{preventDefault(){prevented=true;}});assert(prevented);
    t.emit('online');await drain();assert.equal(t.requests.length,2);await t.acknowledge(1);assert.equal(t.status.textContent,'saved');n++;

    t=fixture();t.blockFlush();t.change('1');await t.tick();t.form.requestSubmit();await drain();assert.equal(t.submissions(),0);
    await t.acknowledge(0);assert.equal(t.flushCalls(),1);assert.equal(t.submissions(),0);t.releaseFlush();await drain();assert.equal(t.submissions(),0);await t.tick();assert.equal(t.submissions(),1);n++;

    t=fixture();t.cancelConfirmation();t.form.requestSubmit();await drain();assert.equal(t.submissions(),0);assert.equal(t.flushCalls(),0);n++;

    t=fixture();t.change('1');await t.tick();t.requests[0].resolve({ok:true,json:async()=>({error:'not owner'})});await drain();assert.equal(t.status.textContent,'failed');n++;

    t=fixture(false);t.form.requestSubmit();await drain();assert.equal(t.flushCalls(),0);assert.equal(t.submissions(),0);await t.tick();assert.equal(t.submissions(),1);n++;
    console.log('PASS: '+n+' public form scenarios (actual AMD source, simulated DOM/network).');
})().catch(error=>{console.error(error);process.exitCode=1;});
