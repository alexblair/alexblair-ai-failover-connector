#!/usr/bin/env python3
"""本地生成 1544x500 的 wordpress.org banner 备用图（无外部图像服务）。"""
import math
import os
import numpy as np
from PIL import Image, ImageDraw, ImageFont

W, H = 1544, 500
FB = "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf"
FR = "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf"
OUT = "/alexblair/windir/www/alexblair_synology_me/daynote/wp-content/plugins/alexblair-ai-failover-connector/.wordpress-org-assets/banners"
os.makedirs(OUT, exist_ok=True)

NAVY = (16, 24, 40)
MUTED = (71, 84, 103)
BLUE = (37, 99, 235)
INDIGO = (79, 70, 229)
GREEN = (16, 185, 129)
VIOLET = (139, 92, 246)


def font(size, bold=False):
    return ImageFont.truetype(FB if bold else FR, size)


def gradient(c1, c2):
    a = np.linspace(0, 1, W, dtype=np.float32)[None, :, None]
    arr = np.array(c1)[None, None, :] * (1 - a) + np.array(c2)[None, None, :] * a
    arr = np.repeat(arr, H, axis=0)
    return Image.fromarray(arr.astype(np.uint8), "RGB")


def shadow_round(d, box, radius, blur=8):
    x0, y0, x1, y1 = box
    d.rounded_rectangle((x0 + 4, y0 + 8, x1 + 4, y1 + 8), radius=radius, fill=(30, 41, 59, 28))


def wrap(text, f, draw, maxw):
    words = text.split()
    lines, cur = [], ""
    for w in words:
        t = (cur + " " + w).strip()
        if draw.textlength(t, font=f) <= maxw:
            cur = t
        else:
            if cur:
                lines.append(cur)
            cur = w
    if cur:
        lines.append(cur)
    return lines


def brand(d, text="ALEXBLAIR  /  AI FAILOVER CONNECTOR"):
    d.text((80, 58), text, font=font(21, True), fill=BLUE)
    d.rounded_rectangle((80, 96, 142, 100), radius=2, fill=BLUE)


def headline(d, lines, y=132, size=60):
    f = font(size, True)
    for i, line in enumerate(lines):
        d.text((78, y + i * (size + 8)), line, font=f, fill=NAVY)


def subtext(d, text, y):
    f = font(25)
    for i, line in enumerate(wrap(text, f, d, 690)):
        d.text((80, y + i * 36), line, font=f, fill=MUTED)


def chips(d, labels, y):
    x = 80
    f = font(19, True)
    for lab in labels:
        w = int(d.textlength(lab, font=f)) + 34
        d.rounded_rectangle((x, y, x + w, y + 42), radius=21,
                            fill=(255, 255, 255), outline=(210, 220, 240), width=2)
        d.text((x + 17, y + 9), lab, font=f, fill=NAVY)
        x += w + 12


def lane(d, points, color, width):
    d.line(points, fill=color, width=width, joint="curve")


def node(d, x, y, color, r=15):
    d.ellipse((x - r - 4, y - r - 4, x + r + 4, y + r + 4), fill=(*color, 40))
    d.ellipse((x - r, y - r, x + r, y + r), fill=(255, 255, 255), outline=color, width=5)


def make_routing():
    img = gradient((248, 250, 252), (226, 233, 255)).convert("RGBA")
    ov = Image.new("RGBA", img.size, (0, 0, 0, 0))
    d = ImageDraw.Draw(ov)
    x0 = 815
    for i, col in enumerate([BLUE, INDIGO, VIOLET]):
        pts = []
        for x in range(x0, W + 10, 5):
            y = 250 + i * 58 + 74 * math.sin((x - x0) / 175 + i * 0.7)
            pts.append((x, int(y)))
        lane(d, pts, (*col, 45), 30)
        if i == 1:
            for j in range(0, len(pts) - 8, 16):
                lane(d, pts[j:j + 9], (*col, 255), 9)
        else:
            lane(d, pts, (*col, 255), 9)
    for (x, y, c) in [(880, 250, BLUE), (1120, 310, INDIGO), (1380, 250, VIOLET), (1500, 350, BLUE)]:
        node(d, x, y, c)
    img = Image.alpha_composite(img, ov).convert("RGB")
    d = ImageDraw.Draw(img)
    brand(d)
    headline(d, ["Never lose your", "AI connection"])
    subtext(d, "Multi-account failover, cost-aware routing and per-model capability data for the WordPress AI Client. Output is escaped text and block content only.", 272)
    chips(d, ["FAILOVER", "COST ROUTING", "CAPABILITY DATA"], 408)
    d.rectangle((0, H - 8, W, H), fill=BLUE)
    return img


def make_pool():
    img = gradient((249, 250, 253), (229, 232, 255)).convert("RGBA")
    ov = Image.new("RGBA", img.size, (0, 0, 0, 0))
    d = ImageDraw.Draw(ov)
    cards = [(885, 84, BLUE), (935, 172, INDIGO), (985, 260, VIOLET), (1035, 348, GREEN)]
    for i, (x, y, c) in enumerate(cards):
        shadow_round(d, (x, y, x + 450, y + 78), 18)
        d.rounded_rectangle((x, y, x + 450, y + 78), radius=18, fill=(255, 255, 255, 245),
                            outline=(*c, 160), width=3)
        d.ellipse((x + 20, y + 24, x + 54, y + 58), fill=(*c, 255))
        d.rounded_rectangle((x + 76, y + 25, x + 76 + 230 - i * 25, y + 35), radius=5, fill=(*c, 190))
        d.rounded_rectangle((x + 76, y + 45, x + 76 + 150 + i * 18, y + 55), radius=5, fill=(207, 216, 235, 255))
        if i < 3:
            d.line((x + 430, y + 78, x + 470, y + 92, x + 500, y + 88), fill=(*c, 180), width=3)
    node(d, 1490, 300, INDIGO, 22)
    img = Image.alpha_composite(img, ov).convert("RGB")
    d = ImageDraw.Draw(img)
    brand(d)
    headline(d, ["One connector.", "Every account."])
    subtext(d, "Up to 20 accounts with priority, weight and relative cost routing, circuit breaker cooldowns, fallback chains and per-feature model pools.", 272)
    chips(d, ["20 ACCOUNTS", "FAILOVER", "FEATURE POOLS"], 408)
    d.rectangle((0, H - 8, W, H), fill=INDIGO)
    return img


def make_compat():
    img = gradient((250, 249, 255), (228, 232, 252)).convert("RGBA")
    ov = Image.new("RGBA", img.size, (0, 0, 0, 0))
    d = ImageDraw.Draw(ov)
    x0, y0, tw, th, gap = 905, 92, 92, 78, 22
    colors = [BLUE, GREEN, BLUE, VIOLET, BLUE, GREEN, BLUE, BLUE, VIOLET, GREEN, BLUE, BLUE, BLUE, GREEN, BLUE]
    idx = 0
    for r in range(3):
        for c in range(5):
            x = x0 + c * (tw + gap)
            y = y0 + r * (th + gap)
            col = colors[idx % len(colors)]
            idx += 1
            shadow_round(d, (x, y, x + tw, y + th), 14)
            d.rounded_rectangle((x, y, x + tw, y + th), radius=14, fill=(255, 255, 255, 240),
                                outline=(*col, 170), width=3)
            d.ellipse((x + 14, y + 16, x + 34, y + 36), fill=(*col, 255))
            d.rounded_rectangle((x + 14, y + 48, x + 66, y + 56), radius=4, fill=(207, 216, 235, 255))
            if col == GREEN:
                d.line((x + 58, y + 26, x + 66, y + 34, x + 80, y + 16), fill=(*col, 255), width=4)
            d.line((x + tw, y + th // 2, x + tw + gap, y + th // 2), fill=(160, 175, 210, 160), width=2)
    img = Image.alpha_composite(img, ov).convert("RGB")
    d = ImageDraw.Draw(img)
    brand(d)
    headline(d, ["Know what your model", "can really do."], size=54)
    subtext(d, "195 presets, per-model capability and modality detection from /models, provenance labels and manual overrides. OpenAI-compatible and Anthropic.", 288)
    chips(d, ["195 PRESETS", "DUAL PROTOCOL", "INSPECTION"], 418)
    d.rectangle((0, H - 8, W, H), fill=VIOLET)
    return img


for name, fn in [("concept-1-routing", make_routing), ("concept-2-pool", make_pool), ("concept-3-compat", make_compat)]:
    img = fn()
    p1544 = os.path.join(OUT, f"banner-1544x500-{name}.png")
    p772 = os.path.join(OUT, f"banner-772x250-{name}.png")
    img.save(p1544)
    img.resize((772, 250), Image.LANCZOS).save(p772)
    print(name, img.size, os.path.getsize(p1544), os.path.getsize(p772))
