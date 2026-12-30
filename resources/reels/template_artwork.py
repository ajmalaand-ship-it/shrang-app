"""Template-specific artwork composed through the shared reel renderer."""
import math
import os
import random

X, TEXT_WIDTH, CENTER = 48, 864, 480
INTRO_START = 2.35
INTRO_END = 3.0
CINEMATIC_FONT = "Scheherazade New"


def song_font(language):
    if language == "ur":
        return "Noto Nastaliq Urdu, Vazirmatn"
    if language in ("ar", "fa", "fa-ir", "fa_af", "fa_ir", "ps"):
        return "Vazirmatn"
    if language == "hi":
        return "Noto Sans Devanagari, Droid Sans Devanagari"
    if language == "ja":
        return "Noto Sans JP Thin, Droid Sans Japanese"
    if language == "ko":
        return "Noto Sans KR Thin, Droid Sans Fallback"
    return "Inter"


def intro_art(reel, directory, design):
    path = directory / "intro.png"
    art = reel.Art(1080, 1180)
    title = design.get("title", "")
    lines = design.get("opening_lines", [])[:2]
    if title or lines:
        rtl = design.get("direction") == "rtl"
        font = song_font(design.get("language"))
        start = 590 - 55 * len(lines)
        text(reel, art, title, (108, start, 864, 166), 68, 800, rtl, 2, font, shadow=True, fit=True)
        for index, line in enumerate(lines):
            text(reel, art, line, (108, start + 172 + 110 * index, 864, 106),
                 40, 500, rtl, 2, font, shadow=True, fit=True)
    art.png(path)
    return path


def end_card(reel, directory, payload):
    art = reel.Art(1080, 1920)
    art.box(0, 0, 1080, 1920, 0, rgba("130D0B"))
    mark = directory / "end-mark.png"
    reel.command("/usr/bin/magick", str(reel.LOGO), "-trim", "+repage", "-resize", "140x140",
                 "-gravity", "center", "-background", "none", "-extent", "140x140", f"PNG32:{mark}")
    image = reel.surface_load(os.fsencode(mark))
    reel.source_image(art.context, image, 470, 490)
    reel.paint(art.context)
    reel.surface_destroy(image)
    rtl = payload["direction"] == "rtl"
    font = song_font(payload["locale"])
    text(reel, art, payload["brand"], (120, 674, 840, 118), 80, 800, rtl, 1, font)
    text(reel, art, payload["tagline"], (110, 803, 860, 136), 48, 600, rtl, 2, font)
    art.box(336, 1010, 408, 95, 48, rgba("F0924F"))
    text(reel, art, "shrang.com", (336, 1010, 408, 95), 40, 700, family="Inter", color=rgba("1C110D"))
    still = directory / "end-card.png"
    art.png(still)


def caption_start(design):
    return INTRO_END if any(design.get("opening_lines", [])) else 2.7


def intro_filter(input_index, source, output):
    return (f"[{input_index}:v]loop=-1:1:0,format=rgba,"
            f"fade=t=out:st={INTRO_START}:d={INTRO_END - INTRO_START:.2f}:alpha=1,"
            f"trim=duration={INTRO_END}[intro-title];"
            f"[{source}][intro-title]overlay=0:0:eof_action=pass:repeatlast=0[{output}];")


def rgba(value, alpha=1):
    return (*(int(value[i:i + 2], 16) / 255 for i in (0, 2, 4)), alpha)


def gradient(reel, art, pattern, stops):
    for offset, color in stops:
        reel.color_stop(pattern, offset, *color)
    reel.set_source(art.context, pattern)
    reel.paint(art.context)
    reel.pattern_destroy(pattern)


def text(reel, art, value, area, size, weight=400, rtl=False, limit=1, family="Vazirmatn",
         color=(1, .95, .88, 1), center=True, spacing=0, shadow=False, fit=False):
    if not value:
        return
    x, y, width, height = area
    layout = reel.header_text(art, value, width, size, weight, rtl, limit, family, spacing)
    step = size * 1.18
    if fit:
        measured = reel.c.c_int()
        while True:
            reel.layout_size(layout, None, reel.c.byref(measured))
            if size <= 18 or (not reel.is_ellipsized(layout) and measured.value <= height):
                break
            reel.unref(layout)
            size -= 3
            layout = reel.header_text(art, value, width, size, weight, rtl, limit, family, spacing)
        step = max(size * 1.18, measured.value / max(1, reel.line_count(layout)))
    try:
        reel.save(art.context)
        reel.rectangle(art.context, x, y, width, height)
        reel.clip(art.context)
        reel.draw_header_text(art, layout, x, y + (height - step * reel.line_count(layout)) / 2,
                              width, step, rtl, color[3], shadow, color, center)
        reel.restore(art.context)
    finally:
        reel.unref(layout)


def legacy_title(reel, output, title):
    art = reel.Art(920, 300)
    text(reel, art, title, (0, 0, 920, 300), 69, 700, reel.title_rtl(title), 2, color=(1, 1, 1, 1))
    raw = output.with_name("legacy-title-raw.png")
    art.png(raw)
    reel.command("/usr/bin/magick", str(raw), "-trim", "+repage", "-bordercolor", "none",
                 "-border", "20", f"PNG32:{output}")


def cover_image(reel, art, cover, workspace, size, radius, x=0, y=0):
    path = workspace / "cover-thumbnail.png"
    reel.command("/usr/bin/magick", cover, "-auto-orient", "-thumbnail", f"{size}x{size}^", "-gravity", "center",
                 "-extent", f"{size}x{size}", f"PNG32:{path}")
    picture = reel.surface_load(os.fsencode(path))
    reel.save(art.context)
    art.rounded(x, y, size, size, radius)
    reel.clip(art.context)
    reel.source_image(art.context, picture, x, y)
    reel.paint(art.context)
    reel.restore(art.context)
    reel.surface_destroy(picture)


def circle(reel, art, cx, cy, radius, color, stroke=0):
    reel.new_path(art.context)
    reel.arc(art.context, cx, cy, radius, 0, 2 * math.pi)
    reel.source(art.context, *color)
    if stroke:
        reel.line_width(art.context, stroke)
        reel.stroke(art.context)
    else:
        reel.fill(art.context)


def line(reel, art, points, color, width):
    reel.new_path(art.context)
    reel.move(art.context, *points[0])
    for point in points[1:]:
        reel.line_to(art.context, *point)
    reel.source(art.context, *color)
    reel.line_width(art.context, width)
    reel.stroke(art.context)


def stage_background(reel, directory, cover, template):
    plate = directory / "template-background.jpg"
    if template in ("vinyl_spin", "bold_words"):
        art = reel.Art(1080, 1920)
        if template == "vinyl_spin":
            pattern = reel.radial(CENTER, 635, 0, CENTER, 635, 1310)
            colors = ("5A2A10", "1C120B", "0A0807")
        else:
            pattern = reel.linear(40, 0, 980, 1920)
            colors = ("F08A3A", "C9442E", "3A0F1E")
        gradient(reel, art, pattern, [(stop, rgba(color)) for stop, color in zip((0, .48, 1), colors)])
        if template == "bold_words":
            for cx, cy, radius, color in [(910, 550, 350, rgba("FFDCBD", .18)), (90, 1130, 275, rgba("612036", .23))]:
                glow = reel.Art(radius * 2, radius * 2)
                gradient(reel, glow, reel.radial(radius, radius, 0, radius, radius, radius),
                         [(0, color), (.7, (*color[:3], color[3] / 2)), (1, (*color[:3], 0))])
                reel.source_image(art.context, glow.surface, cx - radius, cy - radius)
                reel.paint(art.context)
                reel.context_destroy(glow.context)
                reel.surface_destroy(glow.surface)
        raw = directory / "template-plate.png"
        art.png(raw)
        veil = ".16"
        blur = "0x22" if template == "vinyl_spin" else "0x5"
        reel.command("/usr/bin/magick", cover, "-auto-orient", "-resize", "1080x1920^",
                     "-gravity", "center", "-extent", "1080x1920", "-blur", blur,
                     "(", str(raw), "-alpha", "set", "-channel", "A", "-evaluate", "multiply", veil,
                     "+channel", ")", "-compose", "over", "-composite",
                     "-seed", "1212", "-attenuate", ".09", "+noise", "Gaussian", str(plate))
    else:
        blur = ("-blur", "0x31", "-modulate", "95,105,100") if template == "now_playing" else ()
        reel.command("/usr/bin/magick", cover, "-auto-orient", "-resize", "1188x2112^", "-gravity", "center",
                     "-extent", "1188x2112", *blur, "-seed", "1212", "-attenuate", ".09", "+noise", "Gaussian", str(plate))
    return plate


def vinyl(reel, directory, cover):
    art = reel.Art(1080, 1920)
    text(reel, art, "NOW PLAYING", (X, 922, TEXT_WIDTH, 38), 28, 700, family="Inter", color=rgba("FFB27A"), spacing=4)
    # Tonearm stays stationary above the rotating record.
    circle(reel, art, 835, 303, 42, rgba("1C120E"))
    circle(reel, art, 835, 303, 27, rgba("594333"))
    line(reel, art, [(835, 303), (809, 431), (737, 531)], rgba("20130D"), 24)
    line(reel, art, [(835, 303), (809, 431), (737, 531)], rgba("DCC2AB"), 12)
    line(reel, art, [(742, 520), (727, 543)], rgba("FFB27A"), 19)
    fixture = directory / "art.png"
    art.png(fixture)

    record = reel.Art(730, 730)
    circle(reel, record, 365, 365, 364, rgba("120D0B"))
    reel.save(record.context)
    record.rounded(1, 1, 728, 728, 364)
    reel.clip(record.context)
    gradient(reel, record, reel.linear(0, 730, 730, 0),
             [(0, rgba("080707")), (.43, rgba("181315")), (.5, rgba("423235")),
              (.59, rgba("181315")), (1, rgba("080707"))])
    reel.restore(record.context)
    for radius in range(163, 362, 5):
        circle(reel, record, 365, 365, radius, rgba("FDE1D2", .12 if radius % 3 else .20), 1)
    cover_image(reel, record, cover, directory, 300, 150, 215, 215)
    circle(reel, record, 365, 365, 149, rgba("FFE9DB", .3), 2)
    circle(reel, record, 365, 365, 10, rgba("0A0807"))
    spinning = directory / "motion.png"
    record.png(spinning)
    glow = reel.Art(920, 920)
    gradient(reel, glow, reel.radial(460, 460, 120, 460, 460, 460),
             [(0, rgba("EC6E20", .65)), (.7, rgba("FF8D35", .28)), (1, rgba("EF6420", 0))])
    glow_path = directory / "glow.png"
    glow.png(glow_path)
    return fixture, spinning, glow_path


def now_playing(reel, directory, cover, design, offset):
    art = reel.Art(1080, 1920)
    label = " ".join(design["title"].split()[:2])
    text(reel, art, label, (126, 807 + offset, 708, 62), 41, 800, reel.title_rtl(label), 1, shadow=True)
    circle(reel, art, CENTER, 976 + offset, 39, rgba("FFFFFF"))
    art.box(CENTER - 12, 960 + offset, 8, 32, 3, rgba("201621"))
    art.box(CENTER + 4, 960 + offset, 8, 32, 3, rgba("201621"))
    for direction in [-1, 1]:
        x = CENTER + direction * 118
        line(reel, art, [(x + direction * 9, 959 + offset), (x - direction * 11, 976 + offset),
                         (x + direction * 9, 993 + offset)], rgba("FFFFFF", .88), 6)
        line(reel, art, [(x - direction * 16, 959 + offset), (x - direction * 16, 993 + offset)], rgba("FFFFFF", .88), 5)
    fixture = directory / "art.png"
    art.png(fixture)
    picture = reel.Art(600, 600)
    cover_image(reel, picture, cover, directory, 600, 58)
    moving = directory / "motion.png"
    picture.png(moving)
    return fixture, moving


def progress(reel, directory, duration):
    def clock(seconds):
        return f"{seconds // 60}:{seconds % 60:02d}"

    concat = directory / "progress.ffconcat"
    frames = ["ffconcat version 1.0"]
    for second in range(math.ceil(duration) + 1):
        art = reel.Art(648, 82)
        art.box(0, 10, 648, 8, 4, rgba("FFFFFF", .25))
        width = min(648, 648 * second / duration)
        if width > 0:
            art.box(0, 10, width, 8, min(4, width / 2), rgba("FFB27A"))
        circle(reel, art, min(640, max(8, width)), 14, 8, rgba("FFFFFF"))
        text(reel, art, clock(second), (0, 26, 180, 46), 28, 600, family="Inter", center=False)
        text(reel, art, clock(round(duration)), (468, 26, 180, 46), 28, 600, True, family="Inter", center=False)
        path = directory / f"progress-{second}.png"
        art.png(path)
        frames.extend([f"file {path.name}", "option framerate 1", "duration 1"])
    concat.write_text("\n".join(frames) + "\n")
    return concat


def cinematic_dust(reel, directory):
    art = reel.Art(1200, 2040)
    rng = random.Random(1729)
    for _ in range(72):
        x, y = rng.uniform(0, 1200), rng.uniform(0, 2040)
        radius = rng.uniform(1.8, 6.8)
        opacity = rng.uniform(.07, .28)
        circle(reel, art, x, y, radius * 1.8, rgba("FFE7C9", opacity * .29))
        circle(reel, art, x, y, radius, rgba("FFF0CD", opacity))
    raw = directory / "dust-art.png"
    art.png(raw)
    dust = directory / "dust.png"
    reel.command("/usr/bin/magick", str(raw), "-channel", "RGBA", "-blur", "0x1.8",
                 "+channel", f"PNG32:{dust}")
    return dust


def bold_word(reel, art, word, area, rtl, active):
    x, y, width, height = area
    size = 218
    layout = header_layout = None
    try:
        layout = reel.header_text(art, word, width, size, 900, rtl, 1)
        reel.set_width(layout, -1)
        ink = reel.Rect()
        reel.line_extents(reel.get_line(layout, 0), reel.c.byref(ink), None)
        fit = min(1, (width - 24) / max(1, ink.w), (height - 24) / max(1, ink.h))
        if fit < 1:
            header_layout = reel.header_text(art, word, width, int(size * fit), 900, rtl, 1)
            reel.set_width(header_layout, -1)
        line = reel.get_line(header_layout or layout, 0)
        reel.line_extents(line, reel.c.byref(ink), None)
        left = x + (width - ink.w - 12 if rtl else 12)
        top = y + (height - ink.h) / 2
        reel.glyph_shadow(art.context, reel.show_layout_line, line, left - ink.x, top - ink.y, 1)
        reel.source(art.context, *(rgba("E8732A") if active else rgba("FFF8F2")))
        reel.move(art.context, left - ink.x, top - ink.y)
        reel.show_layout_line(art.context, line)
    finally:
        if header_layout:
            reel.unref(header_layout)
        if layout:
            reel.unref(layout)


def lyric_layer(reel, directory, design, template):
    """Sparse overlays keyed to the approved shared word timing."""
    cues, duration = design["cues"], design["duration"]
    rtl = design["direction"] == "rtl"
    picture = template in ("full_picture", "moving_camera")
    width = (1920 if design.get("wide") else 1080) if picture else 912
    regions = {"full_picture": (1255, 400), "moving_camera": (1200, 400),
               "vinyl_spin": (950, 284), "now_playing": (1040, 196),
               "cinematic_poster": (860, 380), "bold_words": (380, 852)}
    y, height = regions[template]
    blank = directory / "words-blank.png"
    reel.Art(width, height).png(blank)
    changes = {0., duration}
    for cue in cues:
        changes.update([max(0, cue["start"]), min(duration, cue["end"])])
        if template == "cinematic_poster":
            changes.update(cue["start"] + step / 30 for step in range(1, 10)
                           if cue["start"] + step / 30 < min(duration, cue["end"]))
        else:
            changes.update(max(0, min(duration, word["start"])) for word in cue["words"])
    changes = sorted(changes)
    entries = ["ffconcat version 1.0"]
    for number, (start, end) in enumerate(zip(changes, changes[1:])):
        if end - start < .001:
            continue
        point = (start + end) / 2
        available = [i for i, cue in enumerate(cues) if cue["start"] <= point < cue["end"]]
        path = blank
        if available:
            index = min(available, key=lambda i: cues[i].get("source") == "mms")
            words = cues[index]["words"]
            current = next((i for i, word in enumerate(words) if word["start"] <= point < word["end"]), None)
            art = reel.Art(width, height)
            if picture:
                from picture_artwork import caption
                caption(reel, art, design, words, current)
            elif template == "cinematic_poster":
                line_id = cues[index]["line_id"]
                partner_id = line_id + (1 if line_id % 2 else -1)
                candidates = [i for i, cue in enumerate(cues) if cue["line_id"] == partner_id]
                pair = [index]
                if candidates:
                    pair.append(min(candidates, key=lambda i: abs(cues[i]["start"] - point)))
                pair.sort(key=lambda i: cues[i]["line_id"])
                reveal = min(1., (point - cues[index]["start"]) / .30)
                ease = 1 - (1 - reveal) ** 3
                for row, member in enumerate(pair):
                    member_words = [word["text"] for word in cues[member]["words"]]
                    current_line = member == index
                    offset = round(17 * (1 - ease)) if current_line else 0
                    ink = rgba("F3D9A8", .12 + .88 * ease) if current_line else rgba("FFFFFF")
                    art.text(member_words, (X + 18, 16 + row * 179 + offset, TEXT_WIDTH - 36, 166),
                             75, rtl, "Regular", ink, family=CINEMATIC_FONT, shadow=True)
            elif template == "bold_words":
                if current is not None:
                    page = current // 4 * 4
                    step = 207
                    for row, word in enumerate(words[page:current + 1]):
                        bold_word(reel, art, word["text"], (X + 10, row * step, TEXT_WIDTH - 20, step),
                                  rtl, page + row == current)
            else:
                size = 66 if template == "vinyl_spin" else 57
                art.text([word["text"] for word in words], (X + 10, 0, TEXT_WIDTH - 20, height), size, rtl,
                         "800",
                         rgba("FFD2AE") if template == "vinyl_spin" else rgba("FFFFFF"),
                         active=current, shadow=True)
            path = directory / f"words-{number}.png"
            art.png(path)
        entries.extend([f"file {path.name}", "option framerate 1000", f"duration {end - start:.6f}"])
    entries.extend([f"file {blank.name}", "option framerate 1000"])
    path = directory / "words.ffconcat"
    path.write_text("\n".join(entries) + "\n")
    return path, y


def render_template(reel, directory, cover, audio, output, design):
    template, duration = design["template"], design["duration"]
    plate = stage_background(reel, directory, cover, template)
    logo = directory / "badge.png"
    reel.watermark(logo, design.get("watermark", {}), plate)
    title = intro_art(reel, directory, design)
    offset = 0 if design["cues"] else 128
    # Leave the top strip above the sleeve clear throughout its zoom.
    inset = template == "now_playing" and not offset and design.get("watermark", {}).get("mode", "brand") != "clean"
    sleeve, center = (490, 540) if inset else (600, 505)
    extra = []
    motion_graph = ""
    if template == "vinyl_spin":
        art, moving, glow = vinyl(reel, directory, cover)
        extra += ["-framerate", "30", "-i", str(moving), "-framerate", "30", "-i", str(glow)]
        motion_graph = (
            "[6:v]loop=-1:1:0,format=rgba,scale=w='880+32*sin(t*2)':h=ow:eval=frame[glow];"
            f"[base][glow]overlay=x='480-w/2':y='{665 + offset}-h/2'[light];"
            "[5:v]loop=-1:1:0,format=rgba,rotate=2*PI*t/5:c=none[record];"
            f"[light][record]overlay=115:{300 + offset}[motion];"
        )
    elif template == "now_playing":
        art, moving = now_playing(reel, directory, cover, design, offset)
        extra += ["-framerate", "30", "-i", str(moving), "-f", "concat", "-safe", "0", "-i", str(progress(reel, directory, duration))]
        motion_graph = (
            f"[5:v]loop=-1:1:0,format=rgba,scale=w='{sleeve}+20*(1-cos(t/4))/2':h=ow:eval=frame[zoom];"
            f"[art][zoom]overlay=x='480-w/2':y='{center + offset}-h/2'[photo];"
            f"[photo][6:v]overlay=156:{873 + offset}[motion];"
        )
    elif template == "cinematic_poster":
        art = directory / "art.png"
        reel.Art(1080, 1920).png(art)
        extra += ["-framerate", "1", "-i", str(cinematic_dust(reel, directory))]
    elif template == "bold_words":
        art = directory / "art.png"
        reel.Art(1080, 1920).png(art)
        bars = reel.equalizer(directory, audio)
        extra += ["-f", "rawvideo", "-pixel_format", "rgba",
                  "-video_size", "252x84", "-framerate", "15", "-i", str(bars)]
        motion_graph = (
            "[5:v]format=rgba,lutrgb=r=255:g=255:b=255,scale=160:33[bars];"
            "[art][bars]overlay=400:1200[motion];"
        )
    else:
        raise ValueError("Unknown reel template")

    background = "[0:v]scale=1080:1920,format=yuv420p"
    if template == "cinematic_poster":
        background = (
            "[0:v]zoompan=z='1.065+0.075*(1-cos(on/520))':"
            "x='(iw-iw/zoom)*(0.5+0.25*sin(on/385))':"
            "y='(ih-ih/zoom)*(0.48+0.30*sin(on/600))':d=1:s=1080x1920:fps=30,"
            "format=yuv420p,eq=brightness='0.006*sin(2*PI*t/6)+0.004*sin(2*PI*t/2.7)':eval=frame"
        )
    if template == "vinyl_spin":
        stage = background + "[base];" + motion_graph + f"[motion][2:v]overlay=0:{offset}[stage];"
    elif template == "cinematic_poster":
        stage = (background + "[base];[base][5:v]overlay=x='-60+11*sin(t/12)':y='-60+16*sin(t/23)'[dust];"
                 "[dust][2:v]overlay=0:0[stage];")
    elif motion_graph:
        stage = background + "[base];[base][2:v]overlay=0:0[art];" + motion_graph + "[motion]null[stage];"
    else:
        stage = background + "[base];[base][2:v]overlay=0:0[stage];"
    badge_base = "stage"
    if design["cues"]:
        words, y = lyric_layer(reel, directory, design, template)
        words_input = 5 + extra.count("-i")
        extra += ["-f", "concat", "-safe", "0", "-i", str(words)]
        stage += f"[stage][{words_input}:v]overlay=0:{y}:enable='gte(t,{caption_start(design)})'[words];"
        badge_base = "words"
    graph = stage + intro_filter(4, badge_base, "intro") + f"[intro][3:v]overlay={reel.BADGE_X}:{reel.BADGE_Y},format=yuv420p[v]"
    graph, audio_filter = reel.finish(graph, design)
    reel.command(reel.FFMPEG, "-hide_banner", "-v", "error", "-nostdin", "-y", "-filter_complex_threads", "2",
                 "-framerate", "30", "-loop", "1", "-i", str(plate), "-i", audio, "-framerate", "1", "-i", str(art),
                 "-framerate", "1", "-i", str(logo), "-framerate", "30", "-i", str(title), *extra,
                 "-filter_complex", graph, "-map", "[v]", "-map", "1:a:0", *audio_filter, "-t", str(duration),
                 "-c:v", "libx264", "-threads", "4", "-preset", "veryfast", "-crf", "22",
                 "-c:a", "aac", "-b:a", "192k", "-movflags", "+faststart", output)
