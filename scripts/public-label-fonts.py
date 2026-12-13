"""Regenerate small language-label fonts from the checked-in OFL fonts with fonttools[woff]."""
from pathlib import Path
from fontTools import subset
from fontTools.ttLib import TTFont

root = Path(__file__).resolve().parents[1] / "public/css"
for source, label in [
    ("hindi/noto-sans-devanagari", "हिन्दी"),
    ("noto-sans-jp/noto-sans-jp-homepage", "日本語"),
    ("noto-sans-kr/noto-sans-kr-084", "국"),
    ("noto-sans-kr/noto-sans-kr-085", "한어"),
]:
    font = TTFont(root / (source + ".woff2"))
    assert all(ord(char) in font.getBestCmap() for char in label)
    subsetter = subset.Subsetter()
    subsetter.populate(text=label)
    subsetter.subset(font)
    font.save(root / (source + "-label.woff2"))
