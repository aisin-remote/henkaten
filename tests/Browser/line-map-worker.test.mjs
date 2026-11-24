import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { worker } from '../../tools/anatomy/worker.mjs';

for (const [direction, azimuth] of [45, 135, 225, 315].entries()) {
  test(`operator direction ${direction} fits the existing hit target and ships the current model`, () => {
    const svg = worker({ origin: [0, 0], scale: 2, azimuth, elevation: 38 });
    const suffix = direction ? `@${direction}` : '';
    assert.equal(readFileSync(new URL(`../../resources/maps/worker${suffix}.svg`, import.meta.url), 'utf8'), svg);
    assert.ok(Buffer.byteLength(svg) < 45000, 'each operator should remain a small inline vector');
    assert.doesNotMatch(svg, /NaN|Infinity|<script|<image/);
    for (const [, path] of svg.matchAll(/ d="([^"]+)"/g)) {
      const coordinates = path.match(/-?\d+(?:\.\d+)?/g).map(Number);
      for (let i = 0; i < coordinates.length; i += 2) {
        assert.ok(Math.abs(coordinates[i]) <= 9, 'width exceeds the operator click target');
        assert.ok(coordinates[i + 1] >= -38 && coordinates[i + 1] <= 6, 'operator could be clipped');
      }
    }
    for (const part of ['iso-lengan-a', 'iso-lengan-b', 'iso-kaki-a', 'iso-kaki-b']) {
      assert.ok(svg.includes(part), `missing animation assembly ${part}`);
    }
    const helmet = svg.match(/<g class="iso-helmet">([\s\S]*?)<\/g>/)[1];
    for (const [, hex] of helmet.matchAll(/fill="#([a-f\d]{6})"/g)) {
      const [red, green, blue] = hex.match(/../g).map(value => parseInt(value, 16));
      assert.ok(blue > green && green > red, 'helmet must stay blue in every view');
    }
  });
}
