"""Square-cover templates for the shared Pango and FFmpeg reel renderer."""
import ctypes as c
import os
import subprocess
from pathlib import Path
from xml.sax.saxutils import escape

from template_artwork import gradient, lyric_layer, rgba

WHITE = rgba("FFFFFF")
ORANGE = rgba("E8732A")
FONTS = {"ur": "Noto Nastaliq Urdu", "hi": "Noto Sans Devanagari",
         "ja": "Noto Sans JP", "ko": "Noto Sans KR"}


def font(language):
    if language in ("ps", "ar", "fa", "fa-ir", "fa_af", "fa_ir", "fa_iran", "prs"):
        return "Vazirmatn, Scheherazade New, Inter"
    return (FONTS[language] + ", " if language in FONTS else "") + "Inter, Vazirmatn"


def shape(r, art, words, size, family, rtl, active=None, weight=700, draw=None):
    """Measure actual ink, including marks and Nastaliq descenders, before centering."""
    layout = r.layout_create(art.context)
    try:
        r.base_direction(r.layout_context(layout), int(rtl))
        r.auto_direction(layout, 0)
        parts = [escape(word) for word in words]
        if active is not None:
            parts[active] = '<span foreground="#FF8534">' + parts[active] + '</span>'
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
    for size in range(58, 49, -1):
        if measure(words, size) <= 930:
            return [words], size
    if len(words) < 4:
        return [words], 50
    def score(i):
        a, b = measure(words[:i], 50), measure(words[i:], 50)
        return max(0, max(a, b) - 930), abs(a - b)
    cut = min(range(2, len(words) - 1), key=score)
    return [words[:cut], words[cut:]], 58


def contrast_floor(brightness):
    # Keep the bright end of the shaded background below 40% white.
    return max(0, 1 - .40 / max(.01, brightness))


INTRO_START, INTRO_FADE = .25, .42


def intro_end(design):
    end = min([3.2, design["duration"]] + [cue["start"] for cue in design["cues"]]) - 1/30
    return end if end >= INTRO_START + 2 * INTRO_FADE + 1.5 else 0


def camera_x(leg, subject_x=None):
    # Keep the central 65% of the 1940 px plate's available travel. If the
    # artwork supplies a normalized focus, reserve space on either side of it.
    left, right = .175 * 860, .825 * 860
    if subject_x is not None and 0 <= subject_x <= 1:
        center = subject_x * 1940
        left = max(left, center - 1080 + 150)
        right = min(right, center - 150)
        if left > right:
            # Near an edge, hold at the closest safe crop instead of panning away.
            left = right = max(0, min(center - 540, 860))
    return f"{(left+right)/2}-{(right-left)/2}*cos(PI*t/{max(.5, leg)})"


def band(r, art, center, height, opacity):
    edge = min(.42, height / 440)
    stops = [(0, 0), (.10, .06), (.23, .35), (.5-edge/2, .90), (.5, 1),
             (.5+edge/2, .90), (.77, .35), (.90, .06), (1, 0)]
    radius = min(199, height / 2 + 93)
    gradient(r, art, r.linear(0, center-radius, 0, center+radius),
             [(pos, (0, 0, 0, a * opacity)) for pos, a in stops])


def caption(r, art, design, words, current):
    rtl = design["direction"] == "rtl"
    family = design.get("site", {}).get("font") or font(design["language"])
    family = family.replace("Vazirmatn, sans-serif", "Vazirmatn, Scheherazade New, sans-serif")
    strings = [w["text"] for w in words]
    measure = lambda part, size: shape(r, art, part, size, family, rtl)[0]
    lines, target = rows(strings, measure)
    # Japanese alignment can return an entire sentence as one timed token.
    single = len(strings) == 1 and design["language"] == "ja" and measure(strings, 50) > 930
    if single:
        text = strings[0]
        cuts = [i for i in range(2, len(text)-1) if text[i] not in "、。？！）」』"]
        if cuts:
            cut = min(cuts, key=lambda i: abs(measure([text[:i]], 50) - measure([text[i:]], 50)))
            lines = [[text[:cut]], [text[cut:]]]
    size = min(fit(r, art, line, target, family, rtl, 230 // len(lines))[0] for line in lines)
    heights = [shape(r, art, line, size, family, rtl)[1] for line in lines]
    height = sum(heights) + 22 * (len(lines) - 1)
    band(r, art, 200, height, max(design.get("contrast", 0), .22 if design["template"] == "full_picture" else .56))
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
    family = design.get("site", {}).get("font") or font(design["language"])
    family = family.replace("Vazirmatn, sans-serif", "Vazirmatn, Scheherazade New, sans-serif")
    title = design.get("title", "")
    lines = [s for s in [title, *design.get("opening_lines", [])] if s]
    runs = []
    for i, text in enumerate(lines):
        main = i == 0 and title
        rtl = r.title_rtl(text)
        size, _, h = fit(r, art, [text], 88 if main else 36, family, rtl, 96 if main else 46, 900 if main else 500)
        runs.append((text, size, h, rtl, main))
    height = sum(run[2] for run in runs) + 12 * max(0, len(runs)-1) + (32 if title else 0)
    top = 200 - height / 2
    if runs:
        band(r, art, 200, height, max(design.get("contrast", 0), .22 if design["template"] == "full_picture" else .6))
    for text, size, h, rtl, main in runs:
        shape(r, art, [text], size, family, rtl, weight=900 if main else 500, draw=(540, top + h / 2, WHITE if main else rgba("F3E7DA")))
        top += h + 12
        if main:
            art.box(470, top + 5, 140, 4, 2, ORANGE)
            top += 32
    art.png(directory / "intro.png")


def badge(r, directory, selection, site=None):
    mode = selection.get("mode", "brand")
    path = directory / "badge.png"
    if mode == "logo":
        r.command("/usr/bin/magick", str(directory / "owner-logo.png"), "-resize", "680x72>",
                  "-background", "none", "-gravity", "center", "-extent", "1080x110", "PNG32:" + str(path))
        return
    art = r.Art(1080, 168 if mode == "brand" else 110)
    if mode == "brand":
        site = site or {}
        label = site.get("brand", "Shrang")
        rtl = site.get("direction") == "rtl"
        family = site.get("font", "Inter")
        weight = 600 if rtl else 700
        size, w, _ = fit(r, art, [label], 68 if rtl else 62, family, rtl, 96, weight)
        mark = directory / "mark.png"
        r.command("/usr/bin/magick", str(r.LOGO), "-trim", "+repage", "-resize", "x96",
                  "(", "+clone", "-background", "black", "-shadow", "65x4+0+2", ")",
                  "+swap", "-background", "none", "-layers", "merge", "+repage", "PNG32:" + str(mark))
        image = r.surface_load(os.fsencode(mark))
        # The site's 96 px mark has 58 px of ink, 11 px inside the shadow.
        left = round((1080 - 58 - 16 - w) / 2)
        r.source_image(art.context, image, left - 11 + (w + 16 if rtl else 0), -5)
        r.paint_alpha(art.context, 1)
        r.surface_destroy(image)
        shape(r, art, [label], size, family, rtl, weight=weight,
              draw=(left + (0 if rtl else 74) + w / 2, 48, WHITE))
        shape(r, art, ["shrang.com"], 31, "Inter", False, weight=600,
              draw=(540, 127, rgba("FFFFFF", .85)))
    elif mode == "name":
        label = selection["name"]
        rtl = r.title_rtl(label)
        family = font(selection.get("locale", "en"))
        size, _, _ = fit(r, art, [label], 39, family, rtl, 76, 600)
        shape(r, art, [label], size, family, rtl, weight=600, draw=(540, 55, rgba("FFFFFF", .92)))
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


def story_shots(starts, duration):
    """Keep the first appearance of each illustration on its lyric boundary."""
    if len(starts) != 4 or starts[0] != 0:
        raise ValueError("Missing scene timing")
    shots = []
    for part, (start, end) in enumerate(zip(starts, starts[1:] + [duration])):
        if end - start < .1:
            raise ValueError("Unusable scene timing")
        count = max(1, round((end - start) / 8.4))
        if (end - start) / count > 10.25:
            count += 1
        for take in range(count):
            # Return to the opening image at the close when there is room for a coda.
            source = 0 if part == 3 and count >= 3 and take == count - 1 else part
            shots.append((start + (end - start) * take / count, source))
    return shots


def paper_edges(path):
    """Measure continuous near-white margins on a thumbnail, not individual highlights."""
    n = 160
    raw = subprocess.check_output(["/usr/bin/magick", str(path), "-auto-orient",
                                   "-background", "white", "-alpha", "remove", "-resize", f"{n}x{n}!",
                                   "-colorspace", "Gray", "-depth", "8", "gray:-"], timeout=10)
    rows = [raw[i:i+n] for i in range(0, n*n, n)]
    columns = list(zip(*rows))

    def depth(lines):
        for i, line in enumerate(lines[:24]):
            if sum(v >= 232 for v in line) < .73 * n:
                return (i + 2) / n if i else 0
        return 0  # A large light area can be open sky.

    return depth(columns), depth(rows), depth(columns[::-1]), depth(rows[::-1])


def illustration(r, directory, path, index, focus):
    # Crop paper first, then frame the portrait around the subject, including square covers.
    left, top, right, bottom = paper_edges(path)
    info = r.command("/usr/bin/magick", str(path), "-auto-orient", "-format", "%w %h",
                     "info:", stdout=subprocess.PIPE).stdout
    width, height = map(int, info.split())
    x, y = (width * focus[0] / 100, height * focus[1] / 100)
    w = int(min(width * (1-left-right), height * (1-top-bottom) * 9/16))
    h = int(w * 16/9)
    a = round(max(width * left, min(x-w/2, width * (1-right)-w)))
    b = round(max(height * top, min(y-h/2, height * (1-bottom)-h)))
    target = directory / f"art-{index}.png"
    r.command("/usr/bin/magick", str(path), "-auto-orient", "-crop", f"{w}x{h}+{a}+{b}",
              "+repage", "-resize", "1440x2560!", "-strip", "PNG24:" + str(target))
    return str(target), (max(0, min(1, (x-a)/w)), max(0, min(1, (y-b)/h)))


def camera_move(i, frames, focus):
    # Ease through alternating wide, detail, tracking and pullback shots.
    moves = [(1.02, 1.17, .24, .72), (1.23, 1.08, .8, .18),
             (1.13, 1.18, .10, .90), (1.20, 1.025, .78, .28),
             (1.05, 1.21, .85, .24), (1.18, 1.11, .12, .85)]
    z0, z1, x0, x1 = moves[i % len(moves)]
    ease = f"(.5-.5*cos(PI*on/{frames-1}))"

    def axis(dim, point, start, finish):
        # Keep movement anchored at the face even on a cover with an off-centre subject.
        room = min(.5, point, 1-point)
        return (f"({dim}-{dim}/zoom)*({point:.5f}+{room:.5f}*"
                f"({2*start-1:.4f}+({2*(finish-start):.4f})*{ease}))")
    x = axis("iw", focus[0], x0, x1)
    y = axis("ih", focus[1], .7 if i % 2 else .25, .28 if i % 2 else .72)
    return (f"zoompan=z='{z0}+({z1-z0:.4f})*{ease}':x='{x}':y='{y}':"
            f"d={frames}:s=810x1440:fps=30,setsar=1,settb=1/30")


def scene_background(r, directory, cover, visuals, duration):
    files, starts = visuals["files"], visuals["starts"]
    if not starts:
        # Reverse only the five-second source. Exclude both repeated endpoints.
        return ["-i", files[0]], (
            "[8:v]fps=30,scale=1080:1920,split[fwd][rev];"
            "[rev]reverse,trim=start_frame=1:end_frame=149,setpts=PTS-STARTPTS[back];"
            "[fwd][back]concat=n=2:v=1:a=0,loop=loop=-1:size=298:start=0,settb=1/30,setpts=N[moving];")
    shots = story_shots(starts, duration)
    cuts = [shot[0] for shot in shots] + [duration]
    fades = [0] + [min(.75, (b-a)*.5, (c-b)*.5)
                   for a, b, c in zip(cuts, cuts[1:], cuts[2:])] + [0]
    inputs, graph, centers = [], [], []
    for j, path in enumerate([cover, *files]):
        focus = (visuals.get("focus") if not j else None) or [50, 50]
        art, center = illustration(r, directory, path, j, focus)
        centers.append(center)
        inputs += ["-i", art]
        labels = [f"[s{i}]" for i, (_, src) in enumerate(shots) if src == j]
        graph.append(f"[{8+j}:v]scale=2160:3840,format=yuv444p,split={len(labels)}" + "".join(labels))
    for i, (start, src) in enumerate(shots):
        length = cuts[i+1]-start + (fades[i]+fades[i+1])/2
        move = camera_move(i, int(length*30)+3, centers[src])
        graph.append(f"[s{i}]{move}[p{i}]")
    graph.append("[p0]null[m0]")
    for i in range(1, len(shots)):
        graph.append(f"[m{i-1}][p{i}]xfade=transition=fade:duration={fades[i]:.5f}:"
                     f"offset={cuts[i]-fades[i]/2:.5f}[m{i}]")
    graph.append(f"[m{len(shots)-1}]scale=1080:1920,setsar=1,format=yuv420p[moving]")
    return inputs, ";".join(graph) + ";"


def render_picture(r, directory, cover, audio, output, design):
    duration = float(design["duration"])
    square = design["template"] == "full_picture"
    plates(r, directory, cover, square)
    # Sample the text strip once across the whole pan, never vary it frame by frame.
    # The square's mirror plate already contains its shading.
    plate, crop, gain = (("shade.png", "1080x220+0+1345", 1.0) if square
                         else ("picture.jpg", "1940x260+0+1280", .9))
    samples = r.command("/usr/bin/magick", str(directory / plate), "-crop", crop, "+repage",
                        "-resize", "36x6!", "-colorspace", "Gray", "-depth", "8", "gray:-",
                        stdout=subprocess.PIPE).stdout
    design["contrast"] = contrast_floor(sorted(samples)[int(.9 * len(samples))] / 255 * gain)
    badge(r, directory, design["watermark"], design.get("site"))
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
        glide = camera_x(leg, design.get("subject_x"))
        frame = f"crop=1080:1920:x='{glide}':y=10:exact=1"
        size = 1940
    graph = (motion +
             "[2:v]format=rgba,loop=-1:1:0,settb=1/8,setpts=N,split[light][mask];"
             "[mask]alphaextract,geq=lum='lum(X,Y)*(.20-.10*cos(T*PI/3.8))'[pulse];"
             f"[light][pulse]alphamerge,scale={size}:{size},format=yuva420p[warm];"
             f"[photo][warm]overlay,{frame}[moving];"
             "[moving][3:v]overlay[shaded];"
             "[4:v]scale=1080:1920,format=yuva420p[sparks];"
             "[shaded][sparks]overlay[scene];[scene][5:v]overlay=0:115[branded];")
    extra = []
    if design.get("visuals"):
        extra, background = scene_background(r, directory, cover, design["visuals"], duration)
        graph = background + "[moving][3:v]overlay[scene];[scene][5:v]overlay=0:115[branded];"
    end = intro_end(design)
    if end:
        fade = INTRO_FADE
        graph += (f"[6:v]loop=-1:1:0,settb=1/30,setpts=N,format=rgba,fade=in:st={INTRO_START}:d={fade}:alpha=1,"
                  f"fade=out:st={end-fade}:d={fade}:alpha=1,trim=duration={end}[intro];"
                  f"[branded][intro]overlay=0:'{top}+12*(1-min(t/{end},1))':eof_action=pass[base];")
    else:
        graph += "[branded]null[base];"
    graph += f"[base][7:v]overlay=0:{top}:eof_action=pass,format=yuv420p[v]"
    graph, audio_filter = r.finish(graph, design)
    # Preserve the original free-style encode. Bound phone playback bursts for AI footage.
    encode = (["-preset", "medium", "-crf", "23", "-maxrate", "1200k", "-bufsize", "2400k"]
              if design.get("visuals") else ["-preset", "superfast", "-crf", "21"])
    r.command(r.FFMPEG, "-hide_banner", "-v", "error", "-nostdin", "-y", "-filter_complex_threads", "3",
              "-i", str(directory / "picture.jpg"), "-i", audio, "-i", str(directory / "warm.png"),
              "-i", str(directory / "shade.png"), "-stream_loop", "-1", "-i", str(Path(__file__).with_name("warm-sparks.mkv")),
              "-i", str(directory / "badge.png"), "-i", str(directory / "intro.png"),
              "-f", "concat", "-safe", "0", "-i", str(words), *extra, "-filter_complex", graph,
              "-map", "[v]", "-map", "1:a:0", *audio_filter, "-t", str(duration),
              "-c:v", "libx264", "-threads", "4", *encode,
              "-pix_fmt", "yuv420p", "-c:a", "aac", "-b:a", "192k", "-movflags", "+faststart", output)
