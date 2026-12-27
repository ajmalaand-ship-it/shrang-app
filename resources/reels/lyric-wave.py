"""Shape reel artwork with Pango/Cairo and composite it with FFmpeg."""
import ctypes as c
import json
import math
import os
import subprocess
import sys
import time
import unicodedata
from array import array
from pathlib import Path
from xml.sax.saxutils import escape

WIDTH, HEIGHT = 1080, 1920
SAFE_RIGHT, SAFE_TOP, SAFE_BOTTOM = 912, 192, 1662
BADGE_W, BADGE_H, BADGE_Y = 680, 72, 192
BADGE_X = 72
LOGO = Path(__file__).resolve().parents[2] / "public/favicons/shrang-mark-flat-2x.png"
INK = (1, 0.95, 0.88, 1)
FFMPEG = "/usr/bin/ffmpeg"
DEADLINE = time.monotonic() + float(os.environ.get("SHRANG_REEL_ARTWORK_TIMEOUT", "270"))


def bind(lib, name, result, *args):
    function = getattr(lib, name)
    function.restype, function.argtypes = result, args
    return function


ptr, integer, floating, string = c.c_void_p, c.c_int, c.c_double, c.c_char_p
cairo = c.CDLL("libcairo.so.2")
pango = c.CDLL("libpango-1.0.so.0")
pango_cairo = c.CDLL("libpangocairo-1.0.so.0")
gobject = c.CDLL("libgobject-2.0.so.0")
surface_create = bind(cairo, "cairo_image_surface_create", ptr, integer, integer, integer)
surface_load = bind(cairo, "cairo_image_surface_create_from_png", ptr, string)
surface_destroy = bind(cairo, "cairo_surface_destroy", None, ptr)
context_create = bind(cairo, "cairo_create", ptr, ptr)
context_destroy = bind(cairo, "cairo_destroy", None, ptr)
write_png = bind(cairo, "cairo_surface_write_to_png", integer, ptr, string)
source = bind(cairo, "cairo_set_source_rgba", None, ptr, floating, floating, floating, floating)
source_image = bind(cairo, "cairo_set_source_surface", None, ptr, ptr, floating, floating)
move = bind(cairo, "cairo_move_to", None, ptr, floating, floating)
arc = bind(cairo, "cairo_arc", None, ptr, floating, floating, floating, floating, floating)
close = bind(cairo, "cairo_close_path", None, ptr)
new_path = bind(cairo, "cairo_new_path", None, ptr)
fill = bind(cairo, "cairo_fill", None, ptr)
clip = bind(cairo, "cairo_clip", None, ptr)
paint = bind(cairo, "cairo_paint", None, ptr)
paint_alpha = bind(cairo, "cairo_paint_with_alpha", None, ptr, c.c_double)
rectangle = bind(cairo, "cairo_rectangle", None, ptr, floating, floating, floating, floating)
stroke = bind(cairo, "cairo_stroke", None, ptr)
line_width = bind(cairo, "cairo_set_line_width", None, ptr, floating)
linear = bind(cairo, "cairo_pattern_create_linear", ptr, floating, floating, floating, floating)
radial = bind(cairo, "cairo_pattern_create_radial", ptr, floating, floating, floating, floating, floating, floating)
line_to = bind(cairo, "cairo_line_to", None, ptr, floating, floating)
color_stop = bind(cairo, "cairo_pattern_add_color_stop_rgba", None, ptr, floating, floating, floating, floating, floating)
set_source = bind(cairo, "cairo_set_source", None, ptr, ptr)
pattern_destroy = bind(cairo, "cairo_pattern_destroy", None, ptr)
save = bind(cairo, "cairo_save", None, ptr)
restore = bind(cairo, "cairo_restore", None, ptr)
layout_create = bind(pango_cairo, "pango_cairo_create_layout", ptr, ptr)
layout_show = bind(pango_cairo, "pango_cairo_show_layout", None, ptr, ptr)
show_layout_line = bind(pango_cairo, "pango_cairo_show_layout_line", None, ptr, ptr)
line_count = bind(pango, "pango_layout_get_line_count", integer, ptr)
get_line = bind(pango, "pango_layout_get_line_readonly", ptr, ptr, integer)
line_extents = bind(pango, "pango_layout_line_get_pixel_extents", None, ptr, ptr, ptr)
set_height = bind(pango, "pango_layout_set_height", None, ptr, integer)
ellipsize = bind(pango, "pango_layout_set_ellipsize", None, ptr, integer)
layout_context = bind(pango, "pango_layout_get_context", ptr, ptr)
base_direction = bind(pango, "pango_context_set_base_dir", None, ptr, integer)
auto_direction = bind(pango, "pango_layout_set_auto_dir", None, ptr, integer)
set_width = bind(pango, "pango_layout_set_width", None, ptr, integer)
set_wrap = bind(pango, "pango_layout_set_wrap", None, ptr, integer)
set_alignment = bind(pango, "pango_layout_set_alignment", None, ptr, integer)
set_markup = bind(pango, "pango_layout_set_markup", None, ptr, string, integer)
layout_size = bind(pango, "pango_layout_get_pixel_size", None, ptr, ptr, ptr)
unref = bind(gobject, "g_object_unref", None, ptr)


class Rect(c.Structure):
    _fields_ = [(name, integer) for name in ("x", "y", "w", "h")]


def glyph_shadow(context, draw, layout, x, y, opacity):
    for dx, dy, alpha in ((0, 0, .44), (0, 3, .24), (-3, 0, .20), (3, 0, .20),
                          (0, -3, .14), (-2, 4, .14), (2, 4, .14)):
        source(context, 0, 0, 0, alpha * opacity)
        move(context, x + dx, y + dy)
        draw(context, layout)


class Art:
    def __init__(self, width, height):
        self.surface = surface_create(0, width, height)
        self.context = context_create(self.surface)

    def rounded(self, x, y, width, height, radius):
        new_path(self.context)
        for cx, cy, start in [(x + width - radius, y + radius, -90),
                              (x + width - radius, y + height - radius, 0),
                              (x + radius, y + height - radius, 90),
                              (x + radius, y + radius, 180)]:
            arc(self.context, cx, cy, radius, math.radians(start), math.radians(start + 90))
        close(self.context)

    def box(self, x, y, width, height, radius, color):
        self.rounded(x, y, width, height, radius)
        source(self.context, *color)
        fill(self.context)

    def text(self, words, area, size, rtl=False, weight="Regular", color=INK,
             active=None, family="Vazirmatn", alignment=1, shadow=False):
        if not words:
            return
        x, y, width, height = area
        layout = layout_create(self.context)
        try:
            base_direction(layout_context(layout), int(rtl))
            auto_direction(layout, 0)
            set_width(layout, width * 1024)
            set_wrap(layout, 2)
            set_alignment(layout, alignment)
            words = [escape(word) for word in words]
            markup = " ".join(words)
            size_px = c.c_int()
            while size >= 1:
                style = f'<span font_family="{family}" weight="{weight}" size="{int(size * 768)}">'
                set_markup(layout, f'{style}{markup}</span>'.encode(), -1)
                layout_size(layout, None, c.byref(size_px))
                if size_px.value <= height:
                    break
                size = int(size * 0.86)
            y += (height - size_px.value) / 2
            if shadow:
                glyph_shadow(self.context, layout_show, layout, x, y, color[3])
            if active is not None:
                words[active] = f'<span foreground="#E8732A">{words[active]}</span>'
                set_markup(layout, f'{style}{" ".join(words)}</span>'.encode(), -1)
            source(self.context, *color)
            move(self.context, x, y)
            layout_show(self.context, layout)
        finally:
            unref(layout)

    def png(self, path):
        try:
            if write_png(self.surface, os.fsencode(path)):
                raise RuntimeError("Unable to write artwork")
        finally:
            context_destroy(self.context)
            surface_destroy(self.surface)


def command(*args, **kwargs):
    return subprocess.run(args, check=True, stdin=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                          timeout=max(.01, DEADLINE - time.monotonic()), **kwargs)


def badge_variant(backdrop, shade=0):
    sample = command("/usr/bin/magick", str(backdrop), "-resize", "1080x1920!", "-gravity", "NorthWest",
                     "-crop", f"{BADGE_W}x{BADGE_H}+{BADGE_X}+{BADGE_Y}", "+repage",
                     "-scale", "16x4!", "-colorspace", "sRGB", "-depth", "8", "rgb:-",
                     stdout=subprocess.PIPE).stdout
    brightness = sum((.2126 * sample[i] + .7152 * sample[i + 1] + .0722 * sample[i + 2]) / 255
                     for i in range(0, len(sample), 3)) / max(1, len(sample) / 3)
    return "orange" if brightness * (1 - shade) >= .46 else "white"


def badge(path, backdrop=None, shade=0, label="Made with Shrang", locale="en"):
    variant = badge_variant(backdrop, shade) if backdrop else "white"
    mark = path.with_name("badge-mark.png")
    recolor = ("-channel", "RGB", "-fill", "white", "-colorize", "100", "+channel") if variant == "white" else ()
    command("/usr/bin/magick", str(LOGO), "-trim", "+repage", "-resize", "46x46", *recolor,
            "-gravity", "center", "-background", "none", "-extent", "46x46", f"PNG32:{mark}")
    draw_chip(path, label, locale, mark)
    return variant


def draw_chip(path, label, locale, mark=None):
    art = Art(BADGE_W, BADGE_H)
    rtl = title_rtl(label)
    # Keep the domain LTR even when the rest of the line reads right to left.
    caption = label + " · \u2066shrang.com\u2069" if mark else label
    font = "Vazirmatn" if rtl else {
        "hi": "Noto Sans Devanagari, Droid Sans Devanagari",
        "ja": "Noto Sans JP Thin, Droid Sans Japanese",
        # Hangul syllables from the local Noto Sans KR web subsets (OFL).
        "ko": "Inter, Reel Badge Hangul",
    }.get(locale, "Inter")
    padding = 100 if mark else 48
    for size in range(36, 15, -1):
        layout = header_text(art, caption, BADGE_W - padding, size, 650, rtl, 1, font)
        if not is_ellipsized(layout) or size == 16:
            break
        unref(layout)
    ink = Rect()
    line = get_line(layout, 0)
    line_extents(line, c.byref(ink), None)
    width = min(BADGE_W, ink.w + padding)
    art.box(0, 0, width, BADGE_H, 36, (.045, .029, .028, .76))
    art.rounded(1, 1, width - 2, BADGE_H - 2, 35)
    source(art.context, 1, 1, 1, .22)
    line_width(art.context, 2)
    stroke(art.context)
    if mark:
        picture = surface_load(os.fsencode(mark))
        source_image(art.context, picture, width - 63 if rtl else 17, 13)
        paint(art.context)
        surface_destroy(picture)
    source(art.context, 1, 1, 1, 1)
    move(art.context, (24 if rtl or not mark else 76) - ink.x, (BADGE_H - ink.h) / 2 - ink.y)
    show_layout_line(art.context, line)
    unref(layout)
    art.png(path)


def watermark(path, selection, backdrop, shade=0):
    mode = selection.get("mode", "brand")
    if mode == "logo":
        command("/usr/bin/magick", str(path.parent / "owner-logo.png"), "-background", "none",
                "-gravity", "West", "-extent", f"{BADGE_W}x{BADGE_H}", "PNG32:" + str(path))
        return
    if mode == "brand":
        badge(path, backdrop, shade, selection.get("label", "Made with Shrang"), selection.get("locale", "en"))
        return
    if mode == "name" and selection.get("name"):
        draw_chip(path, selection.get("label", selection["name"]), selection.get("locale", "en"))
    else:
        Art(BADGE_W, BADGE_H).png(path)


def title_rtl(title):
    for character in title:
        direction = unicodedata.bidirectional(character)
        if direction in ("L", "R", "AL"):
            return direction != "L"
    return False


def header_text(art, text, width, size, weight, rtl, limit, family="Vazirmatn", spacing=0):
    layout = layout_create(art.context)
    base_direction(layout_context(layout), int(rtl))
    auto_direction(layout, 0)
    set_width(layout, width * 1024)
    set_wrap(layout, 2)
    ellipsize(layout, 3)
    set_height(layout, -limit)
    set_markup(layout, f'<span font_family="{family}" weight="{weight}" size="{size * 768}" letter_spacing="{spacing * 1024}">{escape(text)}</span>'.encode(), -1)
    return layout


is_ellipsized = bind(pango, "pango_layout_is_ellipsized", integer, ptr)


def draw_header_text(art, layout, x, y, width, step, rtl, opacity, shadow=False, color=INK, center=False):
    for index in range(line_count(layout)):
        line = get_line(layout, index)
        logical = Rect()
        line_extents(line, None, c.byref(logical))
        left = x + ((width - logical.w) / 2 if center else width - logical.w if rtl else 0) - logical.x
        baseline = y + index * step + (step - logical.h) / 2 - logical.y
        if shadow:
            glyph_shadow(art.context, show_layout_line, line, left, baseline, opacity)
        source(art.context, *color[:3], opacity)
        move(art.context, left, baseline)
        show_layout_line(art.context, line)


def lyric_track(directory, cues, rtl, duration):
    entries = []
    # The transparent stream has one frame per highlight state.
    blank = directory / "lyric-blank.png"
    Art(SAFE_RIGHT, 510).png(blank)
    changes = {0., duration}
    for cue in cues:
        for word in cue["words"]:
            start, end = max(0., word["start"]), min(duration, word["end"])
            if end <= start:
                continue
            changes.update((start, end))

    changes = sorted(changes)
    for number, (start, end) in enumerate(zip(changes, changes[1:])):
        if time.monotonic() >= DEADLINE:
            raise TimeoutError("Reel artwork budget exhausted")
        if end - start < .001:
            continue
        point = (start + end) / 2
        active_cues = [i for i, cue in enumerate(cues) if cue["start"] <= point < cue["end"]]
        if not active_cues:
            entries.append((blank, end - start))
            continue
        # A Gemini cue stays primary when an MMS cue overlaps. Both keep their own timings.
        index = min(active_cues, key=lambda i: cues[i].get("source") == "mms")
        overlap = next((i for i in active_cues if i != index), None)
        art = Art(SAFE_RIGHT, 510)

        def line(i, area, size, color, highlight=False):
            words = cues[i]["words"]
            active = next((n for n, word in enumerate(words) if word["start"] <= point < word["end"]), None) if highlight else None
            art.text([word["text"] for word in words], area, size, rtl,
                     "Heavy" if highlight else "Regular", color, active, shadow=True)

        faded = (*INK[:3], .35)
        if index:
            line(index - 1, (45, 0, 822, 115), 48, faded)
        line(index, (45, 115, 822, 260), 90, INK, True)
        if overlap is not None:
            line(overlap, (45, 375, 822, 125), 48, INK, True)
        elif index + 1 < len(cues):
            line(index + 1, (45, 375, 822, 125), 48, faded)
        path = directory / f"lyric-{number}.png"
        art.png(path)
        entries.append((path, end - start))
    concat = directory / "lyric.ffconcat"
    concat.write_text("ffconcat version 1.0\n" + "".join(
        f"file {path.name}\noption framerate 1000\nduration {length:.6f}\n" for path, length in entries
    ) + f"file {blank.name}\noption framerate 1000\n")
    return concat


def equalizer(directory, audio):
    rate, fps = 6000, 15
    samples = array("h")
    samples.frombytes(command(FFMPEG, "-v", "error", "-i", audio, "-vn", "-ac", "1", "-ar", str(rate),
                              "-f", "s16le", "-", stdout=subprocess.PIPE).stdout)
    coefficients = [2 * math.cos(2 * math.pi * hz / rate) for hz in (62, 98, 156, 245, 389, 618, 978, 1551, 2457)]
    width, height, step = 252, 84, rate // fps
    colors = (bytes((255, 178, 122, 255)), bytes((255, 255, 255, 255)))
    bars = [0.] * 9
    track = directory / "bars.rgba"
    with track.open("wb") as output:
        for offset in range(0, len(samples), step):
            frame = bytearray(width * height * 4)
            chunk = samples[offset:offset + step]
            for index, coefficient in enumerate(coefficients):
                a = b = 0.
                for value in chunk:
                    a, b = value + coefficient * a - b, a
                amplitude = math.sqrt(max(0, a*a + b*b - coefficient*a*b)) / step / 32768
                target = min(1., (amplitude * 5) ** .55)
                bars[index] = .50 * bars[index] + .50 * target
                bar_height = 4 + round(80 * bars[index])
                pixels = colors[index % 2] * 16
                for row in range(height - bar_height, height):
                    origin = (row * width + index * 28 + 6) * 4
                    frame[origin:origin + len(pixels)] = pixels
            output.write(frame)
    return track


def finish(graph, design):
    graph = graph.removesuffix("[v]") + ",scale=1080:1920,setsar=1,fps=30[v]"
    ending = design.get("ending")
    if not ending:
        return graph, []
    return graph.removesuffix("[v]") + "[reel-main]" + ending["video"], ["-af", ending["audio"]]


def render(directory, cover, audio, output, design):
    duration = float(design["duration"])
    from template_artwork import intro_art, intro_filter, caption_start

    plate, logo = (directory / name for name in ("plate.jpg", "badge.png"))
    title = intro_art(sys.modules[__name__], directory, design)
    uploaded = design.get("template") == "uploaded_video_basic"
    if uploaded:
        source = ("-stream_loop", "-1", "-i", cover)
        background = (
            "[0:v]fps=30,split=2[fill][fit];"
            "[fill]scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,"
            "gblur=sigma=28,eq=brightness=-0.06:saturation=1.05[bg];"
            "[fit]scale=1080:1920:force_original_aspect_ratio=decrease[fg];"
            "[bg][fg]overlay=(W-w)/2:(H-h)/2,setsar=1,format=yuv420p[cover];"
        )
        plate = None
    else:
        source = ("-framerate", "30", "-loop", "1", "-i", str(plate))
        background = (
            "[0:v]zoompan=z='1.06-0.06*cos(on/210)':x='iw/2-iw/zoom/2':y='ih/2-ih/zoom/2':d=1:s=1080x1920:fps=30,"
            "format=yuv420p[cover];"
        )
        command("/usr/bin/magick", cover, "-auto-orient", "-resize", "1188x2112^", "-gravity", "center",
                "-extent", "1188x2112", "-blur", "0x8", "-modulate", "95,125,100",
                "-seed", "1212", "-attenuate", ".09", "+noise", "Gaussian", str(plate))
    watermark(logo, design.get("watermark", {}), plate, .65)
    lyrics = lyric_track(directory, design["cues"], design["direction"] == "rtl", duration)
    bars = equalizer(directory, audio)
    graph = (
        background +
        f"[cover][3:v]overlay=0:670:enable='gte(t,{caption_start(design)})'[lyrics];[lyrics][4:v]overlay=330:1160[bars];"
        + intro_filter(2, "bars", "intro") +
        f"[intro][5:v]overlay={BADGE_X}:{BADGE_Y},format=yuv420p[v]"
    )
    graph, audio_filter = finish(graph, design)
    command(FFMPEG, "-hide_banner", "-v", "error", "-nostdin", "-y", "-filter_complex_threads", "2",
            *source, "-i", audio,
            "-framerate", "30", "-i", str(title), "-f", "concat", "-safe", "0", "-i", str(lyrics),
            "-f", "rawvideo", "-pixel_format", "rgba", "-video_size", "252x84", "-framerate", "15", "-i", str(bars),
            "-framerate", "1", "-i", str(logo), "-filter_complex", graph, "-map", "[v]", "-map", "1:a:0", *audio_filter,
            "-t", str(duration), "-c:v", "libx264", "-threads", "4", "-preset", "veryfast", "-crf", "22",
            "-c:a", "aac", "-b:a", "192k", "-movflags", "+faststart", output)


if __name__ == "__main__":
    action, workspace, *args = sys.argv[1:]
    os.environ["FONTCONFIG_FILE"] = str(Path(__file__).with_name("fonts.conf").resolve())
    os.environ["XDG_CACHE_HOME"] = workspace
    os.environ["MAGICK_THREAD_LIMIT"] = "2"
    if action == "legacy-watermark":
        backdrop, payload = args
        watermark(Path(workspace) / "reel-watermark.png", json.loads(Path(payload).read_text()), backdrop, .72)
    elif action == "legacy-title":
        output, payload = args
        from template_artwork import legacy_title
        legacy_title(sys.modules[__name__], Path(output), json.loads(Path(payload).read_text()))
    elif action in ("opening", "end-card"):
        from template_artwork import end_card, intro_art
        payload = json.loads(Path(args[0]).read_text())
        if action == "opening":
            intro_art(sys.modules[__name__], Path(workspace), payload)
        else:
            end_card(sys.modules[__name__], Path(workspace), payload)
    elif action == "render":
        cover, audio, output, payload = args
        design = json.loads(Path(payload).read_text())
        if design.get("template", "lyric_wave") in ("lyric_wave", "uploaded_video_basic"):
            render(Path(workspace), cover, audio, output, design)
        elif design.get("template") in ("full_picture", "moving_camera"):
            os.environ["FONTCONFIG_FILE"] = str(Path(__file__).with_name("picture-fonts.conf").resolve())
            from picture_artwork import render_picture
            render_picture(sys.modules[__name__], Path(workspace), cover, audio, output, design)
        elif design.get("template") in ("light_leaks", "floating_sparks", "photo_card"):
            from photo_artwork import render_photo
            render_photo(sys.modules[__name__], Path(workspace), cover, audio, output, design)
        else:
            from template_artwork import render_template
            render_template(sys.modules[__name__], Path(workspace), cover, audio, output, design)
    else:
        raise SystemExit(2)
