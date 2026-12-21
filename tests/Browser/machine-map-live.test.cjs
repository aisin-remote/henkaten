const {test} = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const vm = require('node:vm');
const source = readFileSync(require('node:path').resolve(__dirname,'../../public/js/machine-map-live.js'),'utf8');

function setup({trial=false,eventSource=true}={}) {
    const documentEvents = {}, windowEvents = {}, intervals = new Map(), streams = [];
    const sync = {textContent:''};
    let timer = 0, fetches = 0, broken = false;
    const layer = {replaceChildren(){},setAttribute(){}};
    const svg = {querySelector:()=>layer,append(){}};
    const map = {dataset:{trial:trial?'1':'0',stateUrl:'/line/test/machines/map',streamUrl:'/dashboard/stream/test',version:'initial'},
        querySelector:selector=>selector==='.machine-map-layer'?layer:svg,querySelectorAll:()=>[]};
    const motion = {addEventListener(){}};
    const document = {hidden:false,querySelector(){},createElement(){throw new Error('Unexpected marker in this fixture');},
        getElementById:id=>({lineMachineMap:map,machineMapInitial:{textContent:'[]'},machineMapMotion:motion,machineMapSync:sync})[id],
        addEventListener:(name,callback)=>{documentEvents[name]=callback;}};
    class EventSource {
        constructor(url){this.url=String(url);this.listeners={};this.closed=false;streams.push(this);}
        addEventListener(name,callback){this.listeners[name]=callback;}
        close(){this.closed=true;}
    }
    const window = {EventSource:eventSource?EventSource:undefined,addEventListener:(name,callback)=>{windowEvents[name]=callback;}};
    const context = {window,document,EventSource,URL,location:{origin:'http://localhost'},
        // Only track network polling, not the local elapsed-time labels.
        setInterval:callback=>{const id=++timer;if(callback.name!=='labelMesin') intervals.set(id,callback);return id;},clearInterval:id=>intervals.delete(id),
        fetch:async()=>{fetches++;return {ok:true,redirected:false,json:async()=>broken?{}:{machines:[]}};}};
    vm.runInNewContext(source,context);
    return {document,documentEvents,windowEvents,streams,intervals,map,sync,get fetches(){return fetches;},breakResponse(){broken=true;}};
}

test('live map pauses network work in hidden tabs and resumes after browser back', async () => {
    const page = setup();
    assert.equal(page.streams.length,1);
    assert.equal(page.intervals.size,1);
    page.streams[0].listeners.DashboardUpdated({lastEventId:'next'});
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(page.fetches,1);
    page.document.hidden=true; page.documentEvents.visibilitychange();
    assert.equal(page.streams[0].closed,true);
    assert.equal(page.intervals.size,0);
    page.document.hidden=false; page.documentEvents.visibilitychange();
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(page.streams.length,2);
    assert.equal(new URL(page.streams[1].url).searchParams.get('last'),'next');
    assert.equal(page.intervals.size,1);
    page.windowEvents.pagehide();
    assert.equal(page.streams[1].closed,true);
    assert.equal(page.intervals.size,0);
    page.windowEvents.pageshow({persisted:true});
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(page.streams.length,3);
    assert.equal(page.intervals.size,1);
    page.windowEvents.pageshow({persisted:true});
    assert.equal(page.streams.length,3);
    assert.equal(page.intervals.size,1);
});

test('trial makes no production requests and polling works without EventSource', async () => {
    const trial = setup({trial:true});
    assert.equal(trial.streams.length,0); assert.equal(trial.intervals.size,0); assert.equal(trial.fetches,0);
    const fallback = setup({eventSource:false});
    assert.equal(fallback.streams.length,0); assert.equal(fallback.intervals.size,1);
    await [...fallback.intervals.values()][0]();
    assert.equal(fallback.fetches,1);
    fallback.breakResponse();
    await [...fallback.intervals.values()][0]();
    assert.match(fallback.sync.textContent,/belum dapat dimuat/);
});
