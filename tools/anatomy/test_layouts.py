import tempfile
import unittest
from pathlib import Path

from PIL import Image, ImageDraw
from extract_layouts import trace


class SourceFootprintTest(unittest.TestCase):
    def trace_drawing(self, draw, size=(240, 160)):
        image = Image.new("RGB", size, "white")
        draw(ImageDraw.Draw(image))
        with tempfile.TemporaryDirectory(prefix="henkaten-layout-test-") as directory:
            path = Path(directory) / "source.png"
            image.save(path)
            return trace(path)

    def test_colored_machine_keeps_source_position_and_dimensions(self):
        result = self.trace_drawing(lambda draw: draw.rectangle((24, 32, 95, 95), fill="#b4c7e7"))
        self.assertEqual(1, len(result["objects"]))
        self.assertEqual([.1, .2, .4, .6], result["objects"][0]["bounds"])
        self.assertEqual((240, 160), (result["width"], result["height"]))

    def test_white_chute_is_kept_but_white_background_is_not_equipment(self):
        result = self.trace_drawing(lambda draw: draw.rectangle((20, 20, 100, 140), outline="black", width=3))
        self.assertEqual(1, len(result["objects"]))
        self.assertEqual("outlined", result["objects"][0]["kind"])

    def test_conveyor_hole_stays_walkable_instead_of_becoming_a_solid_block(self):
        result = self.trace_drawing(lambda draw: draw.rectangle((20, 20, 220, 140), outline="#d8d8d8", width=10))
        self.assertEqual(1, len(result["objects"]))
        self.assertEqual(2, len(result["objects"][0]["rings"]))
        self.assertEqual(21, result["objects"][0]["category"])

    def test_tiny_text_marks_do_not_create_fake_machines(self):
        result = self.trace_drawing(lambda draw: draw.rectangle((20, 20, 24, 24), fill="red"))
        self.assertEqual([], result["objects"])

    def test_thin_black_plan_boundaries_survive_downsampling(self):
        result = self.trace_drawing(lambda draw: draw.rectangle((800, 300, 1120, 600), outline="black", width=1), (2617, 1745))
        self.assertEqual(1, len(result["objects"]))
        self.assertAlmostEqual(800 / 2617, result["objects"][0]["bounds"][0], delta=.004)


if __name__ == "__main__":
    unittest.main()
