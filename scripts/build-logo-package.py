"""Builds the print-ready WAFA logo package in brand/print-ready/ from the official logo PNG.

The official logo exists only as a raster file (883 x 185 px, black + #19BAAB). This script
reconstructs it as vector artwork without redrawing anything:

  1. the black artwork is upscaled 16x, lightly smoothed per region (to remove the source's
     pixel staircase while keeping straight edges straight) and traced with potrace;
  2. the teal dot is fitted as a true circle from its pixel coverage;
  3. paths are written as absolute coordinates in the original pixel space, so SVG, PDF and
     PNG outputs share exactly the same geometry.

Fidelity is reported as pixel overlap (IoU) with the original at native size.
Requires: potrace, inkscape, Python with Pillow, numpy and reportlab.
Run: python3 scripts/build-logo-package.py
"""
import re
import shutil
import subprocess
import tempfile
from pathlib import Path

import numpy as np
from PIL import Image, ImageFilter
from reportlab.lib.colors import CMYKColor
from reportlab.lib.units import mm
from reportlab.pdfgen import canvas

ROOT = Path(__file__).resolve().parent.parent
SRC = ROOT / 'database/seeders/assets/wafa-logo.png'
OUT = ROOT / 'brand/print-ready'

TEAL_HEX, INK_HEX, DARK_HEX = '#19BAAB', '#000000', '#16191C'
# Print references. Teal: sRGB #19BAAB converted with the SWOP coated profile (C76 M1 Y44 K0),
# magenta rounded to 0 to avoid a warm cast. Black artwork: single ink K100 (sharp small text).
TEAL_CMYK = (0.76, 0.0, 0.44, 0.0)
INK_CMYK = (0.0, 0.0, 0.0, 1.0)
DARK_CMYK = (0.75, 0.65, 0.60, 0.90)   # rich black for the dark presentation panel only
WHITE_CMYK = (0.0, 0.0, 0.0, 0.0)

S = 16                 # trace upscale factor
MARGIN = 40            # clear space around the artwork, in source pixels (~25 % of logo height)
PDF_WIDTH_MM = 220     # artboard width; the artwork is vector, so it scales freely


def trace(tmp: Path):
    im = np.array(Image.open(SRC).convert('RGBA')).astype(float)
    alpha, rgb = im[:, :, 3] / 255, im[:, :, :3]
    is_teal = (np.abs(rgb - np.array([25, 186, 171])).sum(2) < 120) & (alpha > 0.02)

    # Teal dot -> circle with the same centre and area as its anti-aliased coverage.
    cov = np.where(is_teal, alpha, 0)
    ys, xs = np.nonzero(cov > 0.02)
    w = cov[ys, xs]
    circle = ((xs * w).sum() / w.sum() + 0.5, (ys * w).sum() / w.sum() + 0.5, float(np.sqrt(w.sum() / np.pi)))

    # Black artwork (the <=7 % opacity soft shadow under the wordmark falls below the threshold).
    black = np.where(is_teal, 0, alpha)
    big = Image.fromarray((black * 255).astype(np.uint8)).resize((black.shape[1] * S, black.shape[0] * S), Image.BICUBIC)
    blur = lambda r: np.array(big.filter(ImageFilter.GaussianBlur(r * S)))
    mono, word, tag = blur(1.2), blur(0.9), blur(0.5)   # monogram / wordmark / tagline
    h, wd = mono.shape
    yy, xx = np.mgrid[0:h, 0:wd]
    merged = np.where(xx < 300 * S, mono, np.where(yy < 128 * S, word, tag))
    pbm = tmp / 'black.pbm'
    Image.fromarray(np.where(merged >= 128, 0, 255).astype(np.uint8)).convert('1').save(pbm)
    svg = tmp / 'black.svg'
    subprocess.run(['potrace', str(pbm), '-s', '-o', str(svg), '--alphamax', '1.2', '--opttolerance', '0.5',
                    '--turdsize', '60', '-u', '10'], check=True)
    return svg, circle


def parse_paths(potrace_svg: Path):
    """Potrace SVG -> list of subpaths of absolute cubic segments in source-pixel coordinates."""
    text = potrace_svg.read_text()
    bitmap_h = float(re.search(r'viewBox="0 0 [\d.]+ ([\d.]+)"', text).group(1))
    tf = lambda x, y: (x * 0.1 / S, (bitmap_h - y * 0.1) / S)
    subpaths = []
    for d in re.findall(r' d="([^"]+)"', text):
        tokens = re.findall(r'[MmLlCcZz]|-?\d+(?:\.\d+)?', d)
        i, cmd, cur, start, sub = 0, None, (0.0, 0.0), (0.0, 0.0), None
        while i < len(tokens):
            t = tokens[i]
            if t in 'MmLlCcZz':
                cmd = t
                i += 1
                if t in 'Zz':
                    sub.append(('Z',))
                    subpaths.append(sub)
                    sub, cur = None, start
                continue
            nums = lambda n: [float(v) for v in tokens[i:i + n]]
            if cmd in 'Mm':
                x, y = nums(2)
                if cmd == 'm' and sub is None and subpaths:
                    x, y = cur[0] + x, cur[1] + y
                elif cmd == 'm':
                    x, y = cur[0] + x, cur[1] + y
                cur = start = (x, y)
                sub = [('M', cur)]
                cmd = 'l' if cmd == 'm' else 'L'
                i += 2
            elif cmd in 'Ll':
                x, y = nums(2)
                if cmd == 'l':
                    x, y = cur[0] + x, cur[1] + y
                cur = (x, y)
                sub.append(('L', cur))
                i += 2
            elif cmd in 'Cc':
                v = nums(6)
                if cmd == 'c':
                    v = [cur[0] + v[0], cur[1] + v[1], cur[0] + v[2], cur[1] + v[3], cur[0] + v[4], cur[1] + v[5]]
                cur = (v[4], v[5])
                sub.append(('C', (v[0], v[1]), (v[2], v[3]), cur))
                i += 6
        if sub:
            subpaths.append(sub)
    # convert potrace space (y up, 1/10 units) to source pixels (y down)
    out = []
    for sp in subpaths:
        conv = []
        for seg in sp:
            conv.append((seg[0], *[tf(*p) for p in seg[1:]]))
        out.append(conv)
    return out


def svg_d(subpaths):
    f = lambda p: f'{p[0]:.3f} {p[1]:.3f}'
    parts = []
    for sp in subpaths:
        for seg in sp:
            if seg[0] == 'M':
                parts.append('M' + f(seg[1]))
            elif seg[0] == 'L':
                parts.append('L' + f(seg[1]))
            elif seg[0] == 'C':
                parts.append('C' + ' '.join(f(p) for p in seg[1:]))
            else:
                parts.append('Z')
    return ''.join(parts)


def write_svg(path, d, circle, vb, ink, bg=None, title='WAFA logo'):
    x, y, w, h = vb
    cx, cy, r = circle
    rect = f'\n  <rect x="{x}" y="{y}" width="{w}" height="{h}" fill="{bg}"/>' if bg else ''
    path.write_text(f'''<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="{x} {y} {w} {h}" width="{w * PDF_WIDTH_MM / w:.2f}mm" height="{h * PDF_WIDTH_MM / w:.2f}mm">
  <title>{title}</title>
  <desc>Official WAFA logo, vector reconstruction of the approved artwork. Teal {TEAL_HEX} (approx. CMYK 76/0/44/0).</desc>{rect}
  <path id="wafa-artwork" fill="{ink}" fill-rule="nonzero" d="{d}"/>
  <circle id="wafa-dot" cx="{cx:.3f}" cy="{cy:.3f}" r="{r:.3f}" fill="{TEAL_HEX}"/>
</svg>
''')


def write_pdf(path, subpaths, circle, vb, ink_cmyk, bg_cmyk=None, title='WAFA logo'):
    x0, y0, w, h = vb
    k = PDF_WIDTH_MM * mm / w
    P = lambda p: ((p[0] - x0) * k, (y0 + h - p[1]) * k)
    c = canvas.Canvas(str(path), pagesize=(w * k, h * k), pageCompression=1)
    c.setTitle(title)
    c.setAuthor('WAFA')
    c.setSubject('Official WAFA logo — print-ready vector artwork (CMYK)')
    if bg_cmyk:
        c.setFillColor(CMYKColor(*bg_cmyk))
        c.rect(0, 0, w * k, h * k, stroke=0, fill=1)
    c.setFillColor(CMYKColor(*ink_cmyk))
    p = c.beginPath()
    for sp in subpaths:
        for seg in sp:
            if seg[0] == 'M':
                p.moveTo(*P(seg[1]))
            elif seg[0] == 'L':
                p.lineTo(*P(seg[1]))
            elif seg[0] == 'C':
                p.curveTo(*P(seg[1]), *P(seg[2]), *P(seg[3]))
            else:
                p.close()
    c.drawPath(p, stroke=0, fill=1, fillMode=0)   # nonzero winding, as in the SVG
    cx, cy, r = circle
    c.setFillColor(CMYKColor(*TEAL_CMYK))
    c.circle(*P((cx, cy)), r * k, stroke=0, fill=1)
    c.showPage()
    c.save()
    strip_fonts(path)


def strip_fonts(path):
    """reportlab always lists Helvetica in the page resources; the artwork uses no text, so remove it
    to keep printers' preflight free of font warnings."""
    from pypdf import PdfReader, PdfWriter
    from pypdf.generic import NameObject
    reader = PdfReader(str(path))
    writer = PdfWriter()
    for page in reader.pages:
        res = page[NameObject('/Resources')]
        if NameObject('/Font') in res:
            del res[NameObject('/Font')]
        writer.add_page(page)
    writer.add_metadata(reader.metadata or {})
    with open(path, 'wb') as fh:
        writer.write(fh)


def render_png(svg: Path, png: Path, width: int, background=None):
    cmd = ['inkscape', str(svg), '--export-type=png', f'--export-filename={png}', f'--export-width={width}']
    if background:
        cmd += [f'--export-background={background}', '--export-background-opacity=1']
    subprocess.run(cmd, check=True, capture_output=True)


def main():
    for sub in ['original', 'svg', 'pdf', 'png']:
        (OUT / sub).mkdir(parents=True, exist_ok=True)
    shutil.copy2(SRC, OUT / 'original/WAFA-logo-official-original-883x185.png')

    with tempfile.TemporaryDirectory() as t:
        tmp = Path(t)
        potrace_svg, circle = trace(tmp)
        subpaths = parse_paths(potrace_svg)

        a = np.array(Image.open(SRC).convert('RGBA'))[:, :, 3]
        ys, xs = np.nonzero(a > 128)
        vb = (int(xs.min()) - MARGIN, int(ys.min()) - MARGIN,
              int(xs.max() - xs.min() + 1) + 2 * MARGIN, int(ys.max() - ys.min() + 1) + 2 * MARGIN)
        d = svg_d(subpaths)

        variants = {
            'WAFA-logo-primary': dict(ink=INK_HEX, ink_cmyk=INK_CMYK, bg=None, title='WAFA logo — primary (transparent background)'),
            'WAFA-logo-white-background': dict(ink=INK_HEX, ink_cmyk=INK_CMYK, bg='#FFFFFF', bg_cmyk=WHITE_CMYK, title='WAFA logo — on white'),
            'WAFA-logo-reversed': dict(ink='#FFFFFF', ink_cmyk=WHITE_CMYK, bg=None, title='WAFA logo — reversed for dark backgrounds (transparent)'),
            'WAFA-logo-dark-background': dict(ink='#FFFFFF', ink_cmyk=WHITE_CMYK, bg=DARK_HEX, bg_cmyk=DARK_CMYK, title='WAFA logo — on dark background'),
        }
        for name, v in variants.items():
            svg = OUT / f'svg/{name}.svg'
            write_svg(svg, d, circle, vb, v['ink'], v['bg'], v['title'])
            write_pdf(OUT / f'pdf/{name}-CMYK.pdf', subpaths, circle, vb, v['ink_cmyk'], v.get('bg_cmyk'), v['title'])
            render_png(svg, OUT / f'png/{name}-6000px.png', 6000)
        render_png(OUT / 'svg/WAFA-logo-primary.svg', OUT / 'png/WAFA-logo-primary-2000px.png', 2000)

        # Fidelity check against the original at native size.
        check = tmp / 'check.png'
        render_png(OUT / 'svg/WAFA-logo-primary.svg', check, vb[2])
        orig = Image.new('RGBA', (vb[2], vb[3]))
        orig.paste(Image.open(SRC).convert('RGBA'), (-vb[0], -vb[1]))
        o = np.array(orig)[:, :, 3] > 128
        r = np.array(Image.open(check).convert('RGBA'))[:, :, 3] > 128
        print(f'pixel overlap with the original (IoU): {(o & r).sum() / (o | r).sum():.4f}')


if __name__ == '__main__':
    main()
