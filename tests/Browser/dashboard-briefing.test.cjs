const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { runInNewContext } = require('node:vm');

const blade = readFileSync(resolve(__dirname, '../../resources/views/pages/website/dashboard.blade.php'), 'utf8');
const script = blade.match(/<script>\s*(\$\(function\(\)\s*\{[\s\S]*?)<\/script>/)[1]
    .replace('@json($origin->id)', '"origin-1"')
    .replace(/\{\{ url\('([^']+)'\) \}\}/g, '/$1');

function setup(trial = false) {
    const handlers = {}, toasts = [], requests = [], cards = {}, events = [], hidden = [];
    const feedback = { className: '', textContent: '' };
    const document = {
        body: { hasAttribute: () => trial },
        querySelector(selector) {
            if (selector.endsWith('[data-modal-feedback]')) return feedback;
            if (selector.startsWith('.topcard-shift-person')) {
                return cards[selector] ??= { strong: {}, small: {}, querySelector(tag) { return this[tag]; } };
            }
            return selector;
        },
        dispatchEvent(event) { events.push(event.type); },
    };
    function $(selector) {
        if (typeof selector === 'function') return selector();
        return {
            on(event, callback) { if (typeof callback === 'function') handlers[selector] = callback; },
            val: () => 'employee-1',
            html() { return this; }, prop() { return this; }, addClass() { return this; },
        };
    }
    $.get = (url, data) => {
        const request = { url, data, done(callback) { this.success = callback; return this; },
            fail(callback) { this.failure = callback; return this; }, always() { return this; } };
        requests.push(request);
        return request;
    };
    runInNewContext(script, {
        $, document, window: {},
        iziToast: { success: data => toasts.push(data), error: data => toasts.push(data) },
        bootstrap: { Modal: { getOrCreateInstance: modal => ({ hide: () => hidden.push(modal) }) } },
        CustomEvent: class { constructor(type) { this.type = type; } },
        location: { reload() { assert.fail('Briefing updates should not reload the page'); } },
    });
    return { handlers, requests, toasts, cards, events, hidden, feedback };
}

test('each briefing selection updates the card and keeps a success toast without reloading', () => {
    for (const [button, modal, label] of [['supervisorForm','supervisorModal','Supervisor'],
        ['firstPicForm','firstPicModal','Leader 1'], ['secondPicForm','secondPicModal','Leader 2']]) {
        const page = setup();
        page.handlers['#'+button].call({});
        page.requests[0].success({status:'success', message:label+' berhasil diperbarui!', name:'Gilang', npk:'001126'});
        const card = page.cards[`.topcard-shift-person[data-bs-target="#${modal}"]`];
        assert.equal(card.strong.textContent, 'Gilang');
        assert.equal(card.small.textContent, '001126');
        assert.equal(page.toasts[0].message, label+' berhasil diperbarui!');
        assert.deepEqual(page.hidden, ['#'+modal]);
        assert.deepEqual(page.events, ['henkaten:dashboard-updated']);
    }
});

test('a failed selection keeps the old card and displays its error', () => {
    const page = setup();
    page.handlers['#supervisorForm'].call({});
    page.requests[0].failure({responseJSON:{message:'Karyawan tidak aktif.'}});
    assert.equal(page.feedback.textContent, 'Karyawan tidak aktif.');
    assert.equal(page.toasts[0].title, 'Gagal');
    assert.deepEqual(page.hidden, []);
    assert.deepEqual(page.events, []);
});

test('trial uses its existing render and toast flow without trying to reload the iframe', () => {
    const page = setup(true);
    page.handlers['#firstPicForm'].call({});
    page.requests[0].success({status:'success',message:'Leader 1 berhasil diperbarui!'});
    assert.deepEqual(page.hidden, ['#firstPicModal']);
    assert.deepEqual(page.toasts, []);
    assert.deepEqual(page.events, []);
});
