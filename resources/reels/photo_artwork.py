"""Render photo reel styles with a shared safe-area text layer."""
import random

from template_artwork import circle, cover_image, gradient, intro_art, intro_filter, rgba, song_font


def zoom(zoom_factor, x=".5", y=".5"):
    return (f"[0:v]zoompan=z='{zoom_factor}':x='(iw-iw/zoom)*({x})':"
            f"y='(ih-ih/zoom)*({y})':d=1:s=1080x1920:fps=30,format=yuv420p")


def light(reel, directory):
    art = reel.Art(780, 1360)
    for x, y, radius, color in [(260, 550, 250, "FFA26A"), (460, 766, 306, "FFF0CC"), (160, 930, 150, "F0924F")]:
        gradient(reel, art, reel.radial(x, y, 0, x, y, radius),
                 [(0, rgba(color, .28)), (.6, rgba(color, .1)), (1, rgba(color, 0))])
    path = directory / "light-leak.png"
    art.png(path)
    return path


def sparks(reel, directory, layer):
    art = reel.Art(1080, 1500)
    rng = random.Random(3403 + layer)
    for _ in range(18):
        x, y = rng.uniform(25, 1055), rng.uniform(20, 730)
        size = rng.uniform(2, 5)
        for repeat in (0, 750):
            circle(reel, art, x, y + repeat, size * 2.5, rgba("E8732A", .13))
            circle(reel, art, x, y + repeat, size, rgba("FFD8A6", rng.uniform(.34, .72)))
    path = directory / f"spark-layer-{layer}.png"
    art.png(path)
    return path


def line_windows(cues, duration):
    """Start each line on its shared acoustic cue and keep it until the next starts."""
    starts = {}
    for cue in sorted(cues, key=lambda item: item.get("source") == "mms"):
        start = max(0, cue["start"])
        end = min(duration, cue["end"])
        if start < end:
            starts.setdefault(start, (end, cue["words"]))
    boundaries = sorted(starts)
    return [(start, boundaries[index + 1] if index + 1 < len(boundaries) else starts[start][0],
             starts[start][1]) for index, start in enumerate(boundaries)]


def words(reel, directory, design):
    duration = design["duration"]
    blank = directory / "photo-words-blank.png"
    reel.Art(936, 200).png(blank)
    manifest = ["ffconcat version 1.0"]

    def frame(path, length):
        if length > 0:
            manifest.extend([f"file {path.name}", "option framerate 1000", f"duration {length:.6f}"])

    previous = 0
    for index, (start, end, line) in enumerate(line_windows(design["cues"], duration)):
        frame(blank, start - previous)
        changes = {start, end}
        for word in line:
            changes.update((max(start, min(end, word["start"])), max(start, min(end, word["end"]))))
        changes = sorted(changes)
        for state, (left, right) in enumerate(zip(changes, changes[1:])):
            point = (left + right) / 2
            active = next((i for i, word in enumerate(line) if word["start"] <= point < word["end"]), None)
            art = reel.Art(936, 200)
            art.text([word["text"] for word in line], (32, 15, 872, 170), 57,
                     design["direction"] == "rtl", "800", rgba("FFFFFF"), active=active,
                     family=song_font(design.get("language")), shadow=True)
            path = directory / f"photo-line-{index}-{state}.png"
            art.png(path)
            frame(path, right - left)
        previous = end
    frame(blank, duration - previous)
    manifest.extend([f"file {blank.name}", "option framerate 1000"])
    path = directory / "photo-words.ffconcat"
    path.write_text("\n".join(manifest) + "\n")
    return path


def card_glow(reel, directory):
    # This small light is composited behind the opaque photo.
    art = reel.Art(180, 180)
    gradient(reel, art, reel.radial(90, 90, 0, 90, 90, 90),
             [(0, rgba("FFF0CC", .55)), (.35, rgba("FFA66D", .37)),
              (.7, rgba("EF7D41", .15)), (1, rgba("EF7D41", 0))])
    path = directory / "card-glow.png"
    art.png(path)
    return path


def render_photo(reel, directory, cover, audio, output, design):
    template, duration = design["template"], float(design["duration"])
    photo = directory / "photo-plate.jpg"
    prepare = ["-filter", "Lanczos", "-resize", "1320x2348^", "-gravity", "center", "-extent", "1320x2348"]
    if template == "photo_card":
        prepare += ["-blur", "0x28", "-modulate", "95,88,100"]
    reel.command("/usr/bin/magick", cover, "-auto-orient", *prepare, str(photo))
    logo = directory / "photo-badge.png"
    reel.watermark(logo, design.get("watermark", {}), photo)
    title = intro_art(reel, directory, design)
    extra = []
    if template == "light_leaks":
        graph = zoom("1.015+.105*(1-cos(2*PI*on/540))/2") + (
            "[base];[base][5:v]overlay=x='-760+1900*mod(t,5)/5':"
            "y='210+130*sin(2*PI*t/5)'[effect];")
        extra += ["-i", str(light(reel, directory))]
    elif template == "floating_sparks":
        graph = zoom("1.035+.012*sin(on/850)") + (
            "[base];[base][5:v]overlay=0:'-750-mod(t*24,750)'[slow];"
            "[slow][6:v]overlay=0:'-590-mod(t*46,750)'[effect];")
        extra += ["-i", str(sparks(reel, directory, 0)), "-i", str(sparks(reel, directory, 1))]
    else:
        card = reel.Art(810, 810)
        # A 780 px rounded photo sits inside transparent margins for the perspective warp.
        card_path = directory / "rounded-card.png"
        cover_image(reel, card, cover, directory, 780, 55, 15, 13)
        card.png(card_path)
        extra += ["-framerate", "30", "-i", str(card_path), "-framerate", "30", "-i", str(card_glow(reel, directory))]
        graph = (
            "[0:v]scale=1080:1920,format=yuv420p[base];"
            "[5:v]loop=-1:1:0,format=yuva444p,perspective="
            "x0='12+10*sin(on/90)':y0='12+10*sin(on/110)':"
            "x1='W-12+10*sin(on/90)':y1='12-10*sin(on/110)':"
            "x2='12-10*sin(on/90)':y2='H-12-10*sin(on/110)':"
            "x3='W-12-10*sin(on/90)':y3='H-12+10*sin(on/110)':"
            "sense=destination:eval=frame[card];"
            "[6:v]loop=-1:1:0,format=rgba,scale=w='2*trunc((156+20*sin(2*PI*t/3))/2)':h=ow:eval=frame[glow];"
            "[base][glow]overlay="
            "x='540+388*cos(2*PI*t/6)/max(abs(cos(2*PI*t/6)),abs(sin(2*PI*t/6)))-w/2':"
            "y='675+388*sin(2*PI*t/6)/max(abs(cos(2*PI*t/6)),abs(sin(2*PI*t/6)))-h/2'[edge];"
            "[edge][card]overlay=135:270[effect];"
        )
    top = 1045 if template == "photo_card" else 1020
    graph += (
        intro_filter(3, "effect", "intro")
        + f"[intro][2:v]overlay=72:{top}[lyrics];"
        + f"[lyrics][4:v]overlay={reel.BADGE_X}:{reel.BADGE_Y},format=yuv420p[v]"
    )
    graph, audio_filter = reel.finish(graph, design)
    reel.command(reel.FFMPEG, "-hide_banner", "-v", "error", "-nostdin", "-y", "-filter_complex_threads", "2",
                 "-framerate", "30", "-loop", "1", "-i", str(photo), "-i", audio,
                 "-f", "concat", "-safe", "0", "-i", str(words(reel, directory, design)),
                 "-framerate", "30", "-i", str(title), "-i", str(logo), *extra,
                 "-filter_complex", graph, "-map", "[v]", "-map", "1:a:0", *audio_filter, "-t", str(duration), "-c:v", "libx264",
                 "-threads", "4", "-preset", "veryfast", "-crf", "22", "-c:a", "aac", "-b:a", "192k",
                 "-movflags", "+faststart", output)
