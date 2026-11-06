// Offline build: equipment footprints come from the source plans, not a generic scene.
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import * as k from './kit/iso-kit.mjs';
import { worker } from './worker.mjs';
import { pabrik } from './mesin.mjs';

const HERE = dirname(fileURLToPath(import.meta.url));
const ROOT = join(HERE, '../..');
/*
 * Empat arah pandang (diputar 90 derajat) dibangun sekaligus. Arah 0 = 45 derajat,
 * berkasnya tanpa akhiran; arah 1..3 berakhiran @1..@3. Halaman cuma memuat
 * arah yang sedang dilihat; arah lain diambil saat tombol putar ditekan.
 */
const ARAH = [45, 135, 225, 315];
let P = { origin: [0, 0], scale: 2, azimuth: ARAH[0], elevation: 38 };
let AX = k.axisVector(P, [1, 0, 0]);
let AY = k.axisVector(P, [0, 1, 0]);
let Z = k.iso([0, 0, 1], P)[1];
const at = point => k.iso(point, P);
const round = number => Math.round(number * 1000) / 1000;
const layouts = JSON.parse(readFileSync(join(HERE, 'layouts.json'), 'utf8'));
let output = {};
// Jenis + nama tiap tapak, dibaca manusia dari denahnya (lihat docs/line-map-iso.md).
// Kalau denahnya berubah (sha256 lain), bacaan lama tidak dipakai: tapaknya jatuh ke balok.
const jenisSemua = JSON.parse(readFileSync(join(HERE, 'jenis.json'), 'utf8'));
let fab = pabrik(P);
const KODE = /^(?:[A-Z]{2,5}\d{2,4}|MM)$/;
// Label di muka mesin cuma kode pendek; nama lengkap ada di tooltip (<title>).
const kodeDari = (nama) => {
  const kode = nama.includes('·') ? nama.split('·').pop().trim() : nama;
  return KODE.test(kode) || kode.length <= 11 ? kode : '';
};

mkdirSync(join(ROOT, 'resources/maps'), { recursive: true });
for (const [arah, azimuth] of ARAH.entries()) {
P = { ...P, azimuth };
AX = k.axisVector(P, [1, 0, 0]);
AY = k.axisVector(P, [0, 1, 0]);
Z = k.iso([0, 0, 1], P)[1];
fab = pabrik(P);
output = {};
for (const [photo, layout] of Object.entries(layouts)) {
  const worldWidth = 200, worldDepth = worldWidth * layout.height / layout.width;
  const floor = ([x, y], z = 0) => [(x - .5) * worldWidth, (y - .5) * worldDepth, z];
  const camera = k.cameraOf(P);
  const kenal = jenisSemua[photo]?.sha256 === layout.sha256 ? jenisSemua[photo].items : null;
  const objects = layout.objects.map((object, index) => {
    const [jenis, nama] = kenal?.[index] ?? ['blok', ''];
    if (jenis === 'abaikan') return null;
    const model = bangunModel(object, jenis, nama, index);
    if (model) return model;
    // The drawing specifies footprints only; these elevations are schematic.
    const height = object.kind === 'outlined' ? 5 : object.category === 21 ? 3 : 12;
    const rings = object.rings.map(ring => ring.map(point => floor(point)));
    const topPath = rings.map(ring => k.pathOf(ring.map(([x, y]) => at([x, y, height])), true)).join('');
    const sides = [];
    for (const ring of rings) {
      for (let i = 0; i < ring.length; i++) {
        const a = ring[i], b = ring[(i + 1) % ring.length];
        const dx = b[0] - a[0], dy = b[1] - a[1], length = Math.hypot(dx, dy) || 1;
        const nx = dy / length, ny = -dx / length;
        if (nx * camera.cosA + ny * camera.sinA <= 0) continue;
        const shade = Math.min(3, Math.max(0, Math.floor((nx * -camera.sinA + ny * camera.cosA + 1) * 2)));
        const path = k.pathOf([at(a), at(b), at([b[0], b[1], height]), at([a[0], a[1], height])], true);
        sides.push({ path, shade });
      }
    }
    const [x0, y0, x1, y1] = object.bounds;
    const center = floor([(x0 + x1) / 2, (y0 + y1) / 2]);
    return { id: index, jenis: 'blok', nama, sourceBounds: object.bounds, topPath, sides, height,
      depth: k.depthOf(center, P),
      textureMatrix: [AX[0] * worldWidth / layout.width, AX[1] * worldWidth / layout.width,
        AY[0] * worldDepth / layout.height, AY[1] * worldDepth / layout.height,
        ...at([-worldWidth / 2, -worldDepth / 2, height])].map(round),
      screenPoints: rings.flatMap(ring => ring.flatMap(([x, y]) => [at([x, y, 0]), at([x, y, height])])) };
  }).filter(Boolean);

  /** Tapak yang jenisnya dikenal -> model mesin; null kalau bentuknya tidak bisa dipasangi model. */
  function bangunModel(object, jenis, nama, index) {
    if (!fab.jenis.includes(jenis)) return null;
    const kotak = (ring) => {
      const xs = ring.map(([x]) => x), ys = ring.map(([, y]) => y);
      const [ax, ay] = floor([Math.min(...xs), Math.min(...ys)]);
      const [bx, by] = floor([Math.max(...xs), Math.max(...ys)]);
      return { x: ax, y: ay, w: bx - ax, d: by - ay };
    };
    // Tepi hasil tracing bertangga (sudut membulat jadi tangga piksel), jadi
    // "persegi" diukur dari luas: tapaknya mengisi >= 90% kotak pembatasnya.
    const persegi = (ring) => {
      const xs = ring.map(([x]) => x), ys = ring.map(([, y]) => y);
      const kotakLuas = (Math.max(...xs) - Math.min(...xs)) * (Math.max(...ys) - Math.min(...ys));
      const luas = Math.abs(ring.reduce((s, [x, y], i) => { const [x2, y2] = ring[(i + 1) % ring.length]; return s + x * y2 - x2 * y; }, 0)) / 2;
      return kotakLuas > 0 && luas / kotakLuas >= 0.9;
    };
    const luar = kotak(object.rings[0]);
    let svg = '';
    if (jenis === 'conveyor' && object.rings.length === 2 && persegi(object.rings[0]) && persegi(object.rings[1])) {
      // conveyor keliling: empat ruas lurus di sekeliling lubangnya
      const d = kotak(object.rings[1]);
      const ruas = [
        { x: luar.x, y: luar.y, w: luar.w, d: d.y - luar.y },
        { x: luar.x, y: d.y + d.d, w: luar.w, d: luar.y + luar.d - d.y - d.d },
        { x: luar.x, y: d.y, w: d.x - luar.x, d: d.d },
        { x: d.x + d.w, y: d.y, w: luar.x + luar.w - d.x - d.w, d: d.d },
      ].sort((a, b) => k.depthOf([a.x + a.w / 2, a.y + a.d / 2, 0], P) - k.depthOf([b.x + b.w / 2, b.y + b.d / 2, 0], P));
      svg = ruas.map((r) => fab.conveyor(r, { kosong: r.w < r.d === luar.w > luar.d })).join('');
    } else if (persegi(object.rings[0]) || jenis === 'robot') {
      svg = fab.bangun(jenis, luar, { nama, kode: kodeDari(nama), seed: index });
    }
    if (!svg) return null;
    const pojok = [[luar.x, luar.y], [luar.x + luar.w, luar.y], [luar.x, luar.y + luar.d], [luar.x + luar.w, luar.y + luar.d]];
    return { id: index, jenis, nama, sourceBounds: object.bounds, svg,
      depth: k.depthOf([luar.x + luar.w / 2, luar.y + luar.d / 2, 0], P),
      screenPoints: pojok.flatMap(([x, y]) => [at([x, y, 0]), at([x, y, 25])]) };
  }
  // Rect dunia tiap objek: dipakai urutan gambar di sini dan penyisipan operator di Blade.
  for (const o of objects) {
    const [bx0, by0, bx1, by1] = o.sourceBounds;
    const [ax, ay] = floor([bx0, by0]);
    const [cx, cy] = floor([bx1, by1]);
    o.rect = [ax, ay, cx - ax, cy - ay].map(round);
  }
  urutkan(objects);
  output[photo] = { sha256: layout.sha256, width: layout.width, height: layout.height,
    worldWidth, worldDepth, ax: AX, ay: AY, z: Z, arah,
    // arah pandang ke penonton: dipakai Blade untuk menyisipkan operator
    view: [Math.sign(camera.cosA), Math.sign(camera.sinA)],
    textureMatrix: [AX[0] * worldWidth / layout.width, AX[1] * worldWidth / layout.width,
      AY[0] * worldDepth / layout.height, AY[1] * worldDepth / layout.height,
      ...at([-worldWidth / 2, -worldDepth / 2, 0])].map(round), objects };
}

/*
 * Urutan gambar (painter's order) untuk tapak sumbu-sejajar di lantai.
 *
 * Titik tengah saja tidak cukup: conveyor 20 m di belakang sebuah mesin bisa
 * punya titik tengah yang LEBIH dekat dari mesin itu, lalu tergambar menimpa
 * atapnya. Aturannya: A digambar sebelum B kalau A seluruhnya berada di sisi
 * jauh B (menurut arah kamera), hanya untuk
 * pasangan yang bertumpuk di layar. Sisanya diurutkan dengan kedalaman tengah.
 */
function urutkan(objects) {
  const box = (o) => {
    const xs = o.screenPoints.map((p) => p[0]), ys = o.screenPoints.map((p) => p[1]);
    return [Math.min(...xs), Math.min(...ys), Math.max(...xs), Math.max(...ys)];
  };
  const b = objects.map(box);
  const n = objects.length;
  const masuk = new Array(n).fill(0);
  const keluar = objects.map(() => []);
  // "jauh" bergantung arah kamera: sisi x/y yang menjauhi penonton
  const cam = k.cameraOf(P);
  const lewat = (a0, a1, c0, c1, tanda) => (tanda > 0 ? a1 <= c0 + 0.05 : a0 >= c1 - 0.05);
  const dibelakang = (a, c) =>
    lewat(a.rect[0], a.rect[0] + a.rect[2], c.rect[0], c.rect[0] + c.rect[2], cam.cosA)
    || lewat(a.rect[1], a.rect[1] + a.rect[3], c.rect[1], c.rect[1] + c.rect[3], cam.sinA);
  for (let i = 0; i < n; i++) for (let j = i + 1; j < n; j++) {
    const [p, q] = [b[i], b[j]];
    if (p[2] <= q[0] || q[2] <= p[0] || p[3] <= q[1] || q[3] <= p[1]) continue;
    const ij = dibelakang(objects[i], objects[j]);
    const ji = dibelakang(objects[j], objects[i]);
    const [a, c] = ij && !ji ? [i, j] : ji && !ij ? [j, i] : objects[i].depth <= objects[j].depth ? [i, j] : [j, i];
    keluar[a].push(c); masuk[c]++;
  }
  const hasil = [];
  const siap = objects.map((_, i) => i).filter((i) => !masuk[i]);
  while (siap.length) {
    siap.sort((x, y) => objects[x].depth - objects[y].depth);
    const i = siap.shift();
    hasil.push(objects[i]);
    for (const c of keluar[i]) if (!--masuk[c]) siap.push(c);
  }
  // siklus (jarang, konfigurasi kincir): sisanya menyusul menurut kedalaman
  const sisa = objects.filter((o) => !hasil.includes(o)).sort((x, y) => x.depth - y.depth);
  objects.splice(0, n, ...hasil, ...sisa);
}

const akhiran = arah ? `@${arah}` : '';
for (const [photo, layout] of Object.entries(output)) {
  writeFileSync(join(ROOT, 'resources/maps', photo.replace(/\.png$/i, `${akhiran}.json`)), JSON.stringify(layout));
}
writeFileSync(join(ROOT, `resources/maps/worker${akhiran}.svg`), worker(P));
}
/*
 * Tema kit kebalikan dari tema app: kit GELAP secara bawaan dan terangnya
 * opt-in, app sebaliknya. Dua tukar ini membaliknya — blok gelap dipindah ke
 * belakang :root[data-theme='dark'], blok terang jadi bawaan.
 *
 * Urutannya penting: blok gelap diganti DULU, selagi blok terang masih
 * bernama .iso[data-theme="light"] dan tidak mungkin ikut tertangkap.
 */
const DARK_AT = '\n.iso{';
const LIGHT_AT = '.iso[data-theme="light"]{';
for (const needle of [DARK_AT, LIGHT_AT]) {
  if (!k.ISO_CSS.includes(needle)) {
    throw new Error(`ISO_CSS tidak lagi memuat ${JSON.stringify(needle)} — tukar tema gagal, periksa kit/iso-kit.mjs`);
  }
}
const css = k.ISO_CSS
  .replace(DARK_AT, "\n:root[data-theme='dark'] .iso{")
  .replace(LIGHT_AT, '.iso{');
if (!/^\s*:root\[data-theme='dark'\] \.iso\{/.test(css) || !/\n\.iso\{/.test(css)) {
  throw new Error('tukar tema tidak menghasilkan dua blok yang diharapkan');
}
writeFileSync(join(ROOT, 'public/css/anatomy-iso.css'), css + `
.line-map-iso .iso-svg{width:100%;max-height:52vh;min-height:240px;overflow:hidden}
.iso-floor{fill:var(--c-surface,#f5f5f2);stroke:var(--c-line,#d8d8d3);stroke-width:1}
.iso-denah{opacity:.07}
.iso-equipment-top{fill:var(--anatomy-top);stroke:var(--anatomy-mid);stroke-width:.65}
.iso-equipment-side{stroke:var(--anatomy-mid);stroke-width:.4;stroke-linejoin:round}
/*
 * Nama stasiun datang dari foto denahnya sendiri — tulisan hitam di atas
 * putih, dipotong mengikuti tapak mesinnya. Di tema gelap putihnya menyala;
 * dibalik lalu di-screen: putih jadi hitam lalu hilang, tulisannya jadi putih
 * di atas permukaan mesin itu sendiri.
 */
:root[data-theme='dark'] .iso-equipment-labels{filter:invert(1);mix-blend-mode:screen}
.iso-man .iso-vest{stroke:var(--c-ok,#30a46c);stroke-width:1.1}
.iso-man[data-st="henkaten"] .iso-vest{stroke:var(--c-warn,#e5a000)}
.iso-man[data-st="stop"] .iso-vest,.iso-man[data-st="off"] .iso-vest{stroke:var(--c-ng,#e5484d)}
.iso-man[data-hadir="0"]{opacity:.45}
.iso-man{cursor:pointer}
/*
 * Operator terlihat bekerja: lengan mengayun, badan naik-turun sedikit.
 * Henkaten TETAP bekerja (henkaten man = orangnya diganti, bukan kerjanya
 * berhenti); yang diam cuma line stop/off. Yang belum scan ikut bergerak,
 * tandanya tetap dari redupnya (data-hadir="0").
 * --jeda (dari nomor pos) membuat mereka tidak serempak seperti robot.
 */
@keyframes iso-ayun{from{transform:rotate(-7deg)}to{transform:rotate(7deg)}}
@keyframes iso-goyang{from{transform:translateY(-.35px)}to{transform:translateY(.35px)}}
@keyframes iso-langkah{from{transform:translateY(0)}to{transform:translateY(-1.2px)}}
/* pergi ke mesin tujuan, kerja di sana, lalu pulang ke posnya sendiri */
@keyframes iso-jalan{0%,9%{transform:translate(0,0)}33%,59%{transform:translate(calc(var(--wx,0) * 1px),calc(var(--wy,0) * 1px))}83%,100%{transform:translate(0,0)}}
.iso-man:is([data-st="running"],[data-st="henkaten"]) .iso-lengan{transform-box:fill-box;transform-origin:50% 10%;animation:iso-ayun 1.7s var(--jeda,0s) ease-in-out infinite alternate}
.iso-man:is([data-st="running"],[data-st="henkaten"]) .iso-lengan-b{animation-direction:alternate-reverse}
.iso-man:is([data-st="running"],[data-st="henkaten"]) .iso-kerja{animation:iso-goyang .85s var(--jeda,0s) ease-in-out infinite alternate}
.iso-man:is([data-st="running"],[data-st="henkaten"]) .iso-kaki{animation:iso-langkah 1.7s var(--jeda,0s) ease-in-out infinite alternate}
.iso-man:is([data-st="running"],[data-st="henkaten"]) .iso-kaki-a{animation-direction:alternate-reverse}
.iso-man:is([data-st="running"],[data-st="henkaten"]) .iso-jalan{animation:iso-jalan 17s calc(var(--jeda,0s) * 7) ease-in-out infinite}
@media(prefers-reduced-motion:reduce){.iso-lengan,.iso-kerja,.iso-kaki,.iso-jalan{animation:none}}
/*
 * Mesin ikut hidup selama line belum berhenti (running atau henkaten): ram
 * press menekan lalu naik lagi, lengan robot mengayun, layar HMI berkedip,
 * tote hanyut di conveyor. Stop/off = semuanya diam.
 * Lampu menara berdenyut mengikut statusnya; henkaten/stop lebih cepat dan
 * dalam, seperti lampu alarm aslinya.
 */
@keyframes iso-tekan{0%,22%{transform:translateY(0)}45%,62%{transform:translateY(3px)}100%{transform:translateY(0)}}
@keyframes iso-ayun-robot{from{transform:rotate(-6deg)}to{transform:rotate(6deg)}}
@keyframes iso-denyut{0%,62%{opacity:1}82%{opacity:.4}100%{opacity:1}}
@keyframes iso-hanyut{0%{transform:translate(0,0);opacity:0}10%,80%{opacity:1}100%{transform:translate(calc(var(--dx,0) * 1px),calc(var(--dy,0) * 1px));opacity:0}}
@keyframes iso-layar-nyala{0%,70%{opacity:1}80%{opacity:.78}100%{opacity:1}}
:is([data-mesin="running"],[data-mesin="henkaten"]) .iso-ram{animation:iso-tekan 1.8s var(--jeda,0s) ease-in-out infinite}
:is([data-mesin="running"],[data-mesin="henkaten"]) .iso-robot-lengan{transform-box:fill-box;transform-origin:50% 92%;animation:iso-ayun-robot 2.6s var(--jeda,0s) ease-in-out infinite alternate}
:is([data-mesin="running"],[data-mesin="henkaten"]) .iso-layar{animation:iso-layar-nyala 3.1s var(--jeda,0s) steps(1,end) infinite}
:is([data-mesin="running"],[data-mesin="henkaten"]) .iso-hanyut{animation:iso-hanyut 5.2s var(--jeda,0s) linear infinite}
[data-mesin="running"] .iso-lamp-g,[data-mesin="henkaten"] .iso-lamp-a,[data-mesin="stop"] .iso-lamp-r{animation:iso-denyut 2.8s var(--jeda,0s) ease-in-out infinite}
[data-mesin="henkaten"] .iso-lamp-a,[data-mesin="stop"] .iso-lamp-r{animation-duration:1.1s}
@media(prefers-reduced-motion:reduce){.iso-ram,.iso-robot-lengan,.iso-layar,.iso-lamp,.iso-hanyut{animation:none}}
/* Kartu "siapa operator ini" setelah patungnya diklik; isinya dari line.blade.php. */
.iso-kartu{position:absolute;z-index:3;max-width:calc(100% - 8px);padding:8px 10px;gap:10px;border:1px solid var(--c-line,#e3e3df);border-radius:14px;background:var(--c-card,#fff);box-shadow:var(--sh-lift,0 8px 24px rgba(0,0,0,.16));cursor:pointer}
.iso-kartu .av{width:32px;height:32px;object-fit:cover}
.iso-kartu b,.iso-kartu small{display:block;max-width:170px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
/* Model mesin. Warna hanya di tempat warnanya berarti: lampu menara, tombol, layar. */
.iso-kaca>.iso-shade,.iso-kaca>.iso-top{fill:#9cc7e6;fill-opacity:.28}
.iso-kaca>.iso-edge{stroke-opacity:.6}
.iso-kaca-pekat>.iso-shade,.iso-kaca-pekat>.iso-top{fill:color-mix(in srgb,var(--anatomy-shade-1) 55%,#5f8fb4)}
.iso-layar>.iso-shade,.iso-layar>.iso-top{fill:#1f3346}
:root[data-theme='dark'] .iso-layar>.iso-shade,:root[data-theme='dark'] .iso-layar>.iso-top{fill:#2c5677}
.iso-terang>.iso-shade,.iso-terang>.iso-top{fill:#fffbe8}
:root[data-theme='dark'] .iso-terang>.iso-shade,:root[data-theme='dark'] .iso-terang>.iso-top{fill:#5b5640}
.iso-tombol-go>.iso-top,.iso-tombol-go>.iso-shade{fill:#30a46c}
.iso-tombol-stop>.iso-top,.iso-tombol-stop>.iso-shade{fill:#e5484d}
/* Lampu menara mati redup; yang menyala mengikuti status mesin line (data-mesin). */
.iso-lamp>.iso-top,.iso-lamp>.iso-shade{fill:var(--anatomy-shade-2)}
[data-mesin="running"] .iso-lamp-g>.iso-top,[data-mesin="running"] .iso-lamp-g>.iso-shade{fill:var(--c-ok,#30a46c)}
[data-mesin="henkaten"] .iso-lamp-a>.iso-top,[data-mesin="henkaten"] .iso-lamp-a>.iso-shade{fill:var(--c-warn,#e5a000)}
[data-mesin="stop"] .iso-lamp-r>.iso-top,[data-mesin="stop"] .iso-lamp-r>.iso-shade{fill:var(--c-ng,#e5484d)}
.line-map-iso{position:relative}
.line-map-iso .iso-svg{touch-action:pan-y;cursor:grab;user-select:none;-webkit-user-select:none}
.line-map-iso[data-zoom] .iso-svg{touch-action:none;cursor:grab}
.line-map-iso[data-geser] .iso-svg,.line-map-iso[data-putar] .iso-svg{cursor:grabbing}
.line-map-iso[data-memuat] .iso-svg{opacity:.45;transition:opacity .2s}
.peta-kontrol{position:absolute;top:0;right:0;z-index:2;display:flex;align-items:center;gap:2px;padding:3px;border-radius:999px;background:color-mix(in srgb,var(--c-card,#fff) 88%,transparent);border:1px solid var(--c-line,#e3e3df);box-shadow:var(--sh-lift,none)}
.peta-kontrol button{display:grid;place-items:center;width:30px;height:30px;border:0;border-radius:999px;background:none;color:var(--c-ink-muted,#666);font-size:16px}
.peta-kontrol button:hover{background:var(--c-surface,#f2f2ef);color:var(--c-ink,#111)}
.peta-kontrol button:disabled{opacity:.4}
.peta-kontrol-sekat{width:1px;height:18px;background:var(--c-line,#e3e3df);margin:0 2px}
.iso-note{display:block;margin-top:8px;color:var(--c-ink-muted,#777);font-size:11px;line-height:1.5}
.map-switch button:disabled{opacity:.45;cursor:not-allowed}
@media(max-width:560px){.line-map-iso .iso-svg{min-height:180px}}
`);
console.log(`${Object.keys(output).length} floorplans, ${Object.values(output).reduce((sum, item) => sum + item.objects.length, 0)} source footprints; no runtime build needed.`);
