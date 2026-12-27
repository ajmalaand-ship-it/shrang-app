"""Use the same Pango runtime and renderer as GenerateReelJob."""
import json
import os
from pathlib import Path
import runpy
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
SCRIPTS = ROOT / "resources/reels"
sys.path.insert(0, str(SCRIPTS))
import picture_artwork as picture


class PictureReels(unittest.TestCase):
    def test_optional_lines_survive_immediate_vocals(self):
        design = dict(duration=30, cues=[dict(start=0)])
        for lines in (["First", "Second"], ["First", ""], ["", "Second"]):
            self.assertEqual(picture.intro_end(dict(design, opening_lines=lines)), 3.2)
        self.assertEqual(picture.intro_end(dict(design, opening_lines=["", ""])), 0)

    def test_omit_short_intro_including_both_fades_and_frame_guard(self):
        limit = .25 + .42 + 1.5 + .42 + 1/30
        for onset in (.54, 1.8, limit - .001):
            self.assertEqual(picture.intro_end(dict(duration=30, cues=[dict(start=onset)])), 0)
        self.assertGreater(picture.intro_end(dict(duration=30, cues=[dict(start=limit+.001)])), 2.58)
        self.assertAlmostEqual(picture.intro_end(dict(duration=30, cues=[])), 3.2 - 1/30)

    def test_camera_travel_and_bright_band(self):
        self.assertEqual(picture.camera_x(20), "430.0-279.5*cos(PI*t/20)")
        self.assertEqual(picture.camera_x(20, .25), "242.75-92.25*cos(PI*t/20)")
        self.assertEqual(picture.camera_x(20, .75), "617.25-92.25*cos(PI*t/20)")
        self.assertEqual(picture.contrast_floor(.25), 0)
        self.assertAlmostEqual(picture.contrast_floor(1), .6)
        self.assertLess(picture.contrast_floor(.65), picture.contrast_floor(.9))

    def test_visible_brand_gap_excludes_shadow_and_transparent_margin(self):
        with tempfile.TemporaryDirectory() as temp:
            os.environ["FONTCONFIG_FILE"] = str(SCRIPTS / "picture-fonts.conf")
            r = type("Reel", (), runpy.run_path(str(SCRIPTS / "lyric-wave.py")))
            picture.badge(r, Path(temp), {"mode": "brand"})
            raw = subprocess.check_output(["magick", Path(temp) / "badge.png", "-alpha", "extract",
                                           "-depth", "8", "gray:-"])
            ink = [x for x in range(1080) if max(raw[x:100*1080:1080]) >= 128]
            self.assertAlmostEqual((min(ink) + max(ink))/2, 540, delta=2)
            self.assertEqual(max(b-a-1 for a, b in zip(ink, ink[1:])), 16)
            domain = [x for x in range(1080) if max(raw[108*1080+x::1080]) >= 128]
            self.assertAlmostEqual((min(domain) + max(domain))/2, 540, delta=2)
            self.assertTrue(150 < max(domain) - min(domain) < 200)

    def test_no_orphans_and_one_line_before_splitting(self):
        measure = lambda words, size: len(words) * size * 2
        words = list("abcdefgh")
        self.assertEqual(picture.rows(words, measure), ([words], 58))
        words = list("abcdefghijklmnop")
        lines, _ = picture.rows(words, measure)
        self.assertEqual(lines, [words[:8], words[8:]])
        lines, _ = picture.rows(["short", "one", "two", "verylongword"],
                               lambda row, size: len(" ".join(row))*size)
        self.assertEqual([2, 2], list(map(len, lines)))

    def test_local_bold_fonts_cover_scripts_and_diacritics(self):
        os.environ["FONTCONFIG_FILE"] = str(SCRIPTS / "picture-fonts.conf")
        r = type("Reel", (), runpy.run_path(str(SCRIPTS / "lyric-wave.py")))
        art = r.Art(1080, 400)
        layout = r.layout_create(art.context)
        unknown = r.bind(r.pango, "pango_layout_get_unknown_glyphs_count", r.integer, r.ptr)
        samples = {"ps": "ټ ډ ړ ښ ږ ګ ې ۍ ئ ځ څ ڼ " + "".join("ب"+chr(n) for n in [*range(0x64b, 0x656), 0x670]),
                   "ur": "خوشی روشنی", "en": "Été, mañana, coração, schön", "hi": "रोशनी",
                   "ja": "新しい朝の光", "ko": "아침 햇살"}
        for lang, text in samples.items():
            family = picture.font(lang).split(",")[0]
            markup = f'<span fallback="false" font_family="{family}" weight="700">{text}</span>'
            r.set_markup(layout, markup.encode(), -1)
            self.assertEqual(unknown(layout), 0, family)
        # Vazirmatn lacks U+0659. Check the local fallback for this mark.
        r.set_markup(layout, f'<span font_family="{picture.font("ps")}" weight="700">بٙ</span>'.encode(), -1)
        self.assertEqual(unknown(layout), 0)
        r.unref(layout)
        r.context_destroy(art.context)
        r.surface_destroy(art.surface)

    def test_story_directs_a_three_minute_song_in_lyric_order(self):
        starts = [0, 42.3, 79.7, 114.6]
        shots = picture.story_shots(starts, 180)
        self.assertEqual([next(t for t, src in shots if src == j) for j in range(4)], starts)
        self.assertEqual(shots[-1][1], 0)
        self.assertEqual([src for _, src in shots], [0, 1, 2, 3, 0])
        times = [t for t, _ in shots] + [180]
        for a, b in zip(times, times[1:]):
            self.assertGreaterEqual(b-a, 8)
        self.assertEqual(len({picture.camera_move(i, 240, (.4, .25)) for i in range(6)}), 6)

    def test_continuous_camera_speed_and_turns(self):
        import math
        for duration in (60, 180):
            shots = picture.story_shots([0, duration*.22, duration*.5, duration*.74], duration)
            for i, (start, _) in enumerate(shots):
                length = (shots[i+1][0] if i+1 < len(shots) else duration) - start
                for focus in ((.5, .5), (.08, .85), (.97, .1)):
                    bounds = [compile(expr, "camera", "eval") for expr in picture.camera_bounds(i, focus)]
                    env = dict(PI=math.pi, sin=math.sin, cos=math.cos, __builtins__={})
                    previous = speed = None
                    for frame in range(int(30*(length+.75))+3):
                        env["on"] = frame
                        x, y, right, bottom = (eval(expr, env) for expr in bounds)
                        self.assertTrue(0 <= x <= focus[0] <= right <= 1)
                        self.assertTrue(0 <= y <= focus[1] <= bottom <= 1)
                        self.assertAlmostEqual(right-x, bottom-y)
                        state = (x*1080, y*1920, 1920/(right-x))
                        if previous:
                            step = [a-b for a, b in zip(state, previous)]
                            self.assertLess(max(map(abs, step)), .68)
                            if speed:
                                self.assertLess(max(abs(a-b) for a, b in zip(step, speed)), .009)
                            speed = step
                        previous = state

    def test_forward_loop_and_music_video_schedule(self):
        for anchored in (False, True):
            graph = picture.loop_source(8, anchored)
            self.assertNotIn("reverse", graph)
            self.assertIn("xfade", graph)
            self.assertIn("loop=loop=-1", graph)
        starts = [0, 45, 90, 135]
        for chorus, expected in (([], [0, 45, 90, 135, 175]),
                                 ([12, 79, 153], [0, 12, 79, 153, 175])):
            shots = picture.music_shots(starts, 180, chorus)
            self.assertEqual([t for t, source in shots if source == 4], expected)
            self.assertEqual(shots[1], (5, 0))
            self.assertEqual(shots[-1], (175, 4))
            for (start, src), (end, nxt) in zip(shots, shots[1:]):
                self.assertGreater(end, start)
                self.assertNotEqual(src, nxt)
                if src != 4:
                    self.assertEqual(src, max(i for i,t in enumerate(starts) if t <= start))
        self.assertEqual([t for t, src in picture.music_shots([0, 15, 30, 45], 60, []) if src == 4],
                         [0, 45, 55])

    def test_story_removes_paper_and_keeps_off_center_subject(self):
        with tempfile.TemporaryDirectory() as temp:
            d = Path(temp)
            path = d / "border.png"
            subprocess.run(["magick", "-size", "800x800", "xc:navy", "-fill", "red",
                            "-draw", "circle 660,185 685,185", "-bordercolor", "white",
                            "-border", "36", path], check=True)
            self.assertTrue(all(.04 < n < .08 for n in picture.paper_edges(path)))
            r = type("Reel", (), runpy.run_path(str(SCRIPTS / "lyric-wave.py")))
            art, center = picture.illustration(r, d, path, 0, [80, 25])
            self.assertEqual(picture.paper_edges(art), (0, 0, 0, 0))
            self.assertTrue(.5 < center[0] < .85)
            self.assertTrue(.12 < center[1] < .35)

    def test_scene_rendering(self):
        with tempfile.TemporaryDirectory() as temp:
            d = Path(temp)
            cover = ROOT / "public/images/default-reel-bg.png"
            video = d / "silent.mp4"
            audio = d / "silent.wav"
            subprocess.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "testsrc2=size=720x1280:rate=24",
                            "-t", "5", "-threads", "2", "-preset", "ultrafast", video], check=True)
            subprocess.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "anullsrc", "-t", "11", audio], check=True)
            for files, starts in [([str(cover)]*3, [0, 1, 2, 3]), ([str(video)], [])]:
                work = d / str(len(files))
                work.mkdir()
                design = dict(template="moving_camera", title="Test", language="ps", direction="rtl",
                              duration=4 if starts else 11, opening_lines=[], watermark={"mode": "clean"},
                              cues=[], visuals=dict(files=files, starts=starts))
                payload = work / "design.json"
                payload.write_text(json.dumps(design))
                output = work / "result.mp4"
                subprocess.run([sys.executable, SCRIPTS / "lyric-wave.py", "render", work,
                                cover, audio, output, payload], cwd=work, check=True, timeout=120)
                duration = subprocess.check_output(["ffprobe", "-v", "error", "-select_streams", "v:0",
                            "-show_entries", "stream=duration", "-of", "csv=p=0", output])
                self.assertAlmostEqual(float(duration), design["duration"], delta=.06)

    def test_render_without_lyrics_and_with_early_words(self):
        with tempfile.TemporaryDirectory() as temp:
            d = Path(temp)
            audio = d / "silent.wav"
            subprocess.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "anullsrc", "-t", "1", str(audio)], check=True)
            for template in ("full_picture", "moving_camera"):
                work = d / template
                work.mkdir()
                output = work / "result.mp4"
                design = dict(template=template, title="پښتو Shrang", language="ps", direction="rtl",
                              duration=1, opening_lines=["Title 2", "Title 3"], watermark={"mode": "clean"}, cues=[])
                if template == "moving_camera":
                    design.update(watermark={"mode": "name", "name": "پښتو"},
                                  cues=[dict(start=.2, end=.9, words=[dict(text="سلام", start=.2, end=.9)])])
                payload = work / "design.json"
                payload.write_text(json.dumps(design))
                subprocess.run([sys.executable, SCRIPTS / "lyric-wave.py", "render", work,
                                ROOT / "public/images/default-reel-bg.png", audio, output, payload], cwd=work, check=True)
                video = json.loads(subprocess.check_output(["ffprobe", "-v", "error", "-of", "json",
                                   "-show_streams", "-select_streams", "v:0", output]))["streams"][0]
                self.assertEqual((video["width"], video["height"], video["r_frame_rate"], video["sample_aspect_ratio"]),
                                 (1080, 1920, "30/1", "1:1"))
                alpha = subprocess.check_output(["magick", work / "badge.png", "-alpha", "extract",
                                                 "-format", "%[fx:maxima]", "info:"])
                self.assertEqual(float(alpha) == 0, template == "full_picture")


if __name__ == "__main__":
    unittest.main()
