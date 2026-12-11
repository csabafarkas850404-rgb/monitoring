#!/usr/bin/env python3
"""A ShowcaseScreenshotsTest PNG-jeiből (tests/Browser/screenshots/showcase-<nyelv>-<oldal>-<nézet>.png) WebP fájlokat
készít a public/images/showcase/<nyelv>/<oldal>-<nézet>.webp helyre (az asztali kép 1280 px széles).

Használat a projekt gyökeréből: python3 tests/Browser/showcase/optimize.py
"""
import re
from pathlib import Path

from PIL import Image

SRC = Path('tests/Browser/screenshots')
DST = Path('public/images/showcase')
DESKTOP_WIDTH = 1280

count = 0
for png in sorted(SRC.glob('showcase-*.png')):
    m = re.match(r'showcase-([a-z]{2})-(.+)-(desktop|mobile)\.png$', png.name)
    if not m:
        continue
    locale, page, view = m.groups()
    image = Image.open(png).convert('RGB')
    if view == 'desktop' and image.width > DESKTOP_WIDTH:
        image = image.resize((DESKTOP_WIDTH, round(image.height * DESKTOP_WIDTH / image.width)), Image.LANCZOS)
    out = DST / locale / f'{page}-{view}.webp'
    out.parent.mkdir(parents=True, exist_ok=True)
    image.save(out, 'WEBP', quality=82, method=6)
    count += 1

print(f'{count} kép -> {DST}')
