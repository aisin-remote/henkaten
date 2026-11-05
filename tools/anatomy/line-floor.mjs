// Offline build: equipment footprints come from the source plans, not a generic scene.
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import * as k from './kit/iso-kit.mjs';
import { worker } from './worker.mjs';

const HERE = dirname(fileURLToPath(import.meta.url));
const ROOT = join(HERE, '../..');
const P = { origin: [0, 0], scale: 2, azimuth: 45, elevation: 38 };
const AX = k.axisVector(P, [1, 0, 0]);
const AY = k.axisVector(P, [0, 1, 0]);
const Z = k.iso([0, 0, 1], P)[1];
const at = point => k.iso(point, P);
const round = number => Math.round(number * 1000) / 1000;
const layouts = JSON.parse(readFileSync(join(HERE, 'layouts.json'), 'utf8'));
const output = {};

for (const [photo, layout] of Object.entries(layouts)) {
  const worldWidth = 200, worldDepth = worldWidth * layout.height / layout.width;
  const floor = ([x, y], z = 0) => [(x - .5) * worldWidth, (y - .5) * worldDepth, z];
  const camera = k.cameraOf(P);
  const objects = layout.objects.map((object, index) => {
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
    return { id: index, sourceBounds: object.bounds, topPath, sides, height,
      depth: k.depthOf(center, P),
      textureMatrix: [AX[0] * worldWidth / layout.width, AX[1] * worldWidth / layout.width,
        AY[0] * worldDepth / layout.height, AY[1] * worldDepth / layout.height,
        ...at([-worldWidth / 2, -worldDepth / 2, height])].map(round),
      screenPoints: rings.flatMap(ring => ring.flatMap(([x, y]) => [at([x, y, 0]), at([x, y, height])])) };
  });
  output[photo] = { sha256: layout.sha256, width: layout.width, height: layout.height,
    worldWidth, worldDepth, ax: AX, ay: AY, z: Z,
    textureMatrix: [AX[0] * worldWidth / layout.width, AX[1] * worldWidth / layout.width,
      AY[0] * worldDepth / layout.height, AY[1] * worldDepth / layout.height,
      ...at([-worldWidth / 2, -worldDepth / 2, 0])].map(round), objects };
}

mkdirSync(join(ROOT, 'resources/maps'), { recursive: true });
for (const [photo, layout] of Object.entries(output)) {
  writeFileSync(join(ROOT, 'resources/maps', photo.replace(/\.png$/i, '.json')), JSON.stringify(layout));
}
writeFileSync(join(ROOT, 'resources/maps/worker.svg'), worker(P));
const css = k.ISO_CSS.replace('.iso[data-theme="light"]{', '.iso{').replace(/^\.iso\{/, ":root[data-theme='dark'] .iso{");
writeFileSync(join(ROOT, 'public/css/anatomy-iso.css'), css + `
.line-map-iso .iso-svg{width:100%;max-height:52vh;min-height:240px;overflow:hidden}
.iso-floor{fill:var(--c-surface,#f5f5f2);stroke:var(--c-line,#d8d8d3);stroke-width:1}
.iso-denah{opacity:.2}
.iso-equipment-top{fill:#fff;stroke:var(--anatomy-mid);stroke-width:.65}
.iso-equipment-side{stroke:var(--anatomy-mid);stroke-width:.4;stroke-linejoin:round}
.iso-man .iso-vest{stroke:var(--c-ok,#30a46c);stroke-width:1.1}
.iso-man[data-st="henkaten"] .iso-vest{stroke:var(--c-warn,#e5a000)}
.iso-man[data-st="stop"] .iso-vest,.iso-man[data-st="off"] .iso-vest{stroke:var(--c-ng,#e5484d)}
.iso-man[data-hadir="0"]{opacity:.45}
.iso-note{display:block;margin-top:8px;color:var(--c-ink-muted,#777);font-size:11px;line-height:1.5}
.map-switch button:disabled{opacity:.45;cursor:not-allowed}
@media(max-width:560px){.line-map-iso .iso-svg{min-height:180px}}
`);
console.log(`${Object.keys(output).length} floorplans, ${Object.values(output).reduce((sum, item) => sum + item.objects.length, 0)} source footprints; no runtime build needed.`);
