"""Extract equipment footprints from the existing floorplans; no images are modified.

Build-only dependency: Pillow. Run before line-floor.mjs when a floorplan changes.
Heights are illustrative; the source plans specify only horizontal footprints.
"""
from collections import deque
from hashlib import sha256
from pathlib import Path
import colorsys
import json
import re

from PIL import Image, ImageFilter

ROOT = Path(__file__).resolve().parents[2]
SOURCE = ROOT / "public/assets/images"


def trace(image_path):
    image = Image.open(image_path).convert("RGBA")
    white = Image.new("RGBA", image.size, "white")
    white.alpha_composite(image)
    sample = white.convert("RGB")
    sample.thumbnail((720, 480), Image.Resampling.NEAREST)
    width, height = sample.size
    # Keep one-pixel plan boundaries when reducing large images; otherwise
    # an enclosed chute can merge into the white background and disappear.
    barriers = white.convert("L").point(lambda p: 0 if p < 65 else 255)
    barriers = barriers.filter(ImageFilter.MinFilter(5)).resize(sample.size, Image.Resampling.NEAREST).tobytes()
    colors = sample.tobytes()
    categories = bytearray(width * height)
    for index in range(width * height):
        if barriers[index] == 0:
            continue
        r, g, b = colors[index * 3:index * 3 + 3]
        hi, lo = max(r, g, b), min(r, g, b)
        if lo >= 238:
            categories[index] = 22
        elif hi - lo < 22 and lo >= 140:
            categories[index] = 21
        elif hi - lo >= 30 and hi >= 150:
            categories[index] = 1 + int(colorsys.rgb_to_hsv(r, g, b)[0] * 12) % 12

    seen = bytearray(width * height)
    components = []
    for start, category in enumerate(categories):
        if not category or seen[start]:
            continue
        queue = deque([start])
        seen[start] = 1
        pixels = set()
        x0 = x1 = start % width
        y0 = y1 = start // width
        border = False
        while queue:
            index = queue.popleft()
            x, y = index % width, index // width
            pixels.add(index)
            x0, x1, y0, y1 = min(x0, x), max(x1, x), min(y0, y), max(y1, y)
            border |= x == 0 or y == 0 or x == width - 1 or y == height - 1
            for neighbor in (index - width if y else -1, index + width if y + 1 < height else -1,
                             index - 1 if x else -1, index + 1 if x + 1 < width else -1):
                if neighbor >= 0 and not seen[neighbor] and categories[neighbor] == category:
                    seen[neighbor] = 1
                    queue.append(neighbor)
        if len(pixels) < width * height * .0008 or x1 - x0 < 7 or y1 - y0 < 7:
            continue
        if category == 22 and (border or len(pixels) > width * height * .28):
            continue

        edges = {}
        for index in pixels:
            x, y = index % width, index // width
            for outside, a, b in [
                (y == 0 or index - width not in pixels, (x, y), (x + 1, y)),
                (x == width - 1 or index + 1 not in pixels, (x + 1, y), (x + 1, y + 1)),
                (y == height - 1 or index + width not in pixels, (x + 1, y + 1), (x, y + 1)),
                (x == 0 or index - 1 not in pixels, (x, y + 1), (x, y)),
            ]:
                if outside:
                    edges.setdefault(a, []).append(b)
        rings = []
        while edges:
            first = next(iter(edges))
            point, ring = first, []
            while point in edges:
                ring.append(point)
                following = edges[point].pop()
                if not edges[point]:
                    del edges[point]
                point = following
                if point == first:
                    break
            if len(ring) < 4 or point != first:
                continue
            area = sum(a[0] * b[1] - b[0] * a[1] for a, b in zip(ring, ring[1:] + ring[:1])) / 2
            if abs(area) < 30:
                continue
            corners = [p for i, p in enumerate(ring)
                       if (p[0] - ring[i - 1][0], p[1] - ring[i - 1][1])
                       != (ring[(i + 1) % len(ring)][0] - p[0], ring[(i + 1) % len(ring)][1] - p[1])]
            rings.append((area, corners))
        if not rings:
            continue
        rings.sort(key=lambda r: abs(r[0]), reverse=True)
        # A conveyor's closed white interior is floor space, not another machine.
        # Printed arrows/text are not physical holes. Only the grey conveyor
        # frame has a hollow middle in these plans.
        holes = [r for area, r in rings[1:] if category == 21 and abs(area) > abs(rings[0][0]) * .05]
        components.append({"kind": "outlined" if category == 22 else "filled", "category": category,
                           "bounds": [x0 / width, y0 / height, (x1 + 1) / width, (y1 + 1) / height],
                           "rings": [[[round(x / width, 5), round(y / height, 5)] for x, y in ring]
                                     for ring in [rings[0][1], *holes]]})
    for component in components:
        component["floor"] = any(
            other is not component and (component["category"] == 22 or component["category"] == other["category"] != 21)
            and other["category"] != 22
            and all([other["bounds"][0] < component["bounds"][0], other["bounds"][1] < component["bounds"][1],
                     other["bounds"][2] > component["bounds"][2], other["bounds"][3] > component["bounds"][3]])
            for other in components)
    components = [c for c in components if not c.get("floor")]
    return {"sha256": sha256(image_path.read_bytes()).hexdigest(), "width": image.width,
            "height": image.height, "objects": components}


if __name__ == "__main__":
    layouts = {}
    for source in sorted(SOURCE.glob("*.png")):
        if re.fullmatch(r"(?:AS\d+|AS[A-Z]+-line|DC-line|MA\d+)\.png", source.name, re.I):
            layouts[source.name] = trace(source)
            print(f"{source.name}: {len(layouts[source.name]['objects'])} footprints")
    (Path(__file__).parent / "layouts.json").write_text(json.dumps(layouts, separators=(",", ":")), encoding="utf-8")
