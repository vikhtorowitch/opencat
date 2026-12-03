# -*- coding: utf-8 -*-
"""Логотип и фавикон для набора Plywood Atelier.

Знак: стопка фанерных листов в изометрии на графитовой плашке:
одна верхняя грань, боковины и две светлые «клеевые» полосы.
Палитра — из style.css темы. Без зависимостей.
"""
import os
import struct
import zlib

OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'assets', 'art')

BG_TOP = (25, 22, 17)
BG_BOT = (35, 29, 22)
WOOD_TOP = (228, 196, 160)
WOOD_BOT = (198, 159, 116)
SIDE_L = (178, 123, 72)
SIDE_L2 = (150, 99, 54)
SIDE_R = (143, 94, 49)
SIDE_R2 = (118, 75, 37)
GLUE = (243, 231, 212)
GLUE_L = (208, 182, 150)
GLUE_R = (191, 164, 133)

SIZE = 1000.0
CX = 500.0
HW = 268.0          # половина ширины ромба
HH = 134.0          # половина высоты ромба (2:1)
TH = 232.0          # общая высота боковин
TOP_Y = 396.0       # центр верхней грани
STRIPES = ((64.0, 82.0), (150.0, 168.0))   # клеевые полосы от нижней кромки верхней грани


def lerp(a, b, t):
    return a + (b - a) * t


def mix(c1, c2, t):
    t = max(0.0, min(1.0, t))
    return (lerp(c1[0], c2[0], t), lerp(c1[1], c2[1], t), lerp(c1[2], c2[2], t))


def in_round_rect(px, py, cx, cy, hw, hh, r):
    dx = abs(px - cx) - (hw - r)
    dy = abs(py - cy) - (hh - r)
    if dx <= 0 or dy <= 0:
        return abs(px - cx) <= hw and abs(py - cy) <= hh
    return dx * dx + dy * dy <= r * r


def sample(px, py):
    dx = px - CX
    adx = abs(dx)
    if adx > HW:
        return None

    drop = adx * (HH / HW)
    top_edge = TOP_Y - (HH - drop)
    mid_edge = TOP_Y + (HH - drop)
    bottom = mid_edge + TH

    if py < top_edge or py > bottom:
        return None

    if py <= mid_edge:
        t = (py - top_edge) / max(1e-6, mid_edge - top_edge)
        return mix(WOOD_TOP, WOOD_BOT, 0.10 + 0.72 * t)

    t = py - mid_edge
    for lo, hi in STRIPES:
        if lo <= t <= hi:
            k = (t - lo) / (hi - lo)
            base = GLUE_L if dx < 0 else GLUE_R
            return mix(base, GLUE, 0.25 + 0.75 * k)

    g = max(0.0, min(1.0, t / TH))
    if dx < 0:
        return mix(SIDE_L, SIDE_L2, g)
    return mix(SIDE_R, SIDE_R2, g)


def render(size, ss=4):
    step = SIZE / size
    n = ss * ss
    buf = bytearray()

    for y in range(size):
        buf.append(0)
        for x in range(size):
            covered = 0
            marked = 0
            r = g = b = 0.0
            for sy in range(ss):
                for sx in range(ss):
                    px = (x + (sx + 0.5) / ss) * step
                    py = (y + (sy + 0.5) / ss) * step
                    if not in_round_rect(px, py, 500, 500, 462, 462, 126):
                        continue
                    covered += 1
                    c = sample(px, py)
                    if c:
                        marked += 1
                        r += c[0]
                        g += c[1]
                        b += c[2]

            if covered == 0:
                buf.extend((0, 0, 0, 0))
                continue

            t = y / max(1, size - 1)
            bg = (lerp(BG_TOP[0], BG_BOT[0], t), lerp(BG_TOP[1], BG_BOT[1], t),
                  lerp(BG_TOP[2], BG_BOT[2], t))

            if marked:
                k = marked / covered
                px_col = mix(bg, (r / marked, g / marked, b / marked), k)
            else:
                px_col = bg

            buf.extend((int(round(px_col[0])), int(round(px_col[1])),
                        int(round(px_col[2])), int(round(255 * covered / n))))
    return bytes(buf)


def png_bytes(size, pixels):
    raw = zlib.compress(pixels, 9)

    def chunk(tag, data):
        return (struct.pack('>I', len(data)) + tag + data
                + struct.pack('>I', zlib.crc32(tag + data) & 0xFFFFFFFF))

    ihdr = struct.pack('>IIBBBBB', size, size, 8, 6, 0, 0, 0)
    return (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', ihdr)
            + chunk(b'IDAT', raw) + chunk(b'IEND', b''))


def ico_bytes(images):
    count = len(images)
    header = struct.pack('<HHH', 0, 1, count)
    offset = 6 + 16 * count
    entries = b''
    body = b''
    for size, data in images:
        w = 0 if size >= 256 else size
        entries += struct.pack('<BBBBHHII', w, w, 0, 0, 1, 32, len(data), offset)
        body += data
        offset += len(data)
    return header + entries + body


def main():
    os.makedirs(OUT, exist_ok=True)
    open(os.path.join(OUT, 'logo.png'), 'wb').write(png_bytes(256, render(256, 4)))
    open(os.path.join(OUT, 'logo-180.png'), 'wb').write(png_bytes(180, render(180, 4)))
    ico = [(s, png_bytes(s, render(s, 8 if s <= 32 else (4 if s <= 128 else 3))))
           for s in (16, 32, 48, 64, 128, 256)]
    open(os.path.join(OUT, 'favicon.ico'), 'wb').write(ico_bytes(ico))
    print('ok: assets/art/logo.png, logo-180.png, favicon.ico')


if __name__ == '__main__':
    main()
