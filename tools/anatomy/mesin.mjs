/*
 * Model mesin per jenis, dipasang pas di tapak aslinya.
 *
 * Denah cuma menyimpan TAPAK dan NAMA. Bentuk di sini adalah bentuk khas tiap
 * jenis (chute = rak alir miring dengan roller dan tote, press = rangka C
 * dengan ram, CNC = kabin berpintu jendela, dst.), diukur ulang mengikuti
 * panjang-lebar tapaknya. Bukan rupa persis tiap unit — itu butuh foto.
 *
 * Satuan dunia ~10 cm (operator 17 = 1,70 m). Semua tinggi di bawah memakai
 * satuan itu.
 *
 * Arah lokal: u menyusuri sisi panjang, v melintang. v maksimum selalu sisi
 * yang menghadap penonton (kamera melihat dari +x,+y), jadi panel, pintu dan
 * label ditaruh di sana. Urutan gambar di tiap builder: jauh dulu (u, v kecil),
 * bawah dulu.
 */
import * as k from './kit/iso-kit.mjs';

const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
const sub = (a, b) => [a[0] - b[0], a[1] - b[1], a[2] - b[2]];
const cross = (a, b) => [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]];
const dot = (a, b) => a[0] * b[0] + a[1] * b[1] + a[2] * b[2];
const mean = (ps) => ps.reduce((s, p) => [s[0] + p[0], s[1] + p[1], s[2] + p[2]], [0, 0, 0]).map((v) => v / ps.length);

export function pabrik(P) {
  const cam = k.cameraOf(P);
  const VIEW = [cam.cosA * cam.cosE, cam.sinA * cam.cosE, cam.sinE];
  const at = (p) => k.iso(p, P);
  // iso-fill selalu tertutup penuh oleh sisi + tutupnya; dibuang supaya DOM tidak gemuk
  const S = (g, o) => k.solidSvg(g, o).replace(/<path class="iso-fill"[^>]*\/>/g, '');
  const Ln = (d, o) => k.lineSvg(d, o);
  const Dt = (ps, o) => k.dotsSvg(ps, o);

  /** Benda cembung dari daftar sisi 3D: cuma sisi yang menghadap kamera digambar. */
  function convex(faces, { tone = 'mid', className = '' } = {}) {
    const c = mean(faces.flat());
    const fills = [];
    const edges = [];
    for (const f of faces) {
      let n = cross(sub(f[1], f[0]), sub(f[2], f[0]));
      if (dot(n, sub(mean(f), c)) < 0) n = n.map((v) => -v);
      if (dot(n, VIEW) <= 1e-6) continue;
      const len = Math.hypot(...n);
      const [nx, ny, nz] = n.map((v) => v / len);
      const d = k.pathOf(f.map(at), true);
      if (nz > 0.6) fills.push(`<path class="iso-top" d="${d}"/>`);
      else {
        const shade = clamp(Math.floor((nx * -cam.sinA + ny * cam.cosA + 1) * 2), 0, 3);
        fills.push(`<path class="iso-shade" data-shade="${shade}" d="${d}"/>`);
      }
      edges.push(d);
    }
    return `<g class="iso-solid${className ? ' ' + className : ''}">${fills.join('')}<path class="iso-line iso-edge" data-tone="${tone}" d="${edges.join('')}"/></g>`;
  }
  const box8 = (p, o) => convex([[p[0], p[1], p[2], p[3]], [p[4], p[5], p[6], p[7]], [p[0], p[1], p[5], p[4]],
    [p[1], p[2], p[6], p[5]], [p[2], p[3], p[7], p[6]], [p[3], p[0], p[4], p[7]]], o);

  /** Kerangka lokal sebuah tapak; v maksimum = sisi depan (menghadap penonton). */
  function frame({ x, y, w, d }, inset = 0.5) {
    x += inset; y += inset; w -= inset * 2; d -= inset * 2;
    const alongX = w >= d;
    const len = alongX ? w : d;
    const wid = alongX ? d : w;
    // u dan v selalu bertambah ke arah penonton, di arah kamera mana pun:
    // urutan gambar tiap builder (jauh dulu) tetap benar setelah diputar.
    const gx = (t) => (cam.cosA > 0 ? x + t : x + w - t);
    const gy = (t) => (cam.sinA > 0 ? y + t : y + d - t);
    const W = (u, v, z = 0) => (alongX ? [gx(u), gy(v), z] : [gx(v), gy(u), z]);
    const R = (u, v, lu, lv, r = 0) => {
      const [ax, ay] = W(u, v);
      const [bx, by] = W(u + lu, v + lv);
      return { x: Math.min(ax, bx), y: Math.min(ay, by), w: Math.abs(bx - ax), d: Math.abs(by - ay), r };
    };
    const T = (u, v, z) => at(W(u, v, z));
    return { len, wid, alongX, W, R, T };
  }

  /* ---------- suku cadang bersama ---------- */

  const slab = (F, u, v, lu, lv, z, h, o = {}) =>
    S(k.slabOf(F.R(u, v, lu, lv, o.r ?? 0), z, h, P, o.r ? 3 : 1, o.bevel ?? 0), { tone: o.tone ?? 'mid', className: o.className });
  const cyl = (F, u, v, r, z, h, o = {}) => {
    const [cx, cy] = F.W(u, v);
    return S(k.cylinder(cx, cy, r, z, h, P, o.steps ?? 14, o.bevel ?? 0), { tone: o.tone ?? 'mid', className: o.className, crease: o.crease });
  };
  /** Pelat miring sepanjang u: tinggi za di u0, zb di u1. */
  const ramp = (F, u0, u1, v0, v1, za, zb, t, o) => box8([
    F.W(u0, v0, za), F.W(u1, v0, zb), F.W(u1, v1, zb), F.W(u0, v1, za),
    F.W(u0, v0, za + t), F.W(u1, v0, zb + t), F.W(u1, v1, zb + t), F.W(u0, v1, za + t)], o);

  /** Lampu menara: hijau, kuning, merah. Warnanya diatur CSS dari status mesin line. */
  function tower(F, u, v, z) {
    return [
      cyl(F, u, v, 0.32, z, 1.4, { tone: 'mid', steps: 10, crease: 'none' }),
      cyl(F, u, v, 0.68, z + 1.4, 1, { tone: 'mid', className: 'iso-lamp iso-lamp-g', steps: 14 }),
      cyl(F, u, v, 0.68, z + 2.45, 1, { tone: 'mid', className: 'iso-lamp iso-lamp-a', steps: 14 }),
      cyl(F, u, v, 0.68, z + 3.5, 1, { tone: 'mid', className: 'iso-lamp iso-lamp-r', steps: 14 }),
      cyl(F, u, v, 0.5, z + 4.55, 0.3, { tone: 'lo', steps: 12 }),
    ].join('');
  }

  /** Sambungan pintu di muka depan: garis tegak dari bawah ke atas pintu. */
  function seams(F, us, z0, z1) {
    return Ln(us.map((u) => k.pathOf([F.T(u, F.wid, z0), F.T(u, F.wid, z1)])).join(''), { tone: 'lo' })
      + Dt(us.map((u) => F.T(u - 0.6, F.wid, (z0 + z1) / 2)), { size: 0.35, tone: 'mid' });
  }

  /** Kisi ventilasi di muka samping (u = len), celah tertutup. */
  function vents(F, z0, n) {
    const v0 = F.wid * 0.3;
    const v1 = F.wid * 0.7;
    const out = [];
    for (let i = 0; i < n; i++) out.push(k.pathOf([F.T(F.len, v0, z0 + i * 0.7), F.T(F.len, v1, z0 + i * 0.7)]));
    return Ln(out.join(''), { tone: 'lo' });
  }

  /** Label kode di muka depan, kalau muat. */
  function label(F, text, z) {
    if (!text) return '';
    const size = Math.min(2.6, (F.len * 0.85) / (text.length * 0.62));
    if (size < 1.3) return '';
    // Teks menyusuri muka depan, selalu dibaca dari kiri ke kanan di layar.
    const c = F.W(F.len / 2, F.wid, z);
    const e = sub(F.W(F.len / 2 + 1, F.wid, z), c);
    let sv = k.axisVector(P, e);
    if (sv[0] < 0) sv = sv.map((v) => -v);
    const dn = k.axisVector(P, [0, 0, -1]);
    const o = at(c);
    const r3 = (v) => Math.round(v * 1000) / 1000;
    const m = `matrix(${[sv[0], sv[1], dn[0], dn[1], o[0], o[1]].map(r3).join(' ')})`;
    return k.faceTextSvg(m, text, { size: Math.round(size * 10) / 10, tone: 'hi', anchor: 'middle' });
  }

  function tote(F, u, v, lu, lv, z, h = 2.4) {
    return slab(F, u, v, lu, lv, z, h, { tone: 'mid', bevel: 0.2 })
      + Ln(k.planOutline(F.R(u + 0.35, v + 0.35, lu - 0.7, lv - 0.7), z + h, P), { tone: 'lo' });
  }

  /* ---------- jenis ---------- */

  /** Rak alir (flow rack): empat tiang, lajur miring berroller, tote di atasnya. */
  function chute(F, o) {
    const { len, wid } = F;
    const p = 1.1;
    const H = wid < 3.2 ? 10 : 14;
    const n = H >= 14 && len > 8 ? 3 : 2;
    const drop = clamp(len * 0.08, 0.8, 2.6);
    const t = 0.45;
    const gap = (H - 3.5) / n;
    const post = (u, v) => slab(F, u, v, p, p, 0, H, { tone: 'mid' });
    const out = [post(0, 0), post(len - p, 0)];
    for (let i = 0; i < n; i++) {
      const zl = 2.4 + i * gap;
      const za = zl + drop;
      const zAt = (u) => za + ((u - p) / (len - 2 * p)) * (zl - za);
      out.push(ramp(F, p, len - p, 0.15, wid - 0.15, za, zl, t, { tone: 'mid' }));
      const roll = [];
      for (let u = p + 1.2; u < len - p - 0.4; u += 1.6) {
        roll.push(k.pathOf([F.T(u, 0.6, zAt(u) + t), F.T(u, wid - 0.6, zAt(u) + t)]));
      }
      out.push(Ln(roll.join(''), { tone: 'faint' }));
      // tote mengikuti kemiringan lajur
      const span = len - 2 * p;
      const m = clamp(Math.floor(span / 6), 1, 3);
      const tl = Math.min(5, span / m - 0.7);
      for (let j = 0; j < m; j++) {
        if (m > 1 && (i + j + (o.seed ?? 0)) % 4 === 3) continue;
        const u0 = p + 0.35 + j * (span / m);
        const u1 = u0 + tl;
        const h = Math.min(2.4, gap - t - 0.9);
        if (h < 1) continue;
        out.push(ramp(F, u0, u1, 0.75, wid - 0.75, zAt(u0) + t, zAt(u1) + t, h, { tone: 'mid' }));
      }
      out.push(ramp(F, p, len - p, wid - 0.55, wid - 0.15, za + t, zl + t, 0.7, { tone: 'lo' }));
    }
    out.push(post(0, wid - p), post(len - p, wid - p));
    // palang atas penyatu tiang depan, tempat papan nama
    out.push(slab(F, 0, wid - p, len, p, H - 1.2, 1.2, { tone: 'mid' }));
    return out.join('');
  }

  /** Meja kerja: empat kaki, rak bawah, daun meja. */
  function meja(F, o = {}) {
    const { len, wid } = F;
    const top = 7.6;
    const leg = 0.8;
    const out = [
      slab(F, 0.3, 0.3, leg, leg, 0, top, { tone: 'mid' }),
      slab(F, len - 0.3 - leg, 0.3, leg, leg, 0, top, { tone: 'mid' }),
      slab(F, 0.4, 0.4, len - 0.8, wid - 0.8, 2.2, 0.4, { tone: 'lo' }),
      slab(F, 0.3, wid - 0.3 - leg, leg, leg, 0, top, { tone: 'mid' }),
      slab(F, len - 0.3 - leg, wid - 0.3 - leg, leg, leg, 0, top, { tone: 'mid' }),
      slab(F, 0, 0, len, wid, top, 0.6, { tone: 'mid', bevel: 0.15 }),
    ];
    if (!o.kosong && len > 6) out.push(tote(F, len * 0.62, wid * 0.2, Math.min(4, len * 0.25), Math.min(3, wid * 0.55), top + 0.6, 1.8));
    return out.join('');
  }

  /** Meja assy: meja + rangka belakang berak tote kecil, lampu, dan jig di daun meja. */
  function assy(F) {
    const { len, wid } = F;
    const z = 8.2;
    const out = [meja(F, { kosong: true })];
    out.push(slab(F, 0.4, 0.3, 0.7, 0.7, z, 8.4, { tone: 'mid' }), slab(F, len - 1.1, 0.3, 0.7, 0.7, z, 8.4, { tone: 'mid' }));
    out.push(slab(F, 0.4, 0.3, len - 0.8, 1.8, z + 3.8, 0.35, { tone: 'lo' }));
    const bins = Math.max(2, Math.floor((len - 2) / 2.6));
    for (let i = 0; i < bins; i++) {
      const u = 1.2 + i * ((len - 2.4) / bins);
      out.push(tote(F, u, 0.4, (len - 2.4) / bins - 0.4, 1.5, z + 4.15, 1.1));
    }
    out.push(slab(F, 0.4, 0.3, len - 0.8, 0.9, z + 7.5, 0.5, { tone: 'mid' }));
    out.push(slab(F, 1.2, 0.5, len - 2.4, 0.6, z + 7.1, 0.4, { tone: 'hi', className: 'iso-terang' }));
    const ju = len * 0.3;
    out.push(slab(F, ju, wid * 0.45, Math.min(5, len * 0.35), wid * 0.32, z, 1, { tone: 'mid', bevel: 0.2 }));
    out.push(cyl(F, ju + 1, wid * 0.61, 0.4, z + 1, 1.2, { tone: 'hi', steps: 10 }), cyl(F, ju + Math.min(5, len * 0.35) - 1, wid * 0.61, 0.4, z + 1, 1.2, { tone: 'hi', steps: 10 }));
    return out.join('');
  }

  /** Meja inspeksi: panel cahaya di belakang, lampu kaca pembesar. */
  function inspeksi(F) {
    const { len, wid } = F;
    const z = 8.2;
    const out = [meja(F, { kosong: true })];
    out.push(slab(F, 0.6, 0.3, len - 1.2, 0.6, z, 7, { tone: 'hi', className: 'iso-terang' }));
    const lu = len * 0.72;
    const lv = wid * 0.5;
    out.push(cyl(F, lu, lv, 1, z, 0.45, { tone: 'lo' }), cyl(F, lu, lv, 0.25, z + 0.45, 5, { tone: 'mid', steps: 8, crease: 'none' }));
    out.push(cyl(F, lu, lv, 1.5, z + 5.45, 0.7, { tone: 'hi', bevel: 0.15 }));
    out.push(Ln(k.ring(...F.W(lu, lv).slice(0, 2), 1, z + 6.15, P, 20), { tone: 'mid' }));
    return out.join('');
  }

  /** Conveyor sabuk: kaki berpasangan, rel samping, sabuk berroller, kotak motor. */
  function conveyor(F, o = {}) {
    const { len, wid } = F;
    const zb = 6.9;
    const out = [];
    const stations = [];
    for (let u = 0.6; u < len - 1.2; u += 12) stations.push(u);
    stations.push(len - 1.4);
    for (const u of stations) out.push(slab(F, u, 0.3, 0.8, 0.8, 0, zb - 0.4, { tone: 'mid' }));
    if (!o.kosong) out.push(slab(F, 1.6, wid * 0.3, Math.min(3, len * 0.2), wid * 0.4, 3.2, 2.6, { tone: 'lo' }));
    out.push(slab(F, 0, 0, len, 0.6, zb - 0.6, 1.9, { tone: 'mid' }));
    out.push(slab(F, 0, 0.6, len, wid - 1.2, zb - 0.6, 0.9, { tone: 'lo' }));
    const roll = [];
    for (let u = 0.9; u < len - 0.4; u += 2) roll.push(k.pathOf([F.T(u, 0.6, zb + 0.3), F.T(u, wid - 0.6, zb + 0.3)]));
    out.push(Ln(roll.join(''), { tone: 'faint' }));
    if (!o.kosong && wid > 2.6) {
      /*
       * Tote hanyut mengikuti sabuk. Gerak menyusuri lantai arah layarnya beda
       * tiap sudut pandang, jadi pergeseran layar untuk sepanjang jalurnya
       * dihitung di sini (--dx/--dy) dan CSS tinggal memakainya; satu aturan
       * animasi tetap benar di keempat arah. Jaraknya berhenti sebelum ujung
       * sabuk supaya tote tidak melayang keluar.
       */
      const [ux, uy] = k.axisVector(P, sub(F.W(1, 0, 0), F.W(0, 0, 0)));
      const r2 = (v) => Math.round(v * 100) / 100;
      for (let u = len * 0.25; u < len - 3; u += Math.max(12, len * 0.4)) {
        const tl = Math.min(3.4, wid * 1.2);
        const jalan = Math.min(10, len - 1.2 - u - tl);
        const g = tote(F, u, 0.9, tl, wid - 1.8, zb + 0.3, 2);
        out.push(jalan > 1.5 ? `<g class="iso-hanyut" style="--dx:${r2(ux * jalan)};--dy:${r2(uy * jalan)}">${g}</g>` : g);
      }
    }
    for (const u of stations) out.push(slab(F, u, wid - 1.1, 0.8, 0.8, 0, zb - 0.4, { tone: 'mid' }));
    out.push(slab(F, 0, wid - 0.6, len, 0.6, zb - 0.6, 1.9, { tone: 'mid' }));
    return out.join('');
  }

  /** Press rangka C: kabinet, tiang belakang, kepala, ram, die, tombol dua tangan, tirai cahaya. */
  function press(F, o) {
    const { len, wid } = F;
    const out = [slab(F, 0, 0, len, wid, 0, 7, { tone: 'mid', bevel: 0.4 })];
    out.push(seams(F, [len / 3, (len * 2) / 3], 0.8, 6.2));
    out.push(vents(F, 1.6, 4));
    out.push(slab(F, len * 0.25, 0.2, len * 0.5, wid * 0.36, 7, 12, { tone: 'mid', bevel: 0.3 }));
    out.push(slab(F, len * 0.3, wid * 0.42, len * 0.4, wid * 0.36, 7, 1.4, { tone: 'lo', bevel: 0.2 }));
    // ram: satu-satunya bagian press yang bergerak; CSS menaik-turunkannya (iso-ram)
    out.push(cyl(F, len / 2, wid * 0.6, clamp(Math.min(len, wid) * 0.12, 0.6, 1.5), 10.6, 5.4, { tone: 'hi', className: 'iso-ram' }));
    out.push(slab(F, len * 0.22, 0.2, len * 0.56, wid * 0.76, 16, 3.4, { tone: 'mid', bevel: 0.4 }));
    out.push(Ln(k.planOutline(F.R(len * 0.22 + 0.8, 1, len * 0.56 - 1.6, wid * 0.76 - 1.6), 19.4, P), { tone: 'faint' }));
    out.push(slab(F, 0.4, wid - 1, 0.6, 0.6, 7, 7, { tone: 'lo' }), slab(F, len - 1, wid - 1, 0.6, 0.6, 7, 7, { tone: 'lo' }));
    out.push(cyl(F, len * 0.3, wid - 1.4, 0.55, 7, 0.5, { tone: 'mid', className: 'iso-tombol-go', steps: 12 }));
    out.push(cyl(F, len * 0.7, wid - 1.4, 0.55, 7, 0.5, { tone: 'mid', className: 'iso-tombol-go', steps: 12 }));
    out.push(cyl(F, len / 2, wid - 1.2, 0.7, 7, 0.6, { tone: 'mid', className: 'iso-tombol-stop', steps: 12 }));
    out.push(tower(F, len * 0.3, 1.2, 19.4));
    out.push(label(F, o.kode, 4.4));
    return out.join('');
  }

  /** Sel otomasi: kabinet bawah, rangka berkaca, unit kerja di dalam, HMI, lampu menara. */
  function mesin(F, o) {
    const { len, wid } = F;
    const zt = 8;
    const H = 18;
    const pst = 0.7;
    const out = [slab(F, 0, 0, len, wid, 0, zt, { tone: 'mid', bevel: 0.4 })];
    out.push(seams(F, [len / 3, (len * 2) / 3], 0.8, zt - 0.8));
    out.push(vents(F, 2, 5));
    out.push(slab(F, 0.2, 0.2, pst, pst, zt, H - zt, { tone: 'mid' }), slab(F, len - 0.2 - pst, 0.2, pst, pst, zt, H - zt, { tone: 'mid' }));
    // unit kerja: rel belakang, kereta, silinder tegak, meja putar
    out.push(slab(F, len * 0.15, wid * 0.22, len * 0.7, 1.1, zt, 1.2, { tone: 'lo' }));
    out.push(slab(F, len * 0.42, wid * 0.16, len * 0.18, 2.2, zt + 1.2, 1.4, { tone: 'mid', bevel: 0.2 }));
    out.push(cyl(F, len * 0.51, wid * 0.3, 0.55, zt + 2.6, 5.2, { tone: 'hi', steps: 12, className: 'iso-ram' }));
    out.push(cyl(F, len * 0.5, wid * 0.6, clamp(Math.min(len, wid) * 0.16, 1, 2.6), zt, 1.2, { tone: 'mid', steps: 22 }));
    out.push(cyl(F, len * 0.5, wid * 0.6, 0.6, zt + 1.2, 1, { tone: 'hi', steps: 12 }));
    out.push(slab(F, 0.4, wid - 0.5, len - 0.8, 0.3, zt + 0.5, H - zt - 1, { tone: 'lo', className: 'iso-kaca' }));
    out.push(slab(F, 0.2, wid - 0.2 - pst, pst, pst, zt, H - zt, { tone: 'mid' }), slab(F, len - 0.2 - pst, wid - 0.2 - pst, pst, pst, zt, H - zt, { tone: 'mid' }));
    out.push(slab(F, 0, 0, len, wid, H, 0.8, { tone: 'mid', bevel: 0.25 }));
    out.push(slab(F, len * 0.68, wid - 0.15, Math.min(3.2, len * 0.26), 0.5, zt + 3, 3.2, { tone: 'hi', className: 'iso-layar' }));
    out.push(tower(F, 1, 1, H + 0.8));
    out.push(label(F, o.kode, 5));
    return out.join('');
  }

  /** CNC: kabin besar, pintu geser berjendela, panel kontrol, lampu menara. */
  function cnc(F, o) {
    const { len, wid } = F;
    const bw = wid * 0.86;
    const out = [slab(F, 0, 0, len, bw + 0.3, 0, 1, { tone: 'lo' })];
    out.push(slab(F, 0.3, 0.2, len - 0.6, bw - 0.2, 1, 16.5, { tone: 'mid', bevel: 0.8 }));
    out.push(Ln(k.planOutline(F.R(1.4, 1.2, len - 2.8, bw - 2.4, 1), 17.5, P, 4), { tone: 'faint' }));
    out.push(slab(F, len * 0.08, bw, len * 0.56, 0.35, 2, 13, { tone: 'mid' }));
    out.push(slab(F, len * 0.15, bw + 0.35, len * 0.42, 0.15, 7, 6.5, { tone: 'lo', className: 'iso-kaca-pekat' }));
    out.push(slab(F, len * 0.3, bw + 0.35, len * 0.12, 0.3, 4.5, 0.6, { tone: 'hi' }));
    out.push(slab(F, len * 0.7, bw, len * 0.22, 0.9, 8, 7, { tone: 'hi', bevel: 0.2 }));
    out.push(Dt([F.T(len * 0.76, bw + 0.9, 10), F.T(len * 0.81, bw + 0.9, 10), F.T(len * 0.86, bw + 0.9, 10)], { size: 0.45, tone: 'mid' }));
    out.push(slab(F, len * 0.73, bw + 0.9, len * 0.16, 0.15, 11.2, 2.8, { tone: 'lo', className: 'iso-layar' }));
    out.push(tower(F, len - 1.6, 1.2, 17.5));
    out.push(label(F, o.kode === 'MM' ? '' : o.kode, 1.6));
    return out.join('');
  }

  /** Tester: kabinet, fixture berpenjepit, panel monitor di belakang, lampu menara. */
  function tester(F, o) {
    const { len, wid } = F;
    const zt = 8;
    const out = [slab(F, 0, 0, len, wid, 0, zt, { tone: 'mid', bevel: 0.4 })];
    out.push(seams(F, [len / 2], 0.8, zt - 0.8));
    out.push(slab(F, 0.2, 0.2, len - 0.4, Math.max(1.2, wid * 0.24), zt, 8.5, { tone: 'mid', bevel: 0.3 }));
    out.push(slab(F, len * 0.18, Math.max(1.2, wid * 0.24) + 0.2, len * 0.64, 0.2, zt + 3.4, 4.4, { tone: 'lo', className: 'iso-layar' }));
    out.push(slab(F, len * 0.25, wid * 0.5, len * 0.5, wid * 0.32, zt, 1.2, { tone: 'lo', bevel: 0.2 }));
    out.push(slab(F, len * 0.38, wid * 0.55, len * 0.24, wid * 0.2, zt + 1.2, 1, { tone: 'hi', bevel: 0.15 }));
    out.push(cyl(F, len * 0.5, wid * 0.65, 0.5, zt + 2.2, 2.6, { tone: 'mid', steps: 12, className: 'iso-ram' }));
    out.push(cyl(F, len * 0.3, wid - 1, 0.5, zt, 0.4, { tone: 'mid', className: 'iso-tombol-go', steps: 12 }));
    out.push(cyl(F, len * 0.7, wid - 1, 0.5, zt, 0.4, { tone: 'mid', className: 'iso-tombol-go', steps: 12 }));
    out.push(tower(F, len - 1.2, 0.9, zt + 8.5));
    out.push(label(F, o.kode, 4.6));
    return out.join('');
  }

  /** Bin/tote bertumpuk, atau troli. */
  function box(F, o) {
    const { len, wid } = F;
    if (/troll/i.test(o.nama)) {
      const out = [];
      for (const [u, v] of [[0.8, 0.8], [len - 0.8, 0.8]]) out.push(cyl(F, u, v, 0.6, 0, 1.2, { tone: 'lo', steps: 10 }));
      out.push(slab(F, 0, 0, len, wid, 1.2, 0.6, { tone: 'mid' }));
      out.push(slab(F, 0.2, 0.2, 0.5, 0.5, 1.8, 7, { tone: 'mid' }));
      out.push(tote(F, 0.9, 0.5, len - 1.4, wid - 1, 1.8, 3));
      for (const [u, v] of [[0.8, wid - 0.8], [len - 0.8, wid - 0.8]]) out.push(cyl(F, u, v, 0.6, 0, 1.2, { tone: 'lo', steps: 10 }));
      out.push(slab(F, 0.2, wid - 0.7, 0.5, 0.5, 1.8, 7, { tone: 'mid' }));
      out.push(slab(F, 0.2, 0.2, 0.5, wid - 0.4, 8.8, 0.5, { tone: 'mid' }));
      return out.join('');
    }
    const h = clamp(Math.min(len, wid) * 0.7, 1.6, 3.2);
    return tote(F, 0, 0, len, wid, 0, h) + (len > 2.5 && wid > 2.5 ? tote(F, 0.2, 0.2, len - 0.4, wid - 0.4, h + 0.1, h) : '');
  }

  /** Lemari panel listrik. */
  function panel(F) {
    const { len, wid } = F;
    const H = 17;
    return [
      slab(F, 0, 0, len, wid, 0, 1, { tone: 'lo' }),
      slab(F, 0.15, 0.15, len - 0.3, wid - 0.3, 1, H, { tone: 'mid', bevel: 0.3 }),
      Ln(k.pathOf([F.T(len / 2, F.wid - 0.15, 1.6), F.T(len / 2, F.wid - 0.15, H + 0.4)]), { tone: 'lo' }),
      Dt([F.T(len / 2 - 0.6, F.wid - 0.15, H * 0.55)], { size: 0.4, tone: 'hi' }),
      vents(F, 2.4, 4),
    ].join('');
  }

  /** Robot lengan: alas, turret, lengan atas, lengan bawah, pergelangan. */
  function robot(F) {
    const { len, wid } = F;
    const cu = len / 2;
    const cv = wid / 2;
    const r = Math.min(len, wid) / 2;
    const out = [
      cyl(F, cu, cv, r * 0.95, 0, 1.2, { tone: 'lo', steps: 24 }),
      cyl(F, cu, cv, r * 0.6, 1.2, 3, { tone: 'mid', steps: 22, bevel: 0.2 }),
      cyl(F, cu, cv, r * 0.42, 4.2, 1.6, { tone: 'mid', steps: 18 }),
    ];
    const a = 0.7;
    const b0 = [cu, cv, 5.4];
    const b1 = [cu - r * 0.2, cv + r * 0.45, 12.5];
    const b2 = [cu + r * 0.15, cv + r * 1.05, 10.2];
    const limb = (p, q) => box8([
      F.W(p[0] - a, p[1] - a, p[2]), F.W(p[0] + a, p[1] - a, p[2]), F.W(q[0] + a, q[1] - a, q[2]), F.W(q[0] - a, q[1] - a, q[2]),
      F.W(p[0] - a, p[1] + a, p[2] + 0.1), F.W(p[0] + a, p[1] + a, p[2] + 0.1), F.W(q[0] + a, q[1] + a, q[2] + 0.1), F.W(q[0] - a, q[1] + a, q[2] + 0.1)],
    { tone: 'mid' });
    // alas dan turret diam; sisanya satu rakitan yang diayunkan CSS (iso-robot-lengan)
    out.push('<g class="iso-robot-lengan">',
      limb(b0, b1),
      cyl(F, b1[0], b1[1], 1, b1[2] - 0.6, 1.4, { tone: 'hi', steps: 14 }),
      limb(b1, b2),
      cyl(F, b2[0], b2[1], 0.7, b2[2] - 1.6, 1.6, { tone: 'hi', steps: 12 }),
      '</g>');
    return out.join('');
  }

  const BUILD = { chute, meja, assy, inspeksi, conveyor, press, mesin, cnc, tester, box, panel, robot };

  return {
    jenis: Object.keys(BUILD),
    /**
     * @param {string} jenis
     * @param {{x,y,w,d}} rect  tapak di dunia
     * @param {{nama?:string, kode?:string, seed?:number}} o
     */
    bangun(jenis, rect, o = {}) {
      const F = frame(rect, jenis === 'robot' ? 0.2 : 0.5);
      if (F.len < 1.2 || F.wid < 1.2) return '';
      return BUILD[jenis](F, o);
    },
    conveyor: (rect, o) => conveyor(frame(rect, 0.3), o),
  };
}
