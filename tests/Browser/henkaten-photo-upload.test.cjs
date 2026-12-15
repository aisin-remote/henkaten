const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { runInNewContext } = require('node:vm');

const script = readFileSync(resolve(__dirname, '../../public/js/henkaten-photo-upload.js'), 'utf8');
const photo = { name: 'bukti.jpeg', type: 'image/jpeg', size: 3 * 1024 ** 2 };

function setup(file, { output = { size: 250000, type: 'image/jpeg' }, decode = async () => {}, width = 4000,
    height = 3000, marked = true } = {}) {
    const handlers = {};
    const calls = { encodes: [], replacements: [], sent: [], progress: [], released: [] };
    const submitter = {};
    const input = { name: 'photo', isConnected: true, files: file ? [file] : [] };
    const modal = { classList: { contains: () => modal.open }, open: true };
    const form = {
        isConnected: true,
        querySelector(selector) { return selector.includes('data-henkaten-photo') ? (marked ? input : null) : submitter; },
        closest() { return modal; },
        requestSubmit(button) { return submit(button); },
    };
    const window = {
        FormDataEvent: class {},
        addEventListener(type, handler, capture) { assert.equal(capture, true); handlers[type] = handler; },
        appSubmit: { start: (button, label) => calls.progress.push(label), stop: () => calls.progress.push('stop') },
    };
    class Image {
        naturalWidth = width;
        naturalHeight = height;
        decode() { return decode(); }
    }
    class HTMLCanvasElement {
        getContext() { return { drawImage() {} }; }
        toBlob(callback, type, quality) {
            calls.encodes.push({ width: this.width, height: this.height, type, quality });
            callback(output);
        }
    }
    runInNewContext(script, {
        window, Image, HTMLCanvasElement,
        document: { createElement: () => new HTMLCanvasElement() },
        URL: { createObjectURL: () => 'blob:fixture', revokeObjectURL: url => calls.released.push(url) },
    });

    function submit(button = submitter) {
        const event = {
            target: form, submitter: button, defaultPrevented: false,
            preventDefault() { this.defaultPrevented = true; }, stopImmediatePropagation() {},
        };
        const result = handlers.submit(event);
        // Mirrors both native multipart form submission and the trial frame's new FormData(form).
        if (!event.defaultPrevented) {
            calls.sent.push(button);
            handlers.formdata({ target: form, formData: { set: (...args) => calls.replacements.push(args) } });
        }
        return result;
    }
    return { submit, calls, submitter, input, modal };
}

test('large JPEG uploads a smaller version at the bounded dimensions and keeps its filename', async () => {
    const { submit, calls, submitter } = setup(photo);
    await submit();
    assert.deepEqual(calls.sent, [submitter]);
    assert.deepEqual(calls.encodes, [{ width: 2048, height: 1536, type: 'image/jpeg', quality: 0.84 }]);
    assert.deepEqual(calls.replacements, [['photo', { size: 250000, type: 'image/jpeg' }, photo.name]]);
    assert.deepEqual(calls.progress, ['Menyiapkan foto...', 'stop']);
    assert.deepEqual(calls.released, ['blob:fixture']);
});

test('PNG encodes with WebP, preserves aspect ratio, and gets the matching extension', async () => {
    const output = { size: 20000, type: 'image/webp' };
    const { submit, calls } = setup({ ...photo, name: 'panel.png', type: 'image/png' }, { output, width: 800, height: 1400 });
    await submit();
    assert.deepEqual(calls.encodes, [{ width: 800, height: 1400, type: 'image/webp', quality: 0.84 }]);
    assert.deepEqual(calls.replacements, [['photo', output, 'panel.webp']]);
});

test('small photos, PDFs, GIFs, and unrelated forms are sent without conversion', async () => {
    for (const { file, marked } of [
        { file: { ...photo, size: 512 * 1024 } },
        { file: { ...photo, name: 'cek.pdf', type: 'application/pdf' } },
        { file: { ...photo, name: 'grafik.gif', type: 'image/gif' } },
        { file: photo, marked: false },
        { file: null },
    ]) {
        const { submit, calls } = setup(file, { marked });
        await submit();
        assert.equal(calls.sent.length, 1);
        assert.deepEqual(calls.encodes, []);
        assert.deepEqual(calls.replacements, []);
    }
});

test('unreadable photos and larger encodes fall back to the original without blocking submit', async () => {
    for (const options of [{ output: { ...photo } }, { output: null }, { decode: async () => { throw Error('unsupported'); } }]) {
        const { submit, calls } = setup(photo, options);
        await submit();
        assert.equal(calls.sent.length, 1);
        assert.deepEqual(calls.replacements, []);
        assert.deepEqual(calls.released, ['blob:fixture']);
    }
});

test('double click sends one upload, and changing the file or closing the modal cancels the pending send', async () => {
    for (const cancel of [null, 'new-file', 'closed-modal']) {
        let done;
        const { submit, calls, input, modal } = setup(photo, { decode: () => new Promise(resolve => { done = resolve; }) });
        const uploading = submit();
        await submit();
        if (cancel === 'new-file') input.files = [{ ...photo }];
        if (cancel === 'closed-modal') modal.open = false;
        done();
        await uploading;
        assert.equal(calls.encodes.length, 1);
        assert.equal(calls.sent.length, cancel ? 0 : 1);
    }
});
