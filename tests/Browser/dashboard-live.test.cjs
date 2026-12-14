const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { runInNewContext } = require('node:vm');
const source = readFileSync(require('node:path').resolve(__dirname, '../../public/js/dashboard-live.js'), 'utf8');
const settle = () => new Promise(resolve => setImmediate(resolve));

function setup(hidden = false, includeReadiness = false) {
    const streams = [], windowEvents = {}, documentEvents = {}, updates = [];
    const readiness = { nodes: 'original counts', replaceChildren(nodes) { this.nodes = nodes; } };
    const template = { content: 'updated counts', remove() { this.removed = true; } };
    const live = {
        dataset: { streamUrl: '/dashboard/stream', liveUrl: '/dashboard/live', version: 'original' },
        querySelectorAll: () => [],
        querySelector: () => includeReadiness ? template : null,
    };
    let modalOpen = false, fetches = 0;
    const document = {
        hidden, getElementById: id => id === 'dashboardLive' ? live : readiness, querySelector: () => modalOpen,
        addEventListener: (name, callback) => { documentEvents[name] = callback; },
        dispatchEvent: event => updates.push(event.type),
    };
    class EventSource {
        constructor(url) { this.url = url; streams.push(this); }
        addEventListener(name, callback) { this.onUpdate = callback; }
        close() { this.closed = true; }
    }
    runInNewContext(source, {
        document, EventSource, URL, AbortSignal, Event, CustomEvent: Event, clearTimeout, setTimeout, clearInterval,
        window: { EventSource, location: { origin: 'http://localhost' }, dispatchEvent() {}, addEventListener(name, callback) { windowEvents[name] = callback; } },
        $: () => ({ on(name, callback) { documentEvents[name] = callback; } }),
        fetch: async () => { fetches++; return { ok: true, text: async () => 'updated' }; },
    });
    return { document, live, readiness, template, streams, updates, windowEvents, documentEvents, get fetches() { return fetches; }, setModal(value) { modalOpen = value; } };
}

test('dashboard only fetches on a new event and resumes with its last version', async () => {
    const page = setup(true);
    assert.equal(page.streams.length, 0);
    page.document.hidden = false;
    page.documentEvents.visibilitychange();
    assert.equal(page.streams.length, 1);
    assert.equal(page.fetches, 0);

    page.streams[0].onUpdate({ lastEventId: 'next' });
    await settle();
    page.streams[0].onUpdate({ lastEventId: 'next' });
    assert.equal(page.fetches, 1);
    assert.equal(page.live.innerHTML, 'updated');
    assert.deepEqual(page.updates, ['henkaten:dashboard-updated']);

    page.document.hidden = true;
    page.documentEvents.visibilitychange();
    assert.equal(page.streams[0].closed, true);
    page.document.hidden = false;
    page.documentEvents.visibilitychange();
    assert.equal(page.streams[1].url.searchParams.get('last'), 'next');
    page.windowEvents.pagehide();
    page.windowEvents.pageshow({ persisted: true });
    assert.equal(page.streams[1].closed, true);
    assert.equal(page.streams[2].url.searchParams.get('last'), 'next');
    assert.equal(page.fetches, 1);
});

test('dashboard waits for the modal to close before applying an event', async () => {
    const page = setup();
    page.setModal(true);
    page.streams[0].onUpdate({ lastEventId: 'next' });
    assert.equal(page.fetches, 0);
    page.setModal(false);
    page.documentEvents['hidden.bs.modal']();
    await settle();
    assert.equal(page.fetches, 1);
});

test('an SSE update refreshes the staffing counts from the same response', async () => {
    const page = setup(false, true);
    assert.equal(page.readiness.nodes, 'original counts');
    page.streams[0].onUpdate({ lastEventId: 'planning-moved' });
    await settle();
    assert.equal(page.fetches, 1);
    assert.equal(page.live.innerHTML, 'updated');
    assert.equal(page.readiness.nodes, 'updated counts');
    assert.equal(page.template.removed, true);
});
