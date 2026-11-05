const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const publicRoot = path.join(root, 'public');
http.createServer((req, res) => {
  const url = new URL(req.url, 'http://127.0.0.1');
  const file = url.pathname === '/' ? path.join(root, 'storage/app/line-map-preview' + (url.searchParams.has('dark') ? '-dark' : '') + '.html')
    : path.resolve(publicRoot, '.' + decodeURIComponent(url.pathname));
  if (url.pathname !== '/' && !file.startsWith(publicRoot + path.sep)) { res.writeHead(403); return res.end(); }
  if (!fs.existsSync(file) || !fs.statSync(file).isFile()) { res.writeHead(404); return res.end(); }
  const type = { '.css': 'text/css', '.png': 'image/png', '.html': 'text/html', '.svg': 'image/svg+xml' }[path.extname(file)] || 'application/octet-stream';
  res.writeHead(200, { 'Content-Type': type, 'Cache-Control': 'no-store' });
  fs.createReadStream(file).pipe(res);
}).listen(8019, '127.0.0.1', () => console.log('Line map preview: http://127.0.0.1:8019'));
