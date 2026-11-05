/*
 * Peta area: bangku isometrik yang membawa denah line.
 *
 * Skrip ini dijalankan SEKALI (bukan tiap request) dan menulis dua berkas:
 *   resources/views/pages/website/partials/line-map-iso.blade.php
 *   public/css/anatomy-iso.css
 *
 * Yang berbeda di tiap line cuma: foto denahnya, posisi operator, dan status
 * 4M. Semua logam-logamnya — pelat, kaki, penggaris, pilar 4M, boneka
 * operator — sama untuk 51 line, jadi digambar di sini sekali lalu ditempel.
 *
 * Operator ditaruh di tempatnya dengan satu translate: kameranya ortografis
 * dan iso() linear terhadap (x,y,z), jadi menggeser benda di lantai persis
 * sama dengan menggeser gambarnya di layar. Blade cuma perlu O + AX + AY yang
 * ikut ditulis di bawah — tidak ada kamera yang perlu diport ke PHP.
 *
 * Jalankan: node tools/anatomy/line-floor.mjs
 */
import { writeFileSync, mkdirSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import * as k from "./kit/iso-kit.mjs";

const HERE = dirname(fileURLToPath(import.meta.url));
const ROOT = join(HERE, "..", "..");

const WIDTH = 760;
const HEIGHT = 520;

/* ---------- dunia ---------- */

// 1 satuan ~ 10 cm di lantai pabrik. Lantai dipatok 3:2 karena 49 dari 51
// denah memang 2617x1745; yang 2 sisanya di-letterbox di dalam kotak ini.
const FLOOR = { x: -86, y: -66.67, w: 200, d: 133.33, r: 2 };
const PLATE = { x: -124, y: -82.67, w: 252, d: 165.33, r: 8 };
const PLATE_H = 11;
const FOOT_H = 5;
const INLAY_H = 0.8;
const FLOOR_Z = PLATE_H + INLAY_H;

/*
 * Tinggi operator, dalam satuan lantai: 17 = 1,70 m.
 *
 * Ini KNOB, bukan konstanta. Denah tiap pabrik dibuat dengan skala sendiri —
 * kalau orangnya terlihat terlalu besar/kecil di denah baru, angka ini yang
 * disetel, bukan geometri di bawahnya.
 */
const MAN_H = 17;

const PILLARS = ["man", "machine", "material", "method"];
const CODES = { man: "MAN", machine: "MCH", material: "MAT", method: "MTD" };
const PILLAR_X = -105;
const PILLAR_Y = [-45, -15, 15, 45];
const PILLAR_R = 5.4;
const PILLAR_TOP = PLATE_H + 15;

const RULER = { x: -104, y: FLOOR.y + FLOOR.d + 3.4, w: 212, d: 7, r: 1 };
const TAG = { x: 58, y: PLATE.y + 4.4, w: 64, d: 15, r: 2 };

const P = k.fitProjection(
  [
    ...k.boxCorners(PLATE, -PLATE_H - FOOT_H, PLATE_H),
    [PILLAR_X, PILLAR_Y[0], PILLAR_TOP + 2],
    [FLOOR.x, FLOOR.y, FLOOR_Z + MAN_H + 2],
    [FLOOR.x + FLOOR.w, FLOOR.y + FLOOR.d, FLOOR_Z + MAN_H + 2],
  ],
  WIDTH,
  HEIGHT,
  { pad: 26, azimuth: 42, elevation: 32 },
);

const at = (point) => k.iso(point, P);
const S = (paths, style) => k.solidSvg(paths, style);
const L = (d, style) => k.lineSvg(d, style);
const D = (points, style) => k.dotsSvg(points, style);
const byDepth = (points) =>
  [...points].sort((a, b) => k.depthOf([a[0], a[1], 0], P) - k.depthOf([b[0], b[1], 0], P));
const n2 = (v) => Math.round(v * 100) / 100;

/* ---------- pelat dasar ---------- */

function base() {
  const out = [`<path class="iso-halo" d="${k.haloOf(PLATE, -PLATE_H - FOOT_H, PLATE_H, P)}"/>`];

  // kaki: cincin bawah + tiang, digambar yang jauh dulu
  for (const [x, y] of byDepth(k.corners(PLATE, 20))) {
    out.push(S(k.cylinder(x, y, 7.4, -PLATE_H - FOOT_H, 1.7, P, 28), { tone: "lo" }));
    out.push(S(k.cylinder(x, y, 5.6, -PLATE_H - FOOT_H + 1.7, FOOT_H - 1.7, P, 28), { tone: "mid" }));
  }

  out.push(S(k.slabOf(PLATE, 0, PLATE_H, P, 8, 1.7), { tone: "mid" }));

  // parit tepi + sekrup sudut
  out.push(L(k.planOutline(k.insetPlan(PLATE, 5), PLATE_H, P), { tone: "faint" }));
  const screws = k.corners(PLATE, 10.5);
  out.push(L(screws.map(([x, y]) => k.ring(x, y, 2.3, PLATE_H, P, 16)).join(""), { tone: "lo" }));
  out.push(D(screws.map(([x, y]) => at([x, y, PLATE_H])), { size: 0.5 }));

  return out.join("");
}

/* ---------- penggaris di tepi jauh ---------- */

function ruler() {
  const z = PLATE_H + 0.6;
  const out = [S(k.slabOf(RULER, PLATE_H, 0.6, P, 3), { tone: "lo", crease: "none" })];
  const ticks = k.topTicks(RULER.x + 4, RULER.x + RULER.w - 4, 4, 5, RULER.y + 0.9, z, [2, 3.8], P);
  out.push(L(ticks.minor, { tone: "lo" }), L(ticks.major, { tone: "mid" }));
  out.push(
    D([at([RULER.x + 2, RULER.y + 3.5, z]), at([RULER.x + RULER.w - 2, RULER.y + 3.5, z])], { size: 0.45 }),
  );
  return out.join("");
}

/* ---------- pelat nama (satu-satunya tulisan terukir) ---------- */

function tag(name) {
  const z = PLATE_H + 1.1;
  const out = [S(k.slabOf(TAG, PLATE_H, 1.1, P, 2, 0.3), { tone: "mid" })];
  out.push(L(k.planOutline(k.insetPlan(TAG, 2.2), z, P), { tone: "faint" }));
  for (const dy of [9.4, 11.4]) {
    out.push(L(k.lineOnTop([TAG.x + 4, TAG.y + dy], [TAG.x + TAG.w - 4, TAG.y + dy], z, P), { tone: "faint" }));
  }
  out.push(k.faceTextSvg(k.topMatrix([TAG.x + 4, TAG.y + 6.4], z, P), name, { size: 5.2, tone: "hi" }));
  out.push(D(k.corners(TAG, 2.6).map(([x, y]) => at([x, y, z])), { size: 0.4, tone: "lo" }));
  return out.join("");
}

/* ---------- bingkai denah + kisi lantai ---------- */

function inlay() {
  const out = [];
  const frame = { x: FLOOR.x - 2.4, y: FLOOR.y - 2.4, w: FLOOR.w + 4.8, d: FLOOR.d + 4.8, r: 3 };
  out.push(S(k.slabOf(frame, PLATE_H, INLAY_H, P, 4, 0.25), { tone: "lo" }));
  out.push(S(k.slabOf(FLOOR, PLATE_H, INLAY_H, P, 3), { tone: "mid", crease: "none" }));

  // Kisi: yang terlihat kalau foto denahnya hilang (14 dari 51 line), dan
  // tetap jadi tekstur halus di bawah foto yang separuh tembus.
  const grid = [];
  for (let gx = FLOOR.x + 12.5; gx < FLOOR.x + FLOOR.w - 1; gx += 12.5) {
    grid.push(k.lineOnTop([gx, FLOOR.y + 1.6], [gx, FLOOR.y + FLOOR.d - 1.6], FLOOR_Z, P));
  }
  for (let gy = FLOOR.y + 11.111; gy < FLOOR.y + FLOOR.d - 1; gy += 11.111) {
    grid.push(k.lineOnTop([FLOOR.x + 1.6, gy], [FLOOR.x + FLOOR.w - 1.6, gy], FLOOR_Z, P));
  }
  out.push(L(grid.join(""), { tone: "faint" }));
  return out.join("");
}

function bezel() {
  // Empat batang tipis yang menjepit tepi denah; digambar SESUDAH fotonya
  // supaya tepi foto tidak menggantung di udara.
  const t = 2.4;
  const bars = [
    { x: FLOOR.x - t, y: FLOOR.y - t, w: FLOOR.w + t * 2, d: t, r: 0.6 },
    { x: FLOOR.x - t, y: FLOOR.y + FLOOR.d, w: FLOOR.w + t * 2, d: t, r: 0.6 },
    { x: FLOOR.x - t, y: FLOOR.y, w: t, d: FLOOR.d, r: 0.6 },
    { x: FLOOR.x + FLOOR.w, y: FLOOR.y, w: t, d: FLOOR.d, r: 0.6 },
  ];
  return bars.map((bar) => S(k.slabOf(bar, PLATE_H, INLAY_H + 0.45, P, 2, 0.2), { tone: "mid" })).join("");
}

/* ---------- rel samping ---------- */

function rails() {
  const out = [];
  for (const y of [PLATE.y + 7.5, PLATE.y + PLATE.d - 12.5]) {
    const rail = { x: FLOOR.x + 20, y, w: FLOOR.w - 40, d: 5, r: 1 };
    out.push(S(k.slabOf(rail, PLATE_H, 2.6, P, 3, 0.4), { tone: "mid" }));
    out.push(
      D([rail.x + 7, rail.x + rail.w - 7].map((x) => at([x, y + 2.5, PLATE_H + 2.6])), { size: 0.4, tone: "lo" }),
    );
  }
  return out.join("");
}

/* ---------- pilar 4M ---------- */

function pillars() {
  const out = [];
  // alas memanjang yang menyatukan keempatnya
  const bed = { x: PILLAR_X - 8, y: PILLAR_Y[0] - 9, w: 16, d: PILLAR_Y[3] - PILLAR_Y[0] + 18, r: 3 };
  out.push(S(k.slabOf(bed, PLATE_H, 1.6, P, 3, 0.3), { tone: "lo" }));
  out.push(L(k.planOutline(k.insetPlan(bed, 2.6), PLATE_H + 1.6, P), { tone: "faint" }));

  // y besar = jauh, jadi yang jauh digambar dulu
  const order = PILLARS.map((name, i) => ({ name, y: PILLAR_Y[i] })).sort((a, b) => b.y - a.y);
  for (const { name, y } of order) {
    const body = [
      S(k.cylinder(PILLAR_X, y, PILLAR_R + 1.3, PLATE_H + 1.6, 1.5, P, 26), { tone: "lo" }),
      S(k.cylinder(PILLAR_X, y, PILLAR_R, PLATE_H + 3.1, PILLAR_TOP - PLATE_H - 3.1, P, 26, 0.3), { tone: "mid" }),
      // tiga garis tanam di dinding pilar; tiap busur berhenti di garis luarnya sendiri
      L([6, 9, 12].map((dz) => k.sideArc(PILLAR_X, y, PILLAR_R, PLATE_H + dz, P, 14)).join(""), { tone: "faint" }),
      S(k.cylinder(PILLAR_X, y, PILLAR_R + 0.9, PILLAR_TOP, 1.8, P, 26, 0.4), {
        tone: "hi",
        className: "iso-4m-cap",
      }),
      L(k.ring(PILLAR_X, y, PILLAR_R - 1.6, PILLAR_TOP + 1.8, P, 20), { tone: "hi" }),
      D([at([PILLAR_X, y, PILLAR_TOP + 1.8])], { size: 0.6, tone: "hi" }),
    ];
    out.push(
      `<g class="iso-4m" data-m="${name}" data-on="{{ ($status4m['${name}'] ?? '') === 'running' ? '1' : '0' }}">` +
        `<title>${CODES[name]} · {{ strtoupper($status4m['${name}'] ?? 'off') }}</title>${body.join("")}</g>`,
    );
    out.push(
      k.faceTextSvg(k.topMatrix([PILLAR_X + 9.5, y + 1.6], PLATE_H + 1.6, P), CODES[name], { size: 3.6, tone: "lo" }),
    );
  }
  return out.join("");
}

/* ---------- tanda pos di lantai ---------- */

function decal() {
  const out = [
    L(k.ring(0, 0, 4.6, FLOOR_Z, P, 28), { tone: "mid" }),
    L(k.ring(0, 0, 3.1, FLOOR_Z, P, 24), { tone: "faint" }),
  ];
  // empat tanda mata angin: menggantung dari cincin dalam ke cincin luar
  for (const [dx, dy] of [[1, 0], [-1, 0], [0, 1], [0, -1]]) {
    out.push(L(k.lineOnTop([dx * 3.1, dy * 3.1], [dx * 4.6, dy * 4.6], FLOOR_Z, P), { tone: "lo" }));
  }
  out.push(D([at([0, 0, FLOOR_Z])], { size: 0.45, tone: "lo" }));
  return out.join("");
}

/* ---------- operator ---------- */

function worker() {
  const z = (dz) => FLOOR_Z + dz;
  const torso = { x: -2.4, y: -1.5, w: 4.8, d: 3, r: 1.2 };
  const out = [
    `<path class="iso-halo" d="${k.haloOf({ x: -2.8, y: -2, w: 5.6, d: 4, r: 2 }, FLOOR_Z, 0.1, P)}" style="filter:blur(3px)"/>`,
  ];

  for (const x of [-1.9, 0.3]) {
    out.push(S(k.slabOf({ x, y: -1.2, w: 1.6, d: 2.8, r: 0.7 }, z(0), 1.2, P, 3, 0.2), { tone: "lo" }));
  }
  for (const x of [-1.1, 1.1]) {
    out.push(S(k.cylinder(x, 0, 0.85, z(1.2), 6.2, P, 16), { tone: "mid", crease: "none" }));
  }
  out.push(S(k.slabOf(torso, z(7.4), 5.6, P, 6, 0.5), { tone: "hi" }));
  // rompi: satu-satunya bagian berwarna, dan warnanya memang datanya
  for (const dz of [10.6, 11.7]) {
    out.push(L(k.planOutline(k.insetPlan(torso, 0.15), z(dz), P, 6), { className: "iso-vest", tone: "lit" }));
  }
  for (const x of [-2.75, 2.75]) {
    out.push(S(k.cylinder(x, 0, 0.7, z(8.2), 5.1, P, 14), { tone: "mid", crease: "none" }));
  }
  out.push(S(k.slabOf({ x: -2.95, y: -1.75, w: 5.9, d: 3.5, r: 1.5 }, z(13), 1, P, 6, 0.3), { tone: "mid" }));
  out.push(D([at([-1.9, 0, z(14)]), at([1.9, 0, z(14)])], { size: 0.4, tone: "lo" }));
  out.push(S(k.cylinder(0, 0, 0.78, z(14), 0.8, P, 14), { tone: "mid", crease: "none" }));
  out.push(S(k.cylinder(0, 0, 1.5, z(14.8), 1.5, P, 22), { tone: "hi" }));
  out.push(S(k.cylinder(0, 0, 2.05, z(16.1), 0.45, P, 24, 0.15), { tone: "mid" }));
  out.push(S(k.cylinder(0, 0, 1.6, z(16.55), MAN_H - 16.55, P, 22, 0.3), { tone: "mid" }));
  // rusuk helm: berhenti tepat di garis luar helmnya
  out.push(L(k.lineOnTop([-1.6, 0], [1.6, 0], z(MAN_H), P), { tone: "lo" }));
  out.push(D([at([0, 0, z(MAN_H)])], { size: 0.45, tone: "lo" }));
  return out.join("");
}

/* ---------- tulis ---------- */

const O = at([0, 0, FLOOR_Z]);
const AX = k.axisVector(P, [1, 0, 0]);
const AY = k.axisVector(P, [0, 1, 0]);

// Akses array mencegah escape SVG mengubah operator -> dalam ekspresi Blade.
const BACK = base() + ruler() + tag("{{ $line['name'] }}") + inlay();
const MID = bezel() + rails();
const FRONT = pillars();

const blade = `{{--
    Peta area isometrik — DIBUAT OTOMATIS oleh tools/anatomy/line-floor.mjs.

    Jangan disunting langsung: ubah skripnya lalu jalankan ulang. Semua
    logamnya digambar sekali di sana; yang berubah per line cuma foto denah,
    posisi operator dan status 4M.

    @param App\\Models\\Line $line
    @param array    $petaIso    [['fx','fy','pos','nama','npk','hadir','status'], ...], fx/fy pecahan 0..1 di foto
    @param array    $status4m   ['man' => 'running', 'machine' => ..., 'material' => ..., 'method' => ...]
    @param ?string  $petaGambar url foto denah; null kalau fotonya tidak ada
    @param float    $petaRasio  lebar/tinggi foto denah
--}}
@php
    /*
     * Kamera ikut dari skrip build. iso() linear terhadap (x,y,z), jadi
     * menaruh orang di satu titik lantai = satu translate di layar — tidak
     * ada kamera yang diport ke PHP.
     */
    $isoO = [${n2(O[0])}, ${n2(O[1])}];
    $isoAx = [${n2(AX[0])}, ${n2(AX[1])}];
    $isoAy = [${n2(AY[0])}, ${n2(AY[1])}];
    $fl = ['x' => ${FLOOR.x}, 'y' => ${n2(FLOOR.y)}, 'w' => ${FLOOR.w}, 'd' => ${n2(FLOOR.d)}];

    // Foto di-letterbox di dalam lantai 3:2 — 2 dari 51 denah rasionya 1,739
    // dan kalau diregangkan mesin di dalamnya ikut melar.
    $rasio = ($petaRasio ?? 0) > 0 ? $petaRasio : ${n2(FLOOR.w / FLOOR.d)};
    $kotakW = min($fl['w'], $fl['d'] * $rasio);
    $kotakD = $kotakW / $rasio;
    $kotakX = $fl['x'] + ($fl['w'] - $kotakW) / 2;
    $kotakY = $fl['y'] + ($fl['d'] - $kotakD) / 2;

    /*
     * (fx, fy) di foto -> titik lantai. fy = 0 itu SISI ATAS foto, dan sisi
     * atas foto diletakkan JAUH dari penonton — seperti denah yang digelar di
     * meja di depan kita.
     */
    $titik = [];
    foreach ($petaIso ?? [] as $orang) {
        $px = $kotakX + $orang['fx'] * $kotakW;
        $py = $kotakY + $kotakD - $orang['fy'] * $kotakD;
        $titik[] = $orang + [
            'dx' => round($px * $isoAx[0] + $py * $isoAy[0], 2),
            'dy' => round($px * $isoAx[1] + $py * $isoAy[1], 2),
        ];
    }
    /*
     * Di satu bidang datar, y layar sebanding lurus dengan kedalaman. Urut
     * naik = jauh dulu, jadi yang dekat menimpa yang jauh — tanpa perlu
     * menghitung kedalaman lagi di PHP.
     */
    usort($titik, fn ($a, $b) => $a['dy'] <=> $b['dy']);

    $imgMatrix = sprintf(
        'matrix(%s %s %s %s %s %s)',
        $isoAx[0], $isoAx[1], -$isoAy[0], -$isoAy[1],
        round($isoO[0] + $kotakX * $isoAx[0] + ($kotakY + $kotakD) * $isoAy[0], 2),
        round($isoO[1] + $kotakX * $isoAx[1] + ($kotakY + $kotakD) * $isoAy[1], 2),
    );
@endphp

<div class="iso line-map-iso">
    <svg xmlns="http://www.w3.org/2000/svg" class="iso-svg" viewBox="0 0 ${WIDTH} ${HEIGHT}" role="img"
        aria-label="Peta area isometrik {{ $line->name }}: {{ count($petaIso ?? []) }} operator di posnya">
        ${BACK}
        @if ($petaGambar)
            <image class="iso-denah" href="{{ $petaGambar }}" x="0" y="0" width="{{ round($kotakW, 2) }}"
                height="{{ round($kotakD, 2) }}" transform="{{ $imgMatrix }}" preserveAspectRatio="none"
                aria-hidden="true"/>
        @endif
        ${MID}
        @foreach ($titik as $t)
            <g class="iso-pos" transform="translate({{ $t['dx'] }} {{ $t['dy'] }})">${decal()}</g>
        @endforeach
        @foreach ($titik as $t)
            <g class="iso-man" data-st="{{ $t['status'] }}" data-hadir="{{ $t['hadir'] ? '1' : '0' }}"
                transform="translate({{ $t['dx'] }} {{ $t['dy'] }})">
                <title>Pos {{ $t['pos'] }} · {{ $t['nama'] }}{{ $t['npk'] ? ' · ' . $t['npk'] : '' }}{{ $t['hadir'] ? '' : ' · belum scan' }}</title>
                ${worker()}
            </g>
        @endforeach
        ${FRONT}
    </svg>
</div>
`;

/*
 * Tema app kebalikan dari tema kit: app TERANG secara bawaan dan gelapnya
 * opt-in lewat :root[data-theme='dark']. Dua tukar ini membalik kit supaya
 * ikut, tanpa menyalin ulang daftar variabelnya.
 */
const cssSrc = k.ISO_CSS.replace('.iso[data-theme="light"]{', ".iso{").replace(/^\.iso\{/, ":root[data-theme='dark'] .iso{");

const extra = `
/* --- tempelan peta area; bukan bagian kit --- */
.line-map-iso .iso-svg{max-height:52vh}
.iso-denah{opacity:.82;mix-blend-mode:multiply}
:root[data-theme='dark'] .iso-denah{opacity:.5;mix-blend-mode:screen}

/* Rompi: satu-satunya bagian berwarna, dan warnanya memang datanya. */
.iso-man .iso-vest{stroke:var(--c-ok,#30a46c);stroke-width:1.1px}
.iso-man[data-st="henkaten"] .iso-vest{stroke:var(--c-warn,#e5a000)}
.iso-man[data-st="stop"] .iso-vest,
.iso-man[data-st="off"] .iso-vest{stroke:var(--c-ng,#e5484d)}
/* belum scan: tembus pandang, bukan hilang — posnya tetap terlihat terisi */
.iso-man[data-hadir="0"]{opacity:.42}

.iso-4m[data-on="0"] .iso-4m-cap>.iso-top{fill:var(--anatomy-shade-1)}
.iso-4m[data-on="0"] .iso-4m-cap>.iso-edge{stroke:var(--anatomy-lo)}
.iso-4m[data-on="1"] .iso-4m-cap>.iso-top{fill:var(--c-ok,#30a46c)}
.iso-4m[data-on="1"] .iso-4m-cap>.iso-edge{stroke:var(--c-ok,#30a46c)}
.iso-4m[data-on="1"] .iso-4m-cap{animation:iso-breathe 3.2s var(--anatomy-ease) infinite}
@keyframes iso-breathe{0%,100%{opacity:1}50%{opacity:.68}}

/* Line yang hidup bernapas; yang tidak, diam. */
.iso-man[data-st="running"][data-hadir="1"]{animation:iso-sway 5.6s var(--anatomy-ease) infinite}
@keyframes iso-sway{0%,100%{translate:0 0}50%{translate:0 -.7px}}
@media (prefers-reduced-motion:reduce){.iso-4m-cap,.iso-man{animation:none!important}}
`;

mkdirSync(join(ROOT, "resources/views/pages/website/partials"), { recursive: true });
writeFileSync(join(ROOT, "resources/views/pages/website/partials/line-map-iso.blade.php"), blade);
writeFileSync(join(ROOT, "public/css/anatomy-iso.css"), cssSrc + extra);

const whole = BACK + MID + FRONT + decal() + worker();
console.log(`line-map-iso.blade.php  ${(blade.length / 1024).toFixed(1)} KB`);
console.log(`anatomy-iso.css         ${((cssSrc.length + extra.length) / 1024).toFixed(1)} KB`);
console.log(
  `solid ${(whole.match(/class="iso-solid/g) || []).length}  garis ${(whole.match(/class="iso-line/g) || []).length}  titik ${(whole.match(/<circle/g) || []).length}`,
);
console.log(`O [${n2(O[0])} ${n2(O[1])}]  AX [${n2(AX[0])} ${n2(AX[1])}]  AY [${n2(AY[0])} ${n2(AY[1])}]`);
