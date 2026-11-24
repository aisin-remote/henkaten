import * as k from './kit/iso-kit.mjs';

export function worker(P) {
  // Improve readability at normal zoom while keeping the feet on the same POS.
  P = { ...P, scale: P.scale * 1.15 };
  const navy = '#345373', trousers = '#293e58', skin = '#c69779', boot = '#303944', helmet = '#2585c9';
  const cross = (a, b) => [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]];
  const subtract = (a, b) => a.map((value, i) => value - b[i]);
  const center = (points) => [0, 1, 2].map(i => points.reduce((sum, point) => sum + point[i], 0) / points.length);
  const light = [-.35, -.45, .82];
  const shade = (color, normal) => {
    const length = Math.hypot(...normal) || 1;
    const intensity = .74 + .32 * Math.max(-.5, normal.reduce((sum, value, i) => sum + value / length * light[i], 0));
    return '#' + color.slice(1).match(/../g).map(channel => Math.min(255, Math.round(parseInt(channel, 16) * intensity)).toString(16).padStart(2, '0')).join('');
  };
  const mesh = (faces, color, className = '') => {
    const visible = faces.map(points => ({ points, normal: cross(subtract(points[1], points[0]), subtract(points[2], points[0])) }))
      .filter(face => k.depthOf(face.normal, P) > 0)
      .sort((a, b) => k.depthOf(center(a.points), P) - k.depthOf(center(b.points), P));
    return `<g${className ? ` class="${className}"` : ''}>` + visible.map(({ points, normal }) => {
      const fill = shade(color, normal);
      return `<path fill="${fill}" stroke="${fill}" stroke-width=".08" d="${k.pathOf(points.map(point => k.iso(point, P)), true)}"/>`;
    }).join('') + '</g>';
  };
  // Tapered cross-sections give shoulders, knees and the helmet a human silhouette.
  const loft = (sections, color, className = '', steps = 12) => {
    const rings = sections.map(([x, y, z, rx, ry]) => Array.from({ length: steps }, (_, i) => {
      const angle = i / steps * Math.PI * 2;
      return [x + Math.cos(angle) * rx, y + Math.sin(angle) * ry, z];
    }));
    const faces = [rings[0].slice().reverse(), rings[rings.length - 1]];
    for (let j = 0; j < rings.length - 1; j++) {
      for (let i = 0; i < steps; i++) {
        const next = (i + 1) % steps;
        faces.push([rings[j][i], rings[j][next], rings[j + 1][next], rings[j + 1][i]]);
      }
    }
    return mesh(faces, color, className);
  };
  const farFirst = (sides) => [...sides].sort((a, b) => k.depthOf([a, 0, 0], P) - k.depthOf([b, 0, 0], P));
  const surface = (points, color) => mesh([points], color);
  const parts = [
    `<path fill="#111820" opacity=".18" d="${k.onTop(k.circleRing(0, 0, 2.6, 24).map(([x, y]) => [x, y * .7]), .03, P, true)}"/>`,
    `<path class="iso-vest" fill="none" opacity=".85" d="${k.onTop(k.circleRing(0, 0, 2.9, 24).map(([x, y]) => [x, y * .72]), .04, P, true)}"/>`,
  ];
  for (const [i, side] of farFirst([-1, 1]).entries()) {
    const x = side * .88;
    const sole = loft([[x, .45, .1, .73, 1.35], [x, .45, .38, .76, 1.37]], '#20272e');
    const shoe = loft([[x, .46, .38, .75, 1.3], [x, .26, .72, .7, 1.15], [x, -.05, 1.15, .57, .68]], boot);
    const leg = loft([[x, -.05, .95, .54, .56], [x, 0, 2.2, .53, .56], [x, .1, 4.5, .62, .63],
      [x * .88, 0, 6.2, .68, .7], [x * .82, -.02, 8.65, .77, .78]], trousers);
    parts.push(`<g class="iso-kaki iso-kaki-${i ? 'a' : 'b'}">${sole}${shoe}${leg}</g>`);
  }
  const arm = (side, name) => {
    const x = side * 2;
    const sleeve = loft([[x * 1.16, .45, 10.5, .47, .5], [x * 1.2, .18, 11.35, .55, .58],
      [x, 0, 12.65, .63, .66], [x * .87, 0, 12.95, .45, .48]], navy);
    const cuff = loft([[x * 1.16, .48, 10.45, .48, .51], [x * 1.16, .44, 10.65, .5, .53]], '#aebdca');
    const forearm = loft([[x * 1.05, 1.65, 9.45, .3, .33], [x * 1.2, 1, 9.8, .39, .42],
      [x * 1.16, .48, 10.5, .43, .46]], skin);
    const hand = loft([[x * 1.01, 1.93, 9.12, .23, .31], [x * 1.03, 1.84, 9.35, .32, .42],
      [x * 1.05, 1.65, 9.65, .28, .3]], skin);
    return `<g class="iso-lengan iso-lengan-${name}">${sleeve}${cuff}${forearm}${hand}</g>`;
  };
  const [far, near] = farFirst([-1, 1]);
  parts.push(arm(far, 'b'));
  parts.push(loft([[0, 0, 7.95, 1.42, .83], [0, 0, 8.8, 1.56, .92]], trousers));
  parts.push(loft([[0, 0, 8.5, 1.5, .9], [0, 0, 8.85, 1.55, .93]], '#252e3a'));
  parts.push(loft([[0, 0, 8.85, 1.55, .94], [0, -.03, 9.65, 1.4, .91], [0, -.04, 11.5, 1.66, 1.02],
    [0, -.03, 12.6, 1.98, .95], [0, 0, 13, 1.65, .81], [0, 0, 13.2, .66, .57]], navy, 'iso-uniform'));
  for (const side of [-1, 1]) {
    const x = side * .83;
    parts.push(surface([[x - .42, .94, 11.25], [x + .42, .94, 11.25], [x + .42, .94, 12.05], [x - .42, .94, 12.05]].reverse(), '#406181'));
    parts.push(surface([[x - .43, .96, 11.88], [x + .43, .96, 11.88], [x + .43, .96, 12.05], [x - .43, .96, 12.05]].reverse(), '#a4b7c5'));
  }
  parts.push(surface([[-.1, 1.03, 9.15], [.1, 1.03, 9.15], [.1, 1.03, 12.7], [-.1, 1.03, 12.7]].reverse(), '#243b55'));
  parts.push(arm(near, 'a'));
  parts.push(loft([[0, 0, 12.85, .45, .42], [0, 0, 13.9, .46, .43]], skin));
  parts.push(loft([[0, .02, 13.7, .46, .48], [0, .04, 14, .68, .63], [0, 0, 14.75, .84, .73],
    [0, -.03, 15.35, .74, .66], [0, -.03, 15.55, .49, .48]], skin, 'iso-head'));
  parts.push(surface([[-.19, .72, 14.35], [.19, .72, 14.35], [0, .94, 14.55], [0, .72, 14.85]], skin));
  parts.push(loft([[0, -.03, 15.12, 1.09, 1.06], [0, -.03, 15.32, 1.12, 1.08]], helmet, 'iso-helmet-brim', 16));
  parts.push(loft([[0, -.08, 15.3, .93, .84], [0, -.08, 15.65, .93, .84], [0, -.08, 16.05, .76, .7],
    [0, -.08, 16.35, .43, .41], [0, -.08, 16.5, .08, .08]], helmet, 'iso-helmet', 16));
  return `<g class="iso-worker">${parts.join('')}</g>`;
}
