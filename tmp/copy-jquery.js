const fs = require('fs');
const src = 'd:/fabian/00_Project/henkaten/public/js/jquery-3.6.3.min.js';
const dest = 'd:/fabian/00_Project/henkaten/public/dist/libs/jquery/dist/jquery.min.js';
fs.copyFileSync(src, dest);
const base = 'd:/fabian/00_Project/henkaten/public/dist/libs';
const lines = [];
for (const dir of ['select2', 'jquery', 'bootstrap']) {
  const root = `${base}/${dir}`;
  for (const f of fs.readdirSync(root, { withFileTypes: true, recursive: true })) {
    if (f.isFile()) {
      const p = `${f.path}/${f.name}`.replace(/\\/g, '/');
      lines.push(`${p}\t${fs.statSync(p).size}`);
    }
  }
}
fs.writeFileSync('d:/fabian/00_Project/henkaten/tmp/lib-sizes.txt', lines.join('\n'));
