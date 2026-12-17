const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { runInNewContext } = require('node:vm');

const script = readFileSync(resolve(__dirname, '../../public/js/reload-toast.js'), 'utf8');

function load({ storage = new Map(), url = '/employee/planning?active_from=2026-12-17', user = 'fixture',
    trial = false, blocked = false, now = 10000 } = {}) {
    const toasts = [], timers = [];
    let reloads = 0;
    const location = new URL(url, 'https://example.test');
    location.reload = () => reloads++;
    const window = { location, appToast: (status, message) => toasts.push([status, message]) };
    const document = { body: { dataset: { userId: user }, hasAttribute: () => trial } };
    const sessionStorage = {
        setItem(key, value) { if (blocked) throw new Error('blocked'); storage.set(key, value); },
        getItem(key) { if (blocked) throw new Error('blocked'); return storage.get(key); },
        removeItem(key) { storage.delete(key); },
    };
    runInNewContext(script, { window, document, sessionStorage, Date: { now: () => now },
        setTimeout(callback, delay) { timers.push({ callback, delay }); } });
    return { window, toasts, timers, storage, reloads: () => reloads };
}

test('success survives a reload on the same page and is displayed exactly once', () => {
    const first = load();
    first.window.appReloadWithToast('Planning berhasil dipindahkan.');
    assert.equal(first.reloads(), 1);
    assert.deepEqual(first.toasts, []);
    const next = load({ storage: first.storage });
    assert.deepEqual(next.toasts, [['success', 'Planning berhasil dipindahkan.']]);
    assert.deepEqual(load({ storage: first.storage }).toasts, []);
});

test('a notice cannot leak to a different page, account, tab, or stale session', () => {
    for (const options of [{ url: '/history' }, { user: 'different' }, { now: 131000 }]) {
        const first = load();
        first.window.appReloadWithToast('Success');
        assert.deepEqual(load().toasts, []);
        assert.deepEqual(load({ storage: first.storage, ...options }).toasts, []);
        assert.equal(first.storage.size, 0);
    }
});

test('storage failures leave the toast visible before falling back to a reload', () => {
    const page = load({ blocked: true });
    page.window.appReloadWithToast('Success');
    assert.deepEqual(page.toasts, [['success', 'Success']]);
    assert.equal(page.reloads(), 0);
    assert.equal(page.timers[0].delay, 5000);
    page.timers[0].callback();
    assert.equal(page.reloads(), 1);
});

test('trial does not reload its frame or duplicate the frame success notification', () => {
    const page = load({ trial: true });
    page.window.appReloadWithToast('Success');
    assert.equal(page.reloads(), 0);
    assert.equal(page.storage.size, 0);
    assert.deepEqual(page.toasts, []);
});

test('all audited action pages use the shared reload toast instead of a timed reload', () => {
    for (const name of ['planning', 'registSkill', 'yel', 'attendance', 'line']) {
        const blade = readFileSync(resolve(__dirname, `../../resources/views/pages/website/${name}.blade.php`), 'utf8');
        assert.match(blade, /window\.appReloadWithToast\(/, name);
        assert.doesNotMatch(blade, /\blocation\.reload\(/, name);
    }
});
