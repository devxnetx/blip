#!/usr/bin/env python3
"""Render the Kostaa brand files: a white pin on black, and the word Kostaa in one colour.

The pin is the shape in resources/views/partials/logo.blade.php. Icons put it on a black plate, so they read on
light and dark screens. Logos are black for light places, and white (-white) for dark places.
The font comes from public/fonts, so nothing is downloaded.
"""

import math
from pathlib import Path

from fontTools.ttLib import TTFont
from fontTools.varLib.instancer import instantiateVariableFont
from PIL import Image, ImageChops, ImageDraw, ImageFont

ROOT = Path(__file__).resolve().parents[1]
BRAND = ROOT / "public" / "brand"
APP = ROOT.parent / "blip-app" / "assets"
FONT = ROOT / "public" / "fonts" / "sofia-sans-latin.woff2"
INK = (12, 12, 14, 255)
WHITE = (255, 255, 255, 255)

PIN_W = 64
PIN_H = 85
DIAMOND_HALF = 12 * math.sqrt(2)

ICON_SIZES = (16, 32, 48, 64, 128, 180, 192, 256, 512, 1024)
APP_SIZES = (180, 192, 512, 1024)
LOGO_HEIGHTS = (64, 128, 256, 512)
STACK_HEIGHTS = (128, 256, 512, 1024)
BANNERS = (
    ("banner-og.png", 1200, 630, "wide"),
    ("banner-facebook.png", 820, 312, "wide"),
    ("banner-x.png", 1500, 500, "wide"),
    ("banner-linkedin.png", 1584, 396, "wide"),
    ("banner-instagram.png", 1080, 1080, "stack"),
    ("banner-story.png", 1080, 1920, "story"),
    ("banner-youtube.png", 2560, 1440, "youtube"),
    ("banner-discord.png", 1920, 1080, "wide"),
)

SVG = """<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128" role="img">
<title>Kostaa</title>
<rect width="128" height="128" rx="30" fill="#0c0c0e"/>
<g fill="#fff" transform="translate(32 21.5)">
<path fill-rule="evenodd" d="M32 0a32 32 0 1 0 .001 0zM32 20a12 12 0 1 1-.001 0z"/>
<path d="M32 51.0294 48.9706 68 32 84.9706 15.0294 68z"/>
</g>
</svg>
"""


def font_path() -> Path:
    cache = Path("/tmp/kostaa-SofiaSans-700.ttf")
    if not cache.exists():
        font = TTFont(FONT)
        font.flavor = None
        instantiateVariableFont(font, {"wght": 700}, inplace=True)
        font.save(cache)
    return cache


def render_pin(target_h: int, color=INK) -> Image.Image:
    target_h = max(1, target_h)
    target_w = max(1, round(target_h * PIN_W / PIN_H))
    scale_up = 8 if target_h < 256 else 4
    width = target_w * scale_up
    height = target_h * scale_up
    scale = height / PIN_H
    image = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    draw = ImageDraw.Draw(image)
    cx, cy, radius = 32 * scale, 32 * scale, 32 * scale
    draw.ellipse((cx - radius, cy - radius, cx + radius, cy + radius), fill=color)
    half = DIAMOND_HALF * scale
    dcx, dcy = 32 * scale, 68 * scale
    draw.polygon(
        [(dcx, dcy - half), (dcx + half, dcy), (dcx, dcy + half), (dcx - half, dcy)],
        fill=color,
    )
    hole = Image.new("L", (width, height), 0)
    hole_draw = ImageDraw.Draw(hole)
    hole_r = 12 * scale
    hole_draw.ellipse((cx - hole_r, cy - hole_r, cx + hole_r, cy + hole_r), fill=255)
    image.putalpha(ImageChops.multiply(image.getchannel("A"), Image.eval(hole, lambda p: 255 - p)))
    return image.resize((target_w, target_h), Image.Resampling.LANCZOS)


def fit_pin(box: int, fill: float, color=INK) -> Image.Image:
    side = max(1, round(box * fill))
    pin = render_pin(side, color)
    if pin.width > side:
        pin = pin.resize((side, max(1, round(side * pin.height / pin.width))), Image.Resampling.LANCZOS)
    return pin


def place(canvas: Image.Image, pin: Image.Image) -> Image.Image:
    canvas.alpha_composite(
        pin,
        ((canvas.width - pin.width) // 2, (canvas.height - pin.height) // 2),
    )
    return canvas


def square_mark(size: int, fill: float, color=INK) -> Image.Image:
    return place(Image.new("RGBA", (size, size), (0, 0, 0, 0)), fit_pin(size, fill, color))


def app_plate(size: int) -> Image.Image:
    return place(Image.new("RGBA", (size, size), INK), fit_pin(size, 0.62, WHITE)).convert("RGB")


def icon(size: int) -> Image.Image:
    """The plate with round corners, and a bigger pin where there are few pixels."""
    big = size * 8 if size < 200 else size * 2
    plate = Image.new("L", (big, big), 0)
    ImageDraw.Draw(plate).rounded_rectangle((0, 0, big - 1, big - 1), radius=round(big * 0.235), fill=255)
    image = Image.new("RGBA", (big, big), INK)
    place(image, fit_pin(big, 0.74 if size <= 48 else 0.66, WHITE))
    image.putalpha(plate)
    return image.resize((size, size), Image.Resampling.LANCZOS)


def draw_word(px: int, color) -> Image.Image:
    font = ImageFont.truetype(font_path(), px)
    tracking = -0.03 * px
    widths = [font.getlength(char) for char in "Kostaa"]
    ascent, descent = font.getmetrics()
    pad = px // 2
    total = sum(widths) + tracking * 5
    image = Image.new("RGBA", (math.ceil(total) + pad * 2, ascent + descent + pad * 2), (*color[:3], 0))
    draw = ImageDraw.Draw(image)
    x = pad
    for char, width in zip("Kostaa", widths):
        draw.text((x, pad), char, font=font, fill=color)
        x += width + tracking
    return image.crop(image.getbbox())


def logo_horizontal(text_px: int, color=INK) -> Image.Image:
    word = draw_word(text_px, color)
    pin = render_pin(round(text_px * 1.3), color)
    gap = round(text_px * 0.3)
    height = max(pin.height, word.height)
    image = Image.new("RGBA", (pin.width + gap + word.width, height), (*color[:3], 0))
    image.alpha_composite(pin, (0, (height - pin.height) // 2))
    image.alpha_composite(word, (pin.width + gap, (height - word.height) // 2))
    return image


def logo_stack(text_px: int, color=INK) -> Image.Image:
    word = draw_word(text_px, color)
    pin = render_pin(round(text_px * 1.52), color)
    gap = round(text_px * 0.24)
    width = max(pin.width, word.width)
    image = Image.new("RGBA", (width, pin.height + gap + word.height), (*color[:3], 0))
    image.alpha_composite(pin, ((width - pin.width) // 2, 0))
    image.alpha_composite(word, ((width - word.width) // 2, pin.height + gap))
    return image


def at_height(image: Image.Image, height: int) -> Image.Image:
    ratio = height / image.height
    return image.resize((max(1, round(image.width * ratio)), height), Image.Resampling.LANCZOS)


def banner(width: int, height: int, layout: str) -> Image.Image:
    image = Image.new("RGB", (width, height), INK[:3])
    if layout in ("stack", "story"):
        logo = logo_stack(640, WHITE)
        max_h = int(height * (0.34 if layout == "story" else 0.56))
        max_w = int(width * 0.72)
    elif layout == "youtube":
        logo = logo_horizontal(480, WHITE)
        max_h, max_w = 320, 1200
    else:
        logo = logo_horizontal(480, WHITE)
        max_h = int(height * 0.58)
        max_w = int(width * 0.78)
    logo.thumbnail((max_w, max_h), Image.Resampling.LANCZOS)
    image.paste(logo, ((width - logo.width) // 2, (height - logo.height) // 2), logo)
    return image


def save(image: Image.Image, path: Path) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    image.save(path, optimize=True)


def main() -> None:
    BRAND.mkdir(parents=True, exist_ok=True)
    (BRAND / "icon.svg").write_text(SVG, encoding="utf-8")

    marks = {size: icon(size) for size in ICON_SIZES}
    for size, image in marks.items():
        save(image, BRAND / f"icon-{size}.png")
    save(marks[256], BRAND / "favicon.png")

    ico = marks[48]
    ico.save(
        ROOT / "public" / "favicon.ico",
        format="ICO",
        sizes=[(16, 16), (32, 32), (48, 48)],
        append_images=[marks[16], marks[32]],
    )

    for size in APP_SIZES:
        save(app_plate(size), BRAND / f"app-icon-{size}.png")

    for color, end in ((INK, ""), (WHITE, "-white")):
        horizontal = logo_horizontal(800, color)
        stacked = logo_stack(800, color)
        for height in LOGO_HEIGHTS:
            save(at_height(horizontal, height), BRAND / f"logo-h-{height}{end}.png")
        for height in STACK_HEIGHTS:
            save(at_height(stacked, height), BRAND / f"logo-stack-{height}{end}.png")

    for name, width, height, layout in BANNERS:
        save(banner(width, height, layout), BRAND / name)

    if APP.exists():
        save(app_plate(1024), APP / "icon.png")
        save(square_mark(1024, 0.6, WHITE), APP / "splash-icon.png")
        save(marks[48], APP / "favicon.png")
        save(square_mark(1024, 0.58, WHITE), APP / "android-icon-foreground.png")
        save(Image.new("RGB", (1024, 1024), INK[:3]), APP / "android-icon-background.png")
        mono = square_mark(1024, 0.58, WHITE)
        alpha = mono.getchannel("A")
        white = Image.new("RGBA", mono.size, (255, 255, 255, 0))
        white.putalpha(alpha)
        save(white, APP / "android-icon-monochrome.png")

    print(f"wrote {BRAND}")


if __name__ == "__main__":
    main()
