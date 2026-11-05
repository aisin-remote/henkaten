import * as k from './kit/iso-kit.mjs';

export function worker(P) {
  const S = (geometry, style) => k.solidSvg(geometry, style);
  const L = (path, style) => k.lineSvg(path, style);
  const torso = { x: -2.4, y: -1.5, w: 4.8, d: 3, r: 1.2 };
  const parts = [];
  for (const x of [-1.9, .3]) parts.push(S(k.slabOf({ x, y: -1.2, w: 1.6, d: 2.8, r: .7 }, 0, 1.2, P, 3), { tone: 'lo' }));
  for (const x of [-1.1, 1.1]) parts.push(S(k.cylinder(x, 0, .85, 1.2, 6.2, P, 16), { tone: 'mid' }));
  parts.push(S(k.slabOf(torso, 7.4, 5.6, P, 6, .5), { tone: 'hi' }));
  for (const z of [10.6, 11.7]) parts.push(L(k.planOutline(k.insetPlan(torso, .15), z, P, 6), { className: 'iso-vest', tone: 'lit' }));
  for (const x of [-2.75, 2.75]) parts.push(S(k.cylinder(x, 0, .7, 8.2, 5.1, P, 14), { tone: 'mid' }));
  parts.push(S(k.slabOf({ x: -2.95, y: -1.75, w: 5.9, d: 3.5, r: 1.5 }, 13, 1, P, 6), { tone: 'mid' }));
  parts.push(S(k.cylinder(0, 0, .78, 14, .8, P, 14), { tone: 'mid' }));
  parts.push(S(k.cylinder(0, 0, 1.5, 14.8, 1.5, P, 22), { tone: 'hi' }));
  parts.push(S(k.cylinder(0, 0, 2.05, 16.1, .45, P, 24), { tone: 'mid' }));
  parts.push(S(k.cylinder(0, 0, 1.6, 16.55, .45, P, 22), { tone: 'mid' }));
  parts.push(L(k.lineOnTop([-1.6, 0], [1.6, 0], 17, P), { tone: 'lo' }));
  return parts.join('');
}
