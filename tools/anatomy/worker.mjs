import * as k from './kit/iso-kit.mjs';

export function worker(P) {
  const S = (geometry, style) => k.solidSvg(geometry, style);
  const L = (path, style) => k.lineSvg(path, style);
  const torso = { x: -2.4, y: -1.5, w: 4.8, d: 3, r: 1.2 };
  const parts = [];
  // pasangan kiri/kanan: yang jauh dari kamera digambar dulu (berlaku di 4 arah)
  const jauhDulu = (xs) => [...xs].sort((a, b) => k.depthOf([a, 0, 0], P) - k.depthOf([b, 0, 0], P));
  // Sepatu + tungkainya satu rakitan per sisi (iso-kaki): langkahnya diangkat
  // CSS, dan sepatu tidak boleh ketinggalan di lantai saat kakinya naik.
  const sepatu = (x) => S(k.slabOf({ x: x - .8, y: -1.2, w: 1.6, d: 2.8, r: .7 }, 0, 1.2, P, 3), { tone: 'lo' });
  const tungkai = (x) => S(k.cylinder(x, 0, .85, 1.2, 6.2, P, 16), { tone: 'mid' });
  jauhDulu([-1.1, 1.1]).forEach((x, i) => parts.push(`<g class="iso-kaki iso-kaki-${i ? 'a' : 'b'}">${sepatu(x)}${tungkai(x)}</g>`));
  // lengan jauh di belakang badan, lengan dekat di depannya
  const [lenganJauh, lenganDekat] = jauhDulu([-2.75, 2.75]);
  // nama kelas lengan dipakai animasi "sedang bekerja" (lihat ISO_CSS di line-floor.mjs)
  const lengan = (x, sisi) => S(k.cylinder(x, 0, .7, 8.2, 5.1, P, 14), { tone: 'mid', className: 'iso-lengan iso-lengan-'+sisi });
  parts.push(lengan(lenganJauh, 'b'));
  parts.push(S(k.slabOf(torso, 7.4, 5.6, P, 6, .5), { tone: 'hi' }));
  parts.push(lengan(lenganDekat, 'a'));
  for (const z of [10.6, 11.7]) parts.push(L(k.planOutline(k.insetPlan(torso, .15), z, P, 6), { className: 'iso-vest', tone: 'lit' }));
  parts.push(S(k.slabOf({ x: -2.95, y: -1.75, w: 5.9, d: 3.5, r: 1.5 }, 13, 1, P, 6), { tone: 'mid' }));
  parts.push(S(k.cylinder(0, 0, .78, 14, .8, P, 14), { tone: 'mid' }));
  parts.push(S(k.cylinder(0, 0, 1.5, 14.8, 1.5, P, 22), { tone: 'hi' }));
  parts.push(S(k.cylinder(0, 0, 2.05, 16.1, .45, P, 24), { tone: 'mid' }));
  parts.push(S(k.cylinder(0, 0, 1.6, 16.55, .45, P, 22), { tone: 'mid' }));
  parts.push(L(k.lineOnTop([-1.6, 0], [1.6, 0], 17, P), { tone: 'lo' }));
  return parts.join('');
}
