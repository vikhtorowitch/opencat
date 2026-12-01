# -*- coding: utf-8 -*-
"""Генератор логотипа OpenCat: бейдж с градиентом + белый силуэт головы кота.
PNG (RGBA) + многоразмерный ICO. Без внешних зависимостей."""
import os
import struct
import zlib

OUT = os.path.dirname(os.path.abspath(__file__))

# --- геометрия в системе 1000x1000 ---
HEAD = (500.0, 585.0, 305.0, 300.0)
EAR_L = ((258.0, 455.0), (185.0, 105.0), (470.0, 305.0))
EAR_R = ((742.0, 455.0), (815.0, 105.0), (530.0, 305.0))
EYE_L = (383.0, 560.0, 52.0, 66.0)
EYE_R = (617.0, 560.0, 52.0, 66.0)
NOSE = ((470.0, 655.0), (530.0, 655.0), (500.0, 700.0))
WHISKERS = [
    ((300.0, 640.0), (430.0, 655.0), 9.0),
    ((300.0, 690.0), (430.0, 688.0), 9.0),
    ((700.0, 640.0), (570.0, 655.0), 9.0),
    ((700.0, 690.0), (570.0, 688.0), 9.0),
]

BADGE = (500.0, 500.0, 480.0, 480.0)   # скруглённый квадрат: cx, cy, half-w, half-h
BADGE_R = 130.0

C1 = (37, 99, 235)     # #2563eb
C2 = (14, 165, 233)    # #0ea5e9


def in_triangle(px, py, a, b, c):
    def sign(p1, p2, p3):
        return (p1[0] - p3[0]) * (p2[1] - p3[1]) - (p2[0] - p3[0]) * (p1[1] - p3[1])
    d1 = sign((px, py), a, b)
    d2 = sign((px, py), b, c)
    d3 = sign((px, py), c, a)
    return not ((d1 < 0 or d2 < 0 or d3 < 0) and (d1 > 0 or d2 > 0 or d3 > 0))


def in_ellipse(px, py, cx, cy, rx, ry):
    if rx <= 0 or ry <= 0:
        return False
    dx = (px - cx) / rx
    dy = (py - cy) / ry
    return dx * dx + dy * dy <= 1.0


def in_round_rect(px, py, cx, cy, hw, hh, r):
    dx = abs(px - cx) - (hw - r)
    dy = abs(py - cy) - (hh - r)
    if dx <= 0 or dy <= 0:
        return abs(px - cx) <= hw and abs(py - cy) <= hh
    return dx * dx + dy * dy <= r * r


def seg_dist(px, py, a, b):
    ax, ay = a
    bx, by = b
    dx, dy = bx - ax, by - ay
    L2 = dx * dx + dy * dy
    if L2 == 0:
        return ((px - ax) ** 2 + (py - ay) ** 2) ** 0.5
    t = max(0.0, min(1.0, ((px - ax) * dx + (py - ay) * dy) / L2))
    return ((px - (ax + t * dx)) ** 2 + (py - (ay + t * dy)) ** 2) ** 0.5


def cat_inside(px, py, detail=True):
    if not in_ellipse(px, py, *HEAD):
        if not (in_triangle(px, py, *EAR_L) or in_triangle(px, py, *EAR_R)):
            return False
    if in_ellipse(px, py, *EYE_L) or in_ellipse(px, py, *EYE_R):
        return False
    if in_triangle(px, py, *NOSE):
        return False
    if detail:
        for a, b, w in WHISKERS:
            if seg_dist(px, py, a, b) <= w / 2.0:
                return False
    return True


def render(size, ss=4, badge=True):
    """RGBA: бейдж с линейным градиентом + белый кот."""
    step = 1000.0 / size
    detail = size >= 48  # на мелких размерах усы сливаются в пятна
    buf = bytearray()
    for y in range(size):
        buf.append(0)
        for x in range(size):
            cov_badge = 0
            cov_cat = 0
            for sy in range(ss):
                for sx in range(ss):
                    px = (x + (sx + 0.5) / ss) * step
                    py = (y + (sy + 0.5) / ss) * step
                    if not badge or in_round_rect(px, py, *BADGE, BADGE_R):
                        cov_badge += 1
                        if cat_inside(px, py, detail):
                            cov_cat += 1
            n = ss * ss
            a_badge = cov_badge / n
            a_cat = cov_cat / n
            if a_badge <= 0:
                buf.extend((0, 0, 0, 0))
                continue
            # цвет бейджа: диагональный градиент
            t = (x + y) / (2.0 * max(1, size - 1))
            r = int(round(C1[0] + (C2[0] - C1[0]) * t))
            g = int(round(C1[1] + (C2[1] - C1[1]) * t))
            b = int(round(C1[2] + (C2[2] - C1[2]) * t))
            # накладываем белого кота поверх бейджа
            k = a_cat / a_badge if a_badge > 0 else 0.0
            r = int(round(r + (255 - r) * k))
            g = int(round(g + (255 - g) * k))
            b = int(round(b + (255 - b) * k))
            buf.extend((r, g, b, int(round(255 * a_badge))))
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
    with open(os.path.join(OUT, 'logo.png'), 'wb') as f:
        f.write(png_bytes(256, render(256, ss=4)))
    with open(os.path.join(OUT, 'logo-180.png'), 'wb') as f:
        f.write(png_bytes(180, render(180, ss=4)))
    ico = [(s, png_bytes(s, render(s, ss=8 if s <= 32 else (4 if s <= 128 else 3)))) for s in (16, 32, 48, 64, 128, 256)]
    with open(os.path.join(OUT, 'favicon.ico'), 'wb') as f:
        f.write(ico_bytes(ico))
    print('ok: logo.png(256), logo-180.png, favicon.ico')


if __name__ == '__main__':
    main()
