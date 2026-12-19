# Event photos — tablecloth colour harmonisation (editing handoff)

**Status (19 Dec 2026): NOT edited — handed off.** No photorealistic image-editing capability was available in the
build environment. The brief forbids faking the change with CSS filters or overlays, so the live photos are
unchanged and this note specifies the work for a retoucher. Nothing on the homepage was changed.

## Goal
In the *Corporate Engagements* gallery, make every activity-table tablecloth match the **dark green** cloth already
seen in three photos, so the series looks consistent. Everything else must stay exactly as photographed.

## Reference (keep as is — already green)
| File (repo: `database/seeders/assets/engagement/`) | Notes |
|---|---|
| `engagement-gallery-01.webp` | Green cloth reference, hand-symbol sheets |
| `engagement-gallery-05.webp` | Green cloth reference, coloured cards |
| `engagement-gallery-06.webp` | Green cloth reference, coloured cards |

Target colour, sampled visually from those photos: deep bottle/forest green, matte cotton, about `#1F4D33`
in mid-tone areas. Keep natural light fall-off and folds; do not use a flat fill.

## Photos to edit (floral beige/rose cloth → green)
| File | Difficulty / masking notes |
|---|---|
| `engagement-3.26.40-PM-2-1.jpg` | Long table in foreground; people stand behind it; edge against floor |
| `engagement-3.26.40-PM-3.jpg` | Many coloured cards on the cloth (keep cards untouched); hands near the edge |
| `engagement-3.26.40-PM.jpg` | Table partly hidden by people; small visible area |
| `engagement-3.26.41-PM-6.jpg` | Long table in the foreground; carrier bag next to it |
| `engagement-3.26.41-PM-7-2.jpg` | Table between two rows of people, partly occluded |
| `engagement-gallery-02.webp` | Hand-symbol sheets and a hand on the sheet (keep sheets white) |
| `engagement-gallery-03.webp` | White paper strip, tape roll and paper cups lie on the cloth |
| `engagement-gallery-04.webp` | Hand-symbol sheets and several hands touching the cloth |
| `engagement-strip-challenge.webp` | White strip and tape rolls; cloth hangs over the front edge |

## Requirements for the retoucher
1. Work from the highest-resolution originals WAFA holds (the repo copies are web-optimised).
2. Replace the cloth's colour **and** pattern (the floral print must disappear) with green cotton texture; keep folds,
   shadows, highlights and perspective.
3. Do not alter people, faces, hands, clothing, paper sheets, cards, cups, tape, decorations or lighting.
4. Clean masks around fingers, paper edges and hanging cloth hems; no halos or colour spill onto skin or paper.
5. Deliver **new files with new names** (e.g. `engagement-gallery-02-green.webp`). Originals are kept unchanged.
6. Same pixel dimensions and aspect ratio as the originals; WebP or high-quality JPEG.

## Publishing after inspection
1. Inspect each edit at 100% and side by side with its original; reject any with artefacts.
2. Upload the approved files through **Admin → Media library**, then select them on the Corporate Engagements
   gallery items (replacing the originals there). Keep the originals in the media library until sign-off.
3. Check Stage2 first (desktop and 390 px), then repeat on Production only after approval.
