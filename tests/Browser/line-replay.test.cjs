const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { runInNewContext } = require('node:vm');

const script = readFileSync(resolve(__dirname, '../../public/js/line-replay.js'), 'utf8');
const settle = () => new Promise(resolve => setImmediate(resolve));
const local = time => `2026-12-14T${time}+07:00`;
const state = (at, nama) => ({
    at, ada_riwayat: true, status: { man: 'off', machine: 'stop' },
    operator: nama ? [{ pos: '1', nama }] : [],
});
const bounds = (start = local('06:00:00'), end = local('09:00:00')) => ({
    start, end, shift: 'Shift 1', previous_available: true,
    sekarang: local('09:00:00'), events_truncated: false, events: [],
});

function setup() {
    const requests = [];
    let timer;
    const node = () => ({
        dataset: {}, attrs: {}, listeners: {}, children: [],
        addEventListener(name, handler) { this.listeners[name] = handler; },
        replaceChildren(...children) { this.children = children; },
        append(...children) { this.children.push(...children); },
        setAttribute(name, value) { this.attrs[name] = value; },
        focus() { this.focused = true; },
    });
    const slider = Object.assign(node(), { value: 0, disabled: true });
    const names = ['date', 'time', 'message', 'result', 'timeline', 'events-panel', 'events', 'retry', 'stop',
        'events-note', 'scope', 'start', 'end', 'empty', 'roster', 'now', 'form', 'opening'];
    const nodes = Object.fromEntries(names.map(name => [name, node()]));
    nodes.events.querySelectorAll = () => nodes.events.children.flatMap(row => row.children);
    const periods = Object.fromEntries(['current', 'previous'].map(name => [name, node()]));
    for (const [name, period] of Object.entries(periods)) period.dataset.replayPeriod = name;
    const tiles = ['man', 'machine', 'method', 'material'].map(replayType => {
        const shape = node(), status = node();
        return { dataset: { replayType }, status, querySelector: selector => selector === '.sh' ? shape : status };
    });
    const panel = {
        dataset: { timezone: 'Asia/Jakarta', urlState: '/state', urlRange: '/range' },
        querySelector: selector => selector === '#replaySlider' ? slider : nodes[selector.slice(13, -1)],
        querySelectorAll: selector => selector === '[data-replay-period]' ? Object.values(periods) : tiles,
    };
    runInNewContext(script, {
        document: { querySelector: () => panel, createElement: node },
        AbortController, URLSearchParams,
        fetch: (url, options) => new Promise(resolve => requests.push({
            url, options, respond: (body, status = 200) => resolve({ status, ok: status === 200, json: async () => body }),
        })),
        setTimeout: callback => { timer = callback; },
        clearTimeout: () => { timer = undefined; },
    });
    return { requests, slider, nodes, periods, tiles, tick: () => timer?.() };
}

test('changing time cancels stale requests and Sekarang uses a fresh shift and server time', async () => {
    const { requests, slider, nodes, tick } = setup();
    assert.equal(slider.disabled, true);
    assert.equal(requests[0].url, '/range?period=current');
    requests[0].respond(bounds());
    await settle();
    assert.equal(slider.disabled, false);
    assert.equal(decodeURIComponent(requests[1].url), `/state?at=${local('09:00:00')}`);

    slider.value = 7201;
    slider.listeners.input();
    assert.equal(requests[1].options.signal.aborted, true);
    assert.equal(nodes.result.hidden, true);
    assert.match(slider.attrs['aria-valuetext'], /08[.:]00[.:]01 WIB/);
    tick();
    assert.equal(decodeURIComponent(requests[2].url), '/state?at=2026-12-14T01:00:01.000Z');

    nodes.now.listeners.click();
    assert.equal(requests[2].options.signal.aborted, true);
    assert.equal(requests[3].url, '/range?period=current');
    requests[3].respond(bounds(local('06:00:00'), local('11:00:00')));
    await settle();
    requests[4].respond(state(local('11:00:00'), 'Operator A'));
    await settle();
    requests[2].respond(state(local('08:00:01'), 'Operator B'));
    await settle();
    assert.match(nodes.time.textContent, /11[.:]00[.:]00 WIB/);
    assert.equal(nodes.result.hidden, false);
    assert.equal(nodes.roster.children[0].textContent, 'Pos 1 · Operator A');
});

test('failed replay keeps stale results hidden and retries the same time', async () => {
    const { requests, slider, nodes, tiles, tick } = setup();
    requests[0].respond(bounds());
    await settle();
    requests[1].respond(state(local('09:00:00'), 'Operator A'));
    await settle();
    assert.deepEqual(tiles.map(tile => tile.status.textContent), ['OFF', 'STOP', 'Belum tercatat', 'Belum tercatat']);

    slider.value = 0;
    slider.listeners.input();
    assert.equal(nodes.result.hidden, true);
    tick();
    requests[2].respond(null, 500);
    await settle();
    assert.equal(nodes.result.hidden, true);
    assert.match(nodes.message.textContent, /gagal/);
    assert.equal(nodes.retry.hidden, false);
    nodes.retry.listeners.click();
    assert.equal(requests[3].url, requests[2].url);
    requests[3].respond(state(local('06:00:00')));
    await settle();
    assert.equal(nodes.retry.hidden, true);
    assert.equal(nodes.result.hidden, false);
    assert.equal(nodes.roster.textContent, 'Tidak ada operator terjadwal.');
});

test('previous shift, exact WIB entry and STOP events open the intended time', async () => {
    const { requests, slider, nodes, periods } = setup();
    periods.previous.listeners.click();
    assert.equal(requests[1].url, '/range?period=previous');
    const night = '2026-12-13T22:16:00+07:00';
    requests[1].respond({ ...bounds(night, local('05:59:59')), shift: 'Shift 3' });
    await settle();
    assert.equal(decodeURIComponent(requests[2].url), `/state?at=${night}`);
    assert.equal(periods.previous.attrs['aria-pressed'], 'true');

    nodes.date.value = '2026-12-14T06:11:23';
    nodes.form.listeners.submit({ preventDefault() {} });
    assert.equal(requests[3].url, '/range?day=2026-12-14');
    requests[3].respond({ ...bounds(local('00:00:00')), shift: null, events: [
        { at: local('06:30:13'), type: 'machine', status: 'stop' },
        { at: local('06:40:00'), type: 'machine', status: 'running' },
    ] });
    await settle();
    assert.equal(decodeURIComponent(requests[4].url), `/state?at=${local('06:11:23')}`);
    nodes.stop.checked = true;
    nodes.stop.listeners.change();
    assert.equal(nodes.events.children.length, 1);
    const button = nodes.events.children[0].children[0];
    assert.equal(button.children[0].textContent, 'MACHINE: STOP');
    nodes.events.listeners.click({ target: { closest: () => button } });
    assert.equal(decodeURIComponent(requests[5].url), `/state?at=${local('06:30:13')}`);
    requests[5].respond(state(local('06:30:13')));
    await settle();
    assert.equal(button.attrs['aria-current'], 'true');
    assert.equal(slider.value, 6 * 3600 + 30 * 60 + 13);
    assert.equal(nodes.date.value, '2026-12-14T06:30:13');
});

test('existing alerts explain an empty timeline without pretending they are new transitions', async () => {
    const { requests, nodes } = setup();
    requests[0].respond({ ...bounds(), opening_alerts: [
        { type: 'material', status: 'henkaten', at: local('04:10:00'), carried: true },
        { type: 'machine', status: 'stop', at: local('08:30:00'), carried: false },
    ] });
    await settle();
    requests[1].respond({ ...state(local('09:00:00')), status: { material: 'henkaten', machine: 'stop' } });
    await settle();
    assert.equal(nodes.events.children.length, 0);
    assert.equal(nodes.opening.hidden, false);
    assert.equal(nodes.opening.children[0].children[0].textContent, 'MATERIAL: HENKATEN');
    assert.match(nodes.opening.children[0].children[1].textContent, /Sudah aktif saat rentang dimulai.*04[.:]10[.:]00 WIB/);
    assert.match(nodes.opening.children[1].children[1].textContent, /Status pertama tercatat.*08[.:]30[.:]00 WIB/);
    assert.match(nodes['events-note'].textContent, /Tidak ada perpindahan status/);

    nodes.stop.checked = true;
    nodes.stop.listeners.change();
    assert.equal(nodes.opening.children.length, 1);
    assert.equal(nodes.opening.children[0].children[0].textContent, 'MACHINE: STOP');
    assert.match(nodes['events-note'].textContent, /Tidak ada perubahan ke STOP/);
});
