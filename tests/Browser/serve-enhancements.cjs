// Jalankan node tests/Browser/serve-enhancements.cjs, buka http://127.0.0.1:8018.
// Fixture memakai script dan modal aplikasi; tidak terhubung ke database/gateway.
const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const routes = {
    '/': ['tests/Browser/henkaten-enhancements.html', 'text/html'],
    '/css/bootstrap.min.css': ['public/css/bootstrap.min.css', 'text/css'],
    '/bootstrap.js': ['public/dist/libs/bootstrap/dist/js/bootstrap.bundle.min.js', 'text/javascript'],
    '/js/jquery-3.6.3.min.js': ['public/js/jquery-3.6.3.min.js', 'text/javascript'],
    '/js/henkaten-drafts.js': ['public/js/henkaten-drafts.js', 'text/javascript'],
    '/js/attachment-preview.js': ['public/js/attachment-preview.js', 'text/javascript'],
};
function samplePdf() {
    let result = '%PDF-1.4\n';
    const offsets = [0];
    const objects = ['<</Type/Catalog/Pages 2 0 R>>', '<</Type/Pages/Kids[3 0 R]/Count 1>>',
        '<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 200]/Resources<<>>>>'];
    objects.forEach((value, i) => { offsets.push(Buffer.byteLength(result)); result += `${i + 1} 0 obj\n${value}\nendobj\n`; });
    const xref = Buffer.byteLength(result);
    result += 'xref\n0 4\n0000000000 65535 f \n';
    result += offsets.slice(1).map(offset => String(offset).padStart(10, '0') + ' 00000 n \n').join('');
    return result + `trailer\n<</Root 1 0 R/Size 4>>\nstartxref\n${xref}\n%%EOF`;
}
http.createServer((request, response) => {
    const url = new URL(request.url, 'http://127.0.0.1');
    if (url.pathname === '/sample.png') {
        response.writeHead(200, { 'Content-Type': 'image/png' });
        return response.end(Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jB9sAAAAASUVORK5CYII=', 'base64'));
    }
    if (url.pathname === '/sample.pdf') {
        response.writeHead(200, { 'Content-Type': 'application/pdf' }); return response.end(samplePdf());
    }
    const route = routes[url.pathname];
    if (!route) { response.writeHead(404); return response.end(); }
    let content = fs.readFileSync(path.join(root, route[0]));
    if (url.pathname === '/') {
        content = content.toString().replace('<!--PREVIEW-->', fs.readFileSync(path.join(root, 'resources/views/layouts/partials/attachment-preview.blade.php'), 'utf8'));
        if (url.searchParams.has('other')) content = content.replace('data-user-id="browser-test"', 'data-user-id="other-test"');
        if (url.searchParams.has('saved')) content = content.replace('data-cleared-draft=""', 'data-cleared-draft="hk-draft:browser-test:new:test-origin:test-line:machine"');
    }
    response.writeHead(200, { 'Content-Type': route[1], 'Cache-Control': 'no-store' }); response.end(content);
}).listen(8018, '127.0.0.1', () => console.log('UI fixture: http://127.0.0.1:8018'));
