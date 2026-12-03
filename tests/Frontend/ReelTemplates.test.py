"""Render synthetic RTL and no-cover fixtures through every new template."""
import importlib.util
import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[2]
REELS = ROOT / "resources/reels"
FFMPEG = "/usr/bin/ffmpeg"
FORMATS = ("vinyl_spin", "now_playing", "cinematic_poster", "bold_words")
CUES = [
    {"line_id": 1, "start": .1, "end": .52, "source": "gemini", "words": [
        {"text": "سلام", "start": .1, "end": .31}, {"text": "دنیا", "start": .31, "end": .52},
    ]},
    {"line_id": 2, "start": .56, "end": .92, "source": "gemini", "words": [
        {"text": "سندره", "start": .56, "end": .92},
    ]},
]


class ReelTemplateTest(unittest.TestCase):
    def test_templates_render_rtl_lyrics_inside_safe_zones_with_default_artwork(self):
        with tempfile.TemporaryDirectory(prefix="reel-template-test-") as work:
            folder = Path(work)
            os.environ.update(FONTCONFIG_FILE=str(REELS / "fonts.conf"), XDG_CACHE_HOME=work)
            spec = importlib.util.spec_from_file_location("reel_art", REELS / "lyric-wave.py")
            reel = importlib.util.module_from_spec(spec)
            spec.loader.exec_module(reel)
            spec = importlib.util.spec_from_file_location("template_art", REELS / "template_artwork.py")
            templates = importlib.util.module_from_spec(spec)
            spec.loader.exec_module(templates)
            audio = folder / "audio.wav"
            subprocess.run([FFMPEG, "-v", "error", "-f", "lavfi", "-i", "sine=d=1", str(audio)], check=True)
            default_cover = str(ROOT / "public/images/default-reel-bg.png")
            for template in FORMATS:
                with self.subTest(template=template):
                    directory = folder / template
                    directory.mkdir()
                    design = {"template": template, "title": "پښتو سندره درې", "creator": "Unexpected Creator",
                              "direction": "rtl", "default_artwork": True, "duration": 1.0, "cues": CUES}
                    seen = []
                    original = reel.Art.text

                    def capture(art, words, area, size, rtl=False, *args, **kwargs):
                        seen.append((area, rtl))
                        return original(art, words, area, size, rtl, *args, **kwargs)

                    original_bold = templates.bold_word

                    def capture_bold(reel_module, art, word, area, rtl, active):
                        seen.append((area, rtl))
                        return original_bold(reel_module, art, word, area, rtl, active)

                    with patch.object(reel.Art, "text", capture), patch.object(templates, "bold_word", capture_bold):
                        _, top = templates.lyric_layer(reel, directory, design, template)
                    self.assertTrue(seen)
                    for (x, y, width, height), rtl in seen:
                        self.assertTrue(rtl)
                        self.assertGreaterEqual(top + y, 192)
                        self.assertLessEqual(top + y + height, 1662)
                        self.assertLessEqual(x + width, 912)

                    output = directory / "test.mp4"
                    with patch.object(templates, "text", wraps=templates.text) as drawn:
                        templates.render_template(reel, directory, default_cover, str(audio), str(output), design)
                    labels = [call.args[2] for call in drawn.call_args_list]
                    self.assertNotIn("Unexpected Creator", " ".join(labels))
                    self.assertNotIn("درې", " ".join(labels))
                    self.assertEqual(labels.count("پښتو سندره"), 2 if template == "now_playing" else 1)
                    probe = subprocess.check_output(["/usr/bin/ffprobe", "-v", "error", "-show_entries",
                                                     "stream=width,height,codec_name", "-of", "json", str(output)])
                    video, sound = json.loads(probe)["streams"]
                    self.assertEqual((video["width"], video["height"], video["codec_name"], sound["codec_name"]),
                                     (1080, 1920, "h264", "aac"))
                    self.assertGreater(output.stat().st_size, 10000)


if __name__ == "__main__":
    unittest.main()
