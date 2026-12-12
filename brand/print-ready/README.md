# WAFA logo — print-ready package

> **Superseded on the website (Dec 2026):** the client approved a new official logo — see `brand/official-2026-12/`.

The approved WAFA logo, unchanged in design: monogram, WAFA wordmark, teal dot and the tagline
exactly as it appears in the official artwork (“WE ADVICE FOR ACHIEVEMENT”).

## Files

| Folder | File | Use |
|---|---|---|
| `pdf/` | `WAFA-logo-primary-CMYK.pdf` | **Print master.** Vector, CMYK, transparent background. Send this to printers. |
| `pdf/` | `WAFA-logo-white-background-CMYK.pdf` | Logo on a white artboard (white paper, light backgrounds). |
| `pdf/` | `WAFA-logo-reversed-CMYK.pdf` | White + teal version for placing over dark designs (white areas print as no ink / paper colour unless white ink is specified). |
| `pdf/` | `WAFA-logo-dark-background-CMYK.pdf` | Reversed logo on a dark artboard (rich-black panel), ready to print as is. |
| `svg/` | same four variants | Editable vector (Illustrator, Inkscape, Figma, web). One compound path + one circle; no embedded images, no fonts. |
| `png/` | `*-6000px.png` | High-resolution PNGs (6000 px wide ≈ 50 cm at 300 dpi). Primary and reversed have transparent backgrounds. |
| `png/` | `WAFA-logo-primary-2000px.png` | Everyday digital use (documents, presentations, email). |
| `original/` | `WAFA-logo-official-original-883x185.png` | Untouched copy of the official logo file used on the website. |
| `original/` | `WAFA-logo-official-wordpress-upload-1000x1000.png` | Untouched copy of the full-size file uploaded to the original wafa-cbt.com WordPress site. |

All PDFs and SVGs share identical geometry. Artboards include clear space of roughly one quarter of
the logo height on every side; the artwork is never cropped. The PDF artboard is 220 × 56.8 mm, but
the artwork is fully vector and can be scaled to any size.

## Colours

| Colour | Screen (sRGB) | Print (CMYK) | Notes |
|---|---|---|---|
| WAFA teal (dot) | `#19BAAB` · RGB 25 186 171 | **C76 M0 Y44 K0** | Converted with the SWOP coated profile (C76 M1 Y44 K0); magenta rounded to 0 to avoid a warm cast. |
| Black (monogram, wordmark, tagline) | `#000000` | **C0 M0 Y0 K100** | Single ink, so the fine tagline stays sharp with no colour fringing. |
| White (reversed version) | `#FFFFFF` | C0 M0 Y0 K0 | Unprinted paper, or white ink on coloured stock. |
| Dark panel (dark-background artboard only) | `#16191C` | C75 M65 Y60 K90 | Rich black for large solid areas; not used inside the logo itself. |

**Screen vs print.** Screens mix light (RGB); presses mix ink (CMYK). The bright teal `#19BAAB` sits
near the edge of what CMYK can reproduce, so printed teal is usually slightly less luminous than on
screen, and results vary with paper (coated vs uncoated) and press. For brand-critical print runs:
ask the printer for a hard proof, or match to a physical spot-colour swatch — a Pantone teal in the
3275 / 3285 range is a likely candidate, **but no spot colour has been officially specified; confirm
with the printer against a swatch book before using one.**

## How the vector was made (fidelity statement)

No vector original of the logo exists — the official artwork is a raster file (883 × 185 px). The
vector was **reconstructed from that file**, not redrawn and not re-typeset:

- the black artwork was upscaled, lightly smoothed to remove the source's pixel staircase, and traced
  with potrace; the teal dot was fitted as a mathematically exact circle;
- no font was substituted — the tagline letters are traced from the official artwork;
- rendered back at original size, the vector matches the original's pixels with **99.5 % overlap**,
  and was inspected at 8× magnification (monogram diagonals, wordmark serifs, every tagline letter).

Limits, stated plainly: because the source is small (the tagline is about 22 px tall), the finest
details — tagline corner radii and stroke ends — are faithful interpretations of the source pixels,
not a mathematically exact copy of the designer's original file. At any normal print size this is
not visible. The original PNG also carries a very faint soft shadow under the wordmark (≤ 7 %
opacity); it is not part of the solid artwork and is intentionally omitted from the print vectors
(it would print as a muddy grey haze). If the designer's original AI/EPS/PDF file is ever found, it
should replace these files.

## Rebuilding

`python3 scripts/build-logo-package.py` regenerates everything from the official PNG
(requires potrace, inkscape, Pillow, numpy, reportlab, pypdf).
