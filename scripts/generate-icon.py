#!/usr/bin/env python3
"""生成插件图标：与 banner 同风格的路由/故障转移抽象标记（无文字）。

输出：
  .wordpress-org-assets/icon-128x128.png
  .wordpress-org-assets/icon-256x256.png
  .wordpress-org-assets/icon.svg

用法：python3 scripts/generate-icon.py
"""
import os
import numpy as np
from PIL import Image, ImageDraw

S = 1024
OUT = "/alexblair/windir/www/alexblair_synology_me/daynote/wp-content/plugins/alexblair-ai-failover-connector/.wordpress-org-assets"
os.makedirs(OUT, exist_ok=True)

BLUE = (37, 99, 235)
INDIGO = (79, 70, 229)
VIOLET = (139, 92, 246)
GREEN = (16, 185, 129)
WHITE = (255, 255, 255)


def base_gradient():
    yy, xx = np.mgrid[0:S, 0:S].astype(np.float32)
    t = (xx / S * 0.55 + yy / S * 0.45)
    t = np.clip(t, 0, 1)[:, :, None]
    a = np.array(BLUE, dtype=np.float32)[None, None, :]
    b = np.array(INDIGO, dtype=np.float32)[None, None, :]
    c = np.array(VIOLET, dtype=np.float32)[None, None, :]
    arr = np.where(t < 0.5, a + (b - a) * (t / 0.5), b + (c - b) * ((t - 0.5) / 0.5))
    return Image.fromarray(arr.astype(np.uint8), "RGB").convert("RGBA")


def rounded_mask(size, margin, radius):
    m = Image.new("L", (size, size), 0)
    ImageDraw.Draw(m).rounded_rectangle(
        (margin, margin, size - margin, size - margin), radius=radius, fill=255
    )
    return m


def curve(p0, p1, p2, steps=60):
    pts = []
    for i in range(steps + 1):
        t = i / steps
        x = (1 - t) ** 2 * p0[0] + 2 * (1 - t) * t * p1[0] + t ** 2 * p2[0]
        y = (1 - t) ** 2 * p0[1] + 2 * (1 - t) * t * p1[1] + t ** 2 * p2[1]
        pts.append((int(x), int(y)))
    return pts


def make_png():
    bg = base_gradient()
    art = Image.new("RGBA", (S, S), (0, 0, 0, 0))
    d = ImageDraw.Draw(art)

    # 三条输入线路（代表多个账号），从左侧汇聚到中心节点。
    for y, alpha in ((300, 150), (512, 255), (724, 150)):
        pts = curve((210, y), (420, y), (545, 512))
        d.line(pts, fill=(*WHITE, alpha), width=34, joint="curve")
        d.ellipse((210 - 30, y - 30, 210 + 30, y + 30), fill=(*WHITE, 255))
        d.ellipse((210 - 13, y - 13, 210 + 13, y + 13), fill=(*INDIGO, 255))

    # 中心节点。
    d.ellipse((545 - 82, 512 - 82, 545 + 82, 512 + 82), fill=(*WHITE, 255))
    d.ellipse((545 - 28, 512 - 28, 545 + 28, 512 + 28), fill=(*BLUE, 255))

    # 一条健康的输出线路（绿色）带箭头，代表故障转移后仍可用。
    d.line((545, 512, 835, 512), fill=(*GREEN, 255), width=42)
    d.polygon([(835, 512 - 58), (920, 512), (835, 512 + 58)], fill=(*GREEN, 255))

    bg = Image.alpha_composite(bg, art)
    mask = rounded_mask(S, margin=40, radius=196)
    out = Image.new("RGBA", (S, S), (0, 0, 0, 0))
    out.paste(bg, (0, 0), mask)

    for size in (256, 128):
        small = out.resize((size, size), Image.LANCZOS)
        small.save(os.path.join(OUT, f"icon-{size}x{size}.png"))
        print("icon", size, os.path.getsize(os.path.join(OUT, f"icon-{size}x{size}.png")))


SVG = """<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" width="256" height="256" role="img" aria-label="AlexBlair AI Failover Connector">
  <defs>
    <linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="#2563eb"/>
      <stop offset="0.5" stop-color="#4f46e5"/>
      <stop offset="1" stop-color="#8b5cf6"/>
    </linearGradient>
  </defs>
  <rect x="10" y="10" width="236" height="236" rx="49" fill="url(#g)"/>
  <g fill="none" stroke="#ffffff" stroke-width="9" stroke-linecap="round">
    <path d="M52 75 C105 75 118 128 136 128" opacity="0.6"/>
    <path d="M52 128 C105 128 118 128 136 128"/>
    <path d="M52 181 C105 181 118 128 136 128" opacity="0.6"/>
  </g>
  <g fill="#ffffff">
    <circle cx="52" cy="75" r="8"/><circle cx="52" cy="128" r="8"/><circle cx="52" cy="181" r="8"/>
    <circle cx="136" cy="128" r="21"/>
  </g>
  <g fill="#4f46e5">
    <circle cx="52" cy="75" r="3.5"/><circle cx="52" cy="128" r="3.5"/><circle cx="52" cy="181" r="3.5"/>
    <circle cx="136" cy="128" r="7"/>
  </g>
  <path d="M136 128 H209" fill="none" stroke="#10b981" stroke-width="11" stroke-linecap="round"/>
  <path d="M205 104 L230 128 L205 152 Z" fill="#10b981"/>
</svg>
"""


def make_svg():
    path = os.path.join(OUT, "icon.svg")
    with open(path, "w", encoding="utf-8") as f:
        f.write(SVG)
    print("icon.svg", os.path.getsize(path))


if __name__ == "__main__":
    make_png()
    make_svg()
