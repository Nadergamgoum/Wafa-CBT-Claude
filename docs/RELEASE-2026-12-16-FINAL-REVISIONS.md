# Release 2026-12-16 — Client final revisions + cumulative production release

Status: **live on Stage2 (noindex) and Production (indexable)**, verified 16 Dec 2026.
Production and Stage2 now run the same code (CSS `app-nCHWNgns.css`, JS `app-ZNBe1Mzi.js`) and the same CMS content.

## What Production received (cumulative, one release)

Production was on the 12 Dec code (commit `4dc0926`). It received, in one verified patch, everything Stage2 had
received since then plus the new client revisions:

| Change set | Commit(s) |
|---|---|
| UX/UI refinement — approved navy/teal palette, medical-first homepage, swipe rows | `8e6472c` |
| Swipe-row section shift fix | `01491fb` |
| Mobile UX pass — compact Why WAFA, process stepper, tab list, insights swipe row, Call/WhatsApp bar | `a7fa044` |
| Client final revisions — this document | `01730b2` |

Content changes are applied by two migrations that ran against **Production's own database** (no Stage2 data copied):

- `2026_12_13_000100_ux_refinement_december` — brand colours (only while the legacy palette is set) and the new homepage
  order (only while the original seeded order is present; old sections kept hidden + saved in the `home_backup` setting).
- `2026_12_16_000100_client_final_revisions` — photos, gallery, Wellbeing image, hero intro fields, social settings.

## Client revisions

1. **Hero introduces WAFA**: approved lead text; mission, vision and "What you gain" in a compact panel; primary CTA
   "About WAFA" → `/about`; secondary CTA "Request a medical insurance consultation"; flagship note links to the medical
   insurance page. All fields editable in Admin → Pages → Home → Homepage hero (EN/AR).
2. **Oversized / repeated images**: root causes fixed in templates and CSS (not by replacing illustrations):
   - service illustrations shared one motif across hero, detail and card variants → a page now shows each motif once
     (`art_motif()`/`art_unique()`); sections without their own image become text-only layouts;
   - desktop and mobile size caps for split/approach/statement/hero/arch/overlay images;
   - insights get distinct topic illustrations; the engagement cover is no longer repeated as page hero.
   Live image audit (21 pages × 1366/390): duplicates 20 → **0**; oversized flags 40 → 30. The remaining 30 are the
   intended page-hero illustrations, CTA backgrounds and portrait photos in the masonry gallery.
3. **Service category cards**: one shared card design; no navy-filled card. Medical stays first with a subtle teal top
   accent and "Our flagship service" badge.
4. **Photos**:
   - Removed everywhere: media `wafa/engagement-3.26.40-PM-7.jpg` (man in a grey blazer leaning over the hand-symbol
     sheets, younger man behind him, New Year 2026 decorations). Used in two places: the Corporate Engagements gallery
     (3rd photo) and the Employee Wellbeing page photo strip. Its files and variants are deleted
     (now HTTP 404). A copy is kept in the private backups below.
   - Replaced in the same positions by `01-approved-replacement.webp` (now `wafa/engagement-strip-challenge.webp`).
   - Photos 02–07 added once each to the Corporate Engagements gallery (perceptual-hash check: no near-duplicates).
   - Gallery: responsive masonry, lazy-loaded WebP/AVIF variants, existing lightbox (swipe, arrow keys — mirrored in Arabic — and Esc), EN/AR captions.
   - Wellbeing: the "wellbeing days" image now uses the group photo, so the gallery cover no longer appears twice.
5. **Social links** (Admin → Site settings → Social media): Facebook, Instagram, LinkedIn, YouTube listed first;
   URL must start with `https://`; footer icon hidden while the URL is empty; links open in a new tab with
   `rel="noopener noreferrer"` and an accessible label. **No URLs were invented — all are empty until the client adds them.**

## Verification

| Check | Result |
|---|---|
| PHPUnit | 83 tests / 790 assertions pass (incl. 6 new `ClientFinalRevisionsTest`) |
| Local sweep 18 paths × 10 widths (360–1920) × EN/AR | 0 overflow / layout issues |
| Lighthouse mobile (/, /ar, /about, engagement, /insurance, medical) | Accessibility, Best Practices and SEO 100 on every page tested |
| Admin (local, temp user deleted) | Hero mission/vision/value fields shown; social URL validation rejects a non-URL; saved URL appears in the footer; clearing it hides the icon |
| Stage2 | 29 URLs 200; contact form POST saved (lead count 2 → 3); removed photo 404; noindex + `Disallow: /` kept |
| Touch swipe (390px, real touch events), Stage2 + Production | Categories, medical and insights rows move by whole cards in EN and AR; keyboard buttons work; page never shifts sideways; overflow 0; no JS errors |
| Production | Baseline verified before change; 28 key URLs + all 31 homepage links 200; 96 images on 6 pages all load; `index,follow`, canonical, hreflang and normal robots.txt kept; enquiry form fields, Call and WhatsApp links present |
| Production vs Stage2 content | Read-only digest (`deploy/tools/content-digest.php`, prints hashes only): every page, service, post, FAQ, menu, media item and setting identical. Only difference: redirect hit counters |
| Production vs Stage2 visual | 19 full-page screenshots (EN/AR, 1366/390): 16 pixel-identical. The other 3 differ only where a lazy-loaded photo had not yet painted, or mid-animation |
| Production data | Enquiries 0 → 0, admin users 1 → 1 (unchanged). No test enquiry was sent on Production, so no fake lead or email is created |

The full cumulative migration was rehearsed first on a copy built from the 12 Dec code and seed (Production's state).
It produced exactly the same content hashes that Production now has.

## Backups and rollback (private, outside `public_html`)

Production (`wafa-cbt.com`):
- `~/backups/patch-20261216-204102-wafa-cbt.com/replaced-files.tgz` — the 108 files that were replaced
- `~/backups/patch-20261216-204102-wafa-cbt.com/database.sql.gz` — full database before migrating
- `~/backups/media-removed-20261216-204102-wafa-cbt.com.tgz` — removed photo files

Stage2: `~/backups/patch-20261216-201402-stage2.wafa-cbt.com/` and `~/backups/media-removed-20261216-201401-stage2.wafa-cbt.com.tgz`.

To roll back: restore the database dump, extract `replaced-files.tgz` into the site root, then
run `php artisan optimize:clear && php artisan optimize`. Files that were newly added by the release can stay;
the old code does not reference them.

## Needs client input

- Real Facebook / Instagram / LinkedIn / YouTube profile URLs (Admin → Site settings → Social media).
- Review the photo captions and alt texts written for photos 01–07 (Admin → Corporate events & engagements).
- Arabic wording of the new hero text (mission, vision, "What you gain") for final approval.

## Screenshots

`docs/screenshots-2026-12-16-final/`: `before-after/` (Stage2 before vs after, 1366 and 390), `stage2-after/`,
`production/`, `swipe/` (EN/AR touch and keyboard interactions), `admin/`.
