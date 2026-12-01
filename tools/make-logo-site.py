# -*- coding: utf-8 -*-
"""Логотип сайта: изометрический ящик в зелёном «бейдже» (как на референсе).
PNG + многоразмерный ICO. Без внешних зависимостей."""
import os
import struct
import zlib

OUT = os.path.dirname(os.path.abspath(__file__))

GREEN = (163, 230, 53)      # #a3e635
GREEN_D = (132, 204, 22)    # #84cc16
GREEN_L = (196, 245, 106)
BG = (10, 13, 9)
SIZE = 1000.0


def in_round_rect(px, py, cx, cy, hw, hh, r):
    dx = abs(px - cx) - (hw - r)
    dy = abs(py - cy) - (hh - r)
    if dx <= 0 or dy <= 0:
        return abs(px - cx) <= hw and abs(py - cy) <= hh
    return dx * dx + dy * dy <= r * r


def in_round_rect_ring(px, py, cx, cy, hw, hh, r, thick):
    return in_round_rect(px, py, cx, cy, hw, hh, r) and not in_round_rect(
        px, py, cx, cy, hw - thick, hh - thick, max(1.0, r - thick))


def in_triangle(px, py, a, b, c):
    def s(p1, p2, p3):
        return (p1[0] - p3[0]) * (p2[1] - p3[1]) - (p2[0] - p3[0]) * (p1[1] - p3[1])
    d1, d2, d3 = s((px, py), a, b), s((px, py), b, c), s((px, py), c, a)
    return not ((d1 < 0 or d2 < 0 or d3 < 0) and (d1 > 0 or d2 > 0 or d3 > 0))


# изометрический ящик (куб) в координатах 1000x1000
CX, CY = 500.0, 545.0
W, H = 320.0, 185.0      # половина ширины и высота боковой грани
DEPTH = 210.0            # высота верхней грани

TOP = [(CX, CY - DEPTH), (CX + W, CY - DEPTH + H * 0.5), (CX, CY - DEPTH + H), (CX - W, CY - DEPTH + H * 0.5)]
LEFT = [(CX - W, CY - DEPTH + H * 0.5), (CX, CY - DEPTH + H), (CX, CY + H), (CX - W, CY + H * 0.5)]
RIGHT = [(CX, CY - DEPTH + H), (CX + W, CY - DEPTH + H * 0.5), (CX + W, CY + H * 0.5), (CX, CY + H)]

# прорези-«планки» на боковых гранях
def in_poly(px, py, pts):
    # выпуклый многоугольник — через проверку знаков
    n = len(pts)
    sign = None
    for i in range(n):
        a, b = pts[i], pts[(i + 1) % n]
        v = (b[0] - a[0]) * (py - a[1]) - (b[1] - a[1]) * (px - a[0])
        if abs(v) < 1e-9:
            continue
        cur = v > 0
        if sign is None:
            sign = cur
        elif cur != sign:
            return False
    return True


def lerp(a, b, t):
    return a + (b - a) * t


def box_color(px, py):
    """Цвет ящика: светлее сверху, темнее справа."""
    if in_poly(px, py, TOP):
        return GREEN_L
    if in_poly(px, py, LEFT):
        return GREEN
    if in_poly(px, py, RIGHT):
        return GREEN_D
    return None


def render(size, ss=4, badge=True):
    step = SIZE / size
    buf = bytearray()
    for y in range(size):
        buf.append(0)
        for x in range(size):
            cov_badge = 0
            cov_border = 0
            col = [0.0, 0.0, 0.0]
            cov_box = 0
            for sy in range(ss):
                for sx in range(ss):
                    px = (x + (sx + 0.5) / ss) * step
                    py = (y + (sy + 0.5) / ss) * step
                    if badge:
                        if not in_round_rect(px, py, 500, 500, 470, 470, 130):
                            continue
                        cov_badge += 1
                        if in_round_rect_ring(px, py, 500, 500, 470, 470, 130, 34):
                            cov_border += 1
                    else:
                        cov_badge += 1
                    c = box_color(px, py)
                    if c:
                        cov_box += 1
                        col[0] += c[0]
                        col[1] += c[1]
                        col[2] += c[2]
            n = ss * ss
            if cov_badge == 0:
                buf.extend((0, 0, 0, 0))
                continue
            a_badge = cov_badge / n
            # фон бейджа: тёмный, слегка к низу светлее
            t = (y + x * 0.4) / size
            br = int(lerp(BG[0], 24, t))
            bg = int(lerp(BG[1], 32, t))
            bb = int(lerp(BG[2], 18, t))
            r, g, b = br, bg, bb
            # рамка с градиентом
            if cov_border:
                k = cov_border / n
                gt = (x + y) / (2.0 * max(1, size - 1))
                r = int(lerp(r, lerp(GREEN[0], GREEN_D[0], gt), k))
                g = int(lerp(g, lerp(GREEN[1], GREEN_D[1], gt), k))
                b = int(lerp(b, lerp(GREEN[2], GREEN_D[2], gt), k))
            # ящик
            if cov_box:
                k = cov_box / n
                cr = col[0] / cov_box
                cg = col[1] / cov_box
                cb = col[2] / cov_box
                r = int(lerp(r, cr, k))
                g = int(lerp(g, cg, k))
                b = int(lerp(b, cb, k))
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
    open(os.path.join(OUT, 'logo-site.png'), 'wb').write(png_bytes(256, render(256, 4)))
    open(os.path.join(OUT, 'logo-site-180.png'), 'wb').write(png_bytes(180, render(180, 4)))
    ico = [(s, png_bytes(s, render(s, 8 if s <= 32 else (4 if s <= 128 else 3)))) for s in (16, 32, 48, 64, 128, 256)]
    open(os.path.join(OUT, 'favicon-site.ico'), 'wb').write(ico_bytes(ico))
    print('ok: logo-site.png, logo-site-180.png, favicon-site.ico')


if __name__ == '__main__':
    main()
