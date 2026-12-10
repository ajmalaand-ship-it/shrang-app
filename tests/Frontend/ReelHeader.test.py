"""Test the shared title rules and the actual FFmpeg intro fade."""
import ctypes
import importlib.util
import os
from pathlib import Path
import subprocess
import struct
import tempfile
import unittest
from unittest.mock import patch

root = Path(__file__).resolve().parents[2]
scripts = root / "resources/reels"


def load(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


class ReelIntroTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.workspace = tempfile.TemporaryDirectory(prefix="reel-intro-")
        os.environ["FONTCONFIG_FILE"] = str(scripts / "fonts.conf")
        os.environ["XDG_CACHE_HOME"] = cls.workspace.name
        cls.reel = load("reel_artwork", scripts / "lyric-wave.py")
        cls.templates = load("template_artwork", scripts / "template_artwork.py")

    @classmethod
    def tearDownClass(cls):
        cls.workspace.cleanup()

    def test_intro_uses_full_title_and_optional_lines_in_the_safe_zone(self):
        for title, rtl in [("English title پښتو more", False), ("پښتو سندره English title", True)]:
            with self.subTest(title=title), patch.object(self.templates, "text", wraps=self.templates.text) as draw:
                self.templates.intro_art(self.reel, Path(self.workspace.name), {
                    "title": title, "opening_lines": ["Poet", "Dedication"],
                    "direction": "rtl" if rtl else "ltr",
                })
                self.assertEqual([call.args[2] for call in draw.call_args_list], [title, "Poet", "Dedication"])
                for call in draw.call_args_list:
                    args = call.args
                    self.assertEqual(args[6], rtl)
                    self.assertGreaterEqual(args[3][1], 269)
                    self.assertLessEqual(args[3][1] + args[3][3], 1248)

    def test_intro_fades_and_is_absent_after_three_seconds(self):
        path = Path(self.workspace.name) / "synthetic-intro.png"
        art = self.reel.Art(32, 32)
        art.box(0, 0, 32, 32, 0, (1, 1, 1, 1))
        art.png(path)
        graph = self.templates.intro_filter(1, "0:v", "intro").rstrip(";")
        frames = subprocess.check_output([
            "/usr/bin/ffmpeg", "-v", "error", "-filter_complex_threads", "1", "-f", "lavfi", "-i",
            "color=c=black:s=32x32:r=30:d=4", "-framerate", "30", "-i", str(path),
            "-filter_complex", graph, "-map", "[intro]", "-pix_fmt", "gray", "-f", "rawvideo", "-",
        ])
        pixel = lambda frame: frames[frame * 1024 + 528]
        self.assertGreater(pixel(30), 245)
        self.assertGreater(pixel(80), 50)
        self.assertLess(pixel(80), 200)
        self.assertLessEqual(pixel(93), 1)

    def test_badge_chooses_logo_by_underlay_and_keeps_its_safe_position(self):
        workspace = Path(self.workspace.name)
        for color, expected in [("#211B25", "white"), ("#ED8540", "orange")]:
            backdrop = workspace / "badge-underlay.png"
            subprocess.run(["/usr/bin/magick", "-size", "1080x1920", f"xc:{color}", str(backdrop)], check=True)
            logo = workspace / "badge.png"
            self.assertEqual(self.reel.badge(logo, backdrop), expected)
            self.assertEqual(struct.unpack(">II", logo.read_bytes()[16:24]), (236, 52))
            mark = workspace / "badge-mark.png"
            self.assertEqual(struct.unpack(">II", mark.read_bytes()[16:24]), (36, 36))
        self.assertLessEqual(self.reel.BADGE_X + self.reel.BADGE_W, 1008)
        self.assertLessEqual(self.reel.BADGE_Y + self.reel.BADGE_H, 1248)

    def test_clean_is_transparent_and_pashto_name_is_rtl_without_the_logo(self):
        folder = Path(self.workspace.name)
        output = folder / "watermark.png"
        surface_data = self.reel.bind(self.reel.cairo, "cairo_image_surface_get_data", self.reel.ptr, self.reel.ptr)
        stride = self.reel.bind(self.reel.cairo, "cairo_image_surface_get_stride", self.reel.integer, self.reel.ptr)

        def has_pixels():
            surface = self.reel.surface_load(os.fsencode(output))
            try:
                rendered = ctypes.string_at(surface_data(surface), stride(surface) * self.reel.BADGE_H)
                return any(rendered)
            finally:
                self.reel.surface_destroy(surface)

        with patch.object(self.reel, "badge", side_effect=AssertionError("No logo for paid clean/name")):
            self.reel.watermark(output, {"mode": "clean"}, None)
            self.assertFalse(has_pixels())
            with patch.object(self.reel.Art, "text", autospec=True, side_effect=self.reel.Art.text) as shape:
                self.reel.watermark(output, {"mode": "name", "name": "احمد جان"}, None)
                self.assertTrue(shape.call_args.kwargs["rtl"])
                self.assertEqual(shape.call_args.args[1], ["احمد", "جان"])
            self.assertTrue(has_pixels())

    def test_cinematic_font_shapes_pashto_without_fallback(self):
        reel = self.reel
        letters = "ړږښځڅډټڼګېۍئ"
        marks = "".join(chr(codepoint) for codepoint in [*range(0x64b, 0x656), 0x670])
        sample = " ".join("ا" + letter + "َا" for letter in letters) + " " + " ".join("ب" + mark for mark in marks)
        unknown = reel.bind(reel.pango, "pango_layout_get_unknown_glyphs_count", reel.integer, reel.ptr)
        language = reel.bind(reel.pango, "pango_language_from_string", reel.ptr, reel.string)
        set_language = reel.bind(reel.pango, "pango_context_set_language", None, reel.ptr, reel.ptr)
        for weight, suffix in [(400, "Regular"), (700, "Bold")]:
            with self.subTest(weight=weight):
                file = root / "public/fonts/reels" / f"ScheherazadeNew-{suffix}.ttf"
                shaped = subprocess.check_output([
                    "hb-shape", "--no-glyph-names", "--direction=rtl", "--script=arab", "--language=ps",
                    "--output-format=json", str(file), sample,
                ], text=True)
                self.assertNotIn('"g":0,', shaped)
                art = reel.Art(912, 300)
                layout = reel.header_text(art, "", 864, 75, weight, True, 2, self.templates.CINEMATIC_FONT)
                try:
                    set_language(reel.layout_context(layout), language(b"ps"))
                    markup = (f'<span fallback="false" font_family="{self.templates.CINEMATIC_FONT}" '
                              f'weight="{weight}">{sample}</span>')
                    reel.set_markup(layout, markup.encode(), -1)
                    self.assertEqual(unknown(layout), 0)
                finally:
                    reel.unref(layout)
                    reel.context_destroy(art.context)
                    reel.surface_destroy(art.surface)


if __name__ == "__main__":
    unittest.main()
