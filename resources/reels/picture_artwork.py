"""Square-cover templates for the shared Pango and FFmpeg reel renderer."""
import ctypes as c
import os
from pathlib import Path
from xml.sax.saxutils import escape

from template_artwork import gradient, lyric_layer, rgba

WHITE = rgba("FFFFFF")
ORANGE = rgba("FF8B36")
FONTS = {"ur": "Noto Nastaliq Urdu", "hi": "Noto Sans Devanagari",
         "ja": "Noto Sans JP", "ko": "Noto Sans KR"}


def font(language):
    if language in ("ps", "ar", "fa", "fa-ir", "fa_af", "fa_ir", "fa_iran", "prs"):
        return "Noto Naskh Arabic, Inter"
    return (FONTS[language] + ", " if language in FONTS else "") + "Inter, Noto Naskh Arabic"


def shape(r, art, words, size, family, rtl, active=None, weight=700, draw=None):
    """Measure actual ink, including marks and Nastaliq descenders, before centering."""
    layout = r.layout_create(art.context)
    try:
        r.base_direction(r.layout_context(layout), int(rtl))
        r.auto_direction(layout, 0)
        parts = [escape(word) for word in words]
        if active is not None:
            parts[active] = '<span foreground="#FFC98A">' + parts[active] + '</span>'
        text = " ".join(parts)
        markup = f'<span font_family="{family}" size="{size * 768}" weight="{weight}">{text}</span>'
        r.set_markup(layout, markup.encode(), -1)
        ink = r.Rect()
        extents = r.bind(r.pango, "pango_layout_get_pixel_extents", None, r.ptr, r.ptr, r.ptr)
        extents(layout, c.byref(ink), None)
        if draw:
            cx, cy, color = draw
            x, y = round(cx - ink.w / 2 - ink.x), round(cy - ink.h / 2 - ink.y)
            # Shadow the uncolored run so the highlighted glyph has no colored halo.
            if active is not None:
                r.set_markup(layout, markup.replace(parts[active], escape(words[active])).encode(), -1)
            r.glyph_shadow(art.context, r.layout_show, layout, x, y, color[3])
            if active is not None:
                r.set_markup(layout, markup.encode(), -1)
            r.source(art.context, *color)
            r.move(art.context, x, y)
            r.layout_show(art.context, layout)
        return ink.w, ink.h
    finally:
        r.unref(layout)


def fit(r, art, words, size, family, rtl, max_height, weight=700):
    while True:
        w, h = shape(r, art, words, size, family, rtl, weight=weight)
        if w <= 930 and h <= max_height:
            return size, w, h
        size = max(1, min(size - 1, int(size * min(930 / max(w, 1), max_height / max(h, 1)))))
        if size == 1:
            return size, w, h


def rows(words, measure):
    for size in range(62, 53, -1):
        if measure(words, size) <= 930:
            return [words], size
    if len(words) < 4:
        return [words], 54
    def score(i):
        a, b = measure(words[:i], 54), measure(words[i:], 54)
        return max(0, max(a, b) - 930), abs(a - b)
    cut = min(range(2, len(words) - 1), key=score)
    return [words[:cut], words[cut:]], 62


def band(r, art, center, height, opacity):
    edge = min(.42, height / 440)
    stops = [(0, 0), (.10, .06), (.23, .35), (.5-edge/2, .90), (.5, 1),
             (.5+edge/2, .90), (.77, .35), (.90, .06), (1, 0)]
    radius = min(199, height / 2 + 93)
    gradient(r, art, r.linear(0, center-radius, 0, center+radius),
             [(pos, (0, 0, 0, a * opacity)) for pos, a in stops])


def caption(r, art, design, words, current):
    rtl = design["direction"] == "rtl"
    family = font(design["language"])
    strings = [w["text"] for w in words]
    measure = lambda part, size: shape(r, art, part, size, family, rtl)[0]
    lines, target = rows(strings, measure)
    # Japanese alignment can return an entire sentence as one timed token.
    single = len(strings) == 1 and design["language"] == "ja" and measure(strings, 54) > 930
    if single:
        text = strings[0]
        cuts = [i for i in range(2, len(text)-1) if text[i] not in "、。？！）」』"]
        if cuts:
            cut = min(cuts, key=lambda i: abs(measure([text[:i]], 54) - measure([text[i:]], 54)))
            lines = [[text[:cut]], [text[cut:]]]
    size = min(fit(r, art, line, target, family, rtl, 230 // len(lines))[0] for line in lines)
    heights = [shape(r, art, line, size, family, rtl)[1] for line in lines]
    height = sum(heights) + 22 * (len(lines) - 1)
    band(r, art, 200, height, .22 if design["template"] == "full_picture" else .56)
    top = 200 - height / 2
    offset = 0
    for line, h in zip(lines, heights):
        active = current - offset if current is not None and offset <= current < offset + len(line) else None
        shape(r, art, line, size, family, rtl, active, draw=(540, top + h / 2, WHITE))
        if not single:
            offset += len(line)
        top += h + 22


def opening(r, directory, design):
    art = r.Art(1080, 400)
    family = font(design["language"])
    title = design.get("title", "")
    lines = [s for s in [title, *design.get("opening_lines", [])] if s]
    runs = []
    for i, text in enumerate(lines):
        main = i == 0 and title
        rtl = r.title_rtl(text)
        size, _, h = fit(r, art, [text], 92 if main else 36, family, rtl, 96 if main else 46)
        runs.append((text, size, h, rtl, main))
    height = sum(run[2] for run in runs) + 12 * max(0, len(runs)-1) + (32 if title else 0)
    top = 200 - height / 2
    if runs:
        band(r, art, 200, height, .22 if design["template"] == "full_picture" else .6)
    for text, size, h, rtl, main in runs:
        shape(r, art, [text], size, family, rtl, draw=(540, top + h / 2, WHITE if main else rgba("F3E7DA")))
        top += h + 12
        if main:
            art.box(470, top + 5, 140, 4, 2, ORANGE)
            top += 32
    art.png(directory / "intro.png")


def badge(r, directory, selection):
    mode = selection.get("mode", "brand")
    path = directory / "badge.png"
    if mode == "logo":
        r.command("/usr/bin/magick", str(directory / "owner-logo.png"), "-resize", "680x72>",
                  "-background", "none", "-gravity", "center", "-extent", "1080x110", "PNG32:" + str(path))
        return
    art = r.Art(1080, 110)
    if mode in ("brand", "name"):
        brand = mode == "brand"
        label = "shrang.com" if brand else selection["name"]
        rtl = r.title_rtl(label)
        family = "Inter" if brand else font(selection.get("locale", "en"))
        size, w, _ = fit(r, art, [label], 39, family, rtl, 76, 600)
        if brand:
            mark = directory / "mark.png"
            r.command("/usr/bin/magick", str(r.LOGO), "-trim", "+repage", "-resize", "x62",
                      "-channel", "RGB", "-fill", "#FF8B36", "-colorize", "100", "+channel",
                      "(", "+clone", "-background", "black", "-shadow", "65x4+0+2", ")",
                      "+swap", "-background", "none", "-layers", "merge", "+repage", "PNG32:" + str(mark))
            image = r.surface_load(os.fsencode(mark))
            r.source_image(art.context, image, (1080-w-78)//2-8, 18)
            r.paint_alpha(art.context, .92)
            r.surface_destroy(image)
        shape(r, art, [label], size, family, rtl, weight=600,
              draw=(579 if brand else 540, 55, rgba("FFFFFF", .92)))
    art.png(path)


def plates(r, directory, cover, square):
    magick = "/usr/bin/magick"
    size = 2160 if square else 1940
    still = directory / "picture.jpg"
    r.command(magick, cover, "-auto-orient", "-filter", "Lanczos", "-resize", f"{size}x{size}^",
              "-gravity", "center", "-extent", f"{size}x{size}", "-unsharp", "0x1.1+0.4+0.025",
              "-quality", "96", str(still))
    # Extract only warm light, then blur at low resolution before pulsing its alpha.
    r.command(magick, str(still), "-resize", "108x108", "-alpha", "set", "-channel", "A",
              "-fx", "clamp((r-.58)*3)*clamp((r-b)*4)*clamp(g*2)", "+channel",
              "-blur", "0x4", "PNG32:" + str(directory / "warm.png"))
    shade = directory / "shade.png"
    art = r.Art(1080, 1920)
    if square:
        mirror = directory / "mirror.jpg"
        r.command(magick, str(still), "-resize", "1080x1080", "-virtual-pixel", "mirror",
                  "-set", "option:distort:viewport", "1080x1920+0-300", "-distort", "SRT", "0",
                  "+repage", "-resize", "25%", "-blur", "0x14", "-resize", "1080x1920!", str(mirror))
        stops = [(0, .73), (300, .25), (1380, .25), (1920, .73)]
    else:
        stops = [(0, .26), (165, .10), (330, 0), (1180, 0), (1380, .16), (1680, .49), (1920, .60)]
    gradient(r, art, r.linear(0, 0, 0, 1920), [(y/1920, (0, 0, 0, a)) for y, a in stops])
    art.png(shade)
    if square:
        mask = r.Art(1080, 1920)
        gradient(r, mask, r.linear(0, 0, 0, 1920),
                 [(y/1920, (1, 1, 1, a)) for y, a in
                  [(300, 1), (340, .86), (410, .14), (450, 0), (1230, 0), (1270, .14), (1340, .86), (1380, 1)]])
        mask.png(directory / "mask.png")
        r.command(magick, str(mirror), str(shade), "-compose", "over", "-composite",
                  str(directory / "mask.png"), "-compose", "CopyOpacity", "-composite", "PNG32:" + str(shade))


def render_picture(r, directory, cover, audio, output, design):
    duration = float(design["duration"])
    square = design["template"] == "full_picture"
    plates(r, directory, cover, square)
    badge(r, directory, design["watermark"])
    opening(r, directory, design)
    words, top = lyric_layer(r, directory, design, design["template"])
    # The square starts at y=300. Mirror strips fade over it, never over the text.
    if square:
        motion = ("[0:v]format=yuv444p,zoompan=z='if(lt(on,360),1.045+.045*cos(PI*on/360),"
                  "1.015-.015*cos(PI*(on-360)/420))':x='(iw-iw/zoom)/2':y='(ih-ih/zoom)/2':"
                  f"d={int(duration*30)+2}:s=1080x1080:fps=30,format=yuv420p[photo];")
        frame = "pad=1080:1920:0:300"
        size = 1080
    else:
        motion = "[0:v]format=yuv420p,loop=-1:1:0,settb=1/30,setpts=N[photo];"
        # A complete out-and-back in a short clip. Each leg lasts 20s on longer songs.
        leg = min(20, (duration - .5) / 2)
        frame = f"crop=1080:1920:x='(iw-ow)*(1-cos(PI*t/{max(.5,leg)}))/2':y=10:exact=1"
        size = 1940
    graph = (motion +
             "[2:v]format=rgba,loop=-1:1:0,settb=1/8,setpts=N,split[light][mask];"
             "[mask]alphaextract,geq=lum='lum(X,Y)*(.20-.10*cos(T*PI/3.8))'[pulse];"
             f"[light][pulse]alphamerge,scale={size}:{size},format=yuva420p[warm];"
             f"[photo][warm]overlay,{frame}[moving];"
             "[moving][3:v]overlay[shaded];"
             "[4:v]scale=1080:1920,format=yuva420p[sparks];"
             "[shaded][sparks]overlay[scene];[scene][5:v]overlay=0:115[branded];")
    end = min([3.2, duration] + [cue["start"] for cue in design["cues"]]) - 1/30
    if end > .40:
        fade = min(.42, (end - .25) / 2)
        graph += (f"[6:v]loop=-1:1:0,settb=1/30,setpts=N,format=rgba,fade=in:st=0.25:d={fade}:alpha=1,"
                  f"fade=out:st={end-fade}:d={fade}:alpha=1,trim=duration={end}[intro];"
                  f"[branded][intro]overlay=0:'{top}+12*(1-min(t/{end},1))':eof_action=pass[base];")
    else:
        graph += "[branded]null[base];"
    graph += f"[base][7:v]overlay=0:{top}:eof_action=pass,format=yuv420p[v]"
    graph, audio_filter = r.finish(graph, design)
    r.command(r.FFMPEG, "-hide_banner", "-v", "error", "-nostdin", "-y", "-filter_complex_threads", "3",
              "-i", str(directory / "picture.jpg"), "-i", audio, "-i", str(directory / "warm.png"),
              "-i", str(directory / "shade.png"), "-stream_loop", "-1", "-i", str(Path(__file__).with_name("warm-sparks.mkv")),
              "-i", str(directory / "badge.png"), "-i", str(directory / "intro.png"),
              "-f", "concat", "-safe", "0", "-i", str(words), "-filter_complex", graph,
              "-map", "[v]", "-map", "1:a:0", *audio_filter, "-t", str(duration),
              "-c:v", "libx264", "-threads", "4", "-preset", "superfast", "-crf", "21",
              "-pix_fmt", "yuv420p", "-c:a", "aac", "-b:a", "192k", "-movflags", "+faststart", output)
