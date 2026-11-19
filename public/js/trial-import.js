export function readTrialCsv(text) {
    text = text.replace(/^\uFEFF/, '');
    const separator = (text.split(/\r?\n/)[0].match(/;/g) || []).length > (text.split(/\r?\n/)[0].match(/,/g) || []).length ? ';' : ',';
    const rows = []; let row = [], cell = '', quoted = false;
    for (let i = 0; i <= text.length; i++) {
        const char = text[i];
        if (char === '"') {
            if (quoted && text[i + 1] === '"') { cell += '"'; i++; } else quoted = !quoted;
        } else if (!quoted && (char === separator || char === '\n' || char === undefined)) {
            row.push(cell.trim()); cell = '';
            if (char !== separator) { if (row.some(Boolean)) rows.push(row); row = []; }
        } else if (char !== '\r' || quoted) cell += char;
    }
    if (quoted) throw new Error('Tanda kutip pada CSV belum ditutup.');
    return rows;
}

export async function readTrialSpreadsheet(file) {
    if (file.size > 5 * 1024 * 1024) throw new Error('File import maksimal 5 MB.');
    if (/\.csv$/i.test(file.name)) return readTrialCsv(await file.text());
    if (!/\.xlsx$/i.test(file.name)) throw new Error('Gunakan template XLSX atau CSV.');
    const bytes = new Uint8Array(await file.arrayBuffer()), view = new DataView(bytes.buffer);
    let end = bytes.length - 22;
    while (end >= Math.max(0, bytes.length - 65557) && view.getUint32(end, true) !== 0x06054b50) end--;
    if (end < Math.max(0, bytes.length - 65557)) throw new Error('File XLSX tidak valid.');
    const entries = new Map();
    let offset = view.getUint32(end + 16, true);
    const count = view.getUint16(end + 10, true);
    if (count > 5000) throw new Error('Workbook terlalu besar.');
    for (let i = 0; i < count; i++) {
        if (view.getUint32(offset, true) !== 0x02014b50) throw new Error('Struktur XLSX tidak valid.');
        const nameLength = view.getUint16(offset + 28, true);
        const name = new TextDecoder().decode(bytes.subarray(offset + 46, offset + 46 + nameLength));
        entries.set(name, { method:view.getUint16(offset + 10, true), size:view.getUint32(offset + 20, true), expanded:view.getUint32(offset + 24, true), local:view.getUint32(offset + 42, true) });
        offset += 46 + nameLength + view.getUint16(offset + 30, true) + view.getUint16(offset + 32, true);
    }
    async function xml(name) {
        const entry = entries.get(name); if (!entry) return null;
        if (entry.expanded > 10 * 1024 * 1024) throw new Error('Isi workbook terlalu besar.');
        const start = entry.local + 30 + view.getUint16(entry.local + 26, true) + view.getUint16(entry.local + 28, true);
        let data = bytes.slice(start, start + entry.size);
        if (entry.method === 8) data = new Uint8Array(await new Response(new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw'))).arrayBuffer());
        else if (entry.method !== 0) throw new Error('Kompresi workbook tidak didukung.');
        const doc = new DOMParser().parseFromString(new TextDecoder().decode(data), 'application/xml');
        if (doc.querySelector('parsererror')) throw new Error('XML workbook tidak valid.');
        return doc;
    }
    const shared = await xml('xl/sharedStrings.xml');
    const strings = shared ? [...shared.querySelectorAll('si')].map(item => [...item.querySelectorAll('t')].map(t => t.textContent).join('')) : [];
    const sheet = await xml('xl/worksheets/sheet1.xml');
    if (!sheet) throw new Error('Sheet pertama tidak ditemukan.');
    return [...sheet.querySelectorAll('row')].map(row => {
        const values = [];
        for (const cell of row.querySelectorAll('c')) {
            const letters = (cell.getAttribute('r') || '').replace(/[0-9]/g, '');
            const column = [...letters].reduce((n, char) => n * 26 + char.charCodeAt(0) - 64, 0) - 1;
            if (column < 0 || column > 100) continue;
            const raw = cell.querySelector('v')?.textContent || cell.querySelector('t')?.textContent || '';
            values[column] = cell.getAttribute('t') === 's' ? strings[Number(raw)] || '' : raw;
        }
        return values;
    }).filter(row => row.some(Boolean));
}
