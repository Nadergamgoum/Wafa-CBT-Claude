# UX/UI refinement — Stage2 review (13 December 2026)

Status: **deployed to https://stage2.wafa-cbt.com only. Not on production** — production waits for the client's approval of the Stage2 design.

## Problems found in the audit (live site, 12 Dec)

- **Homepage too long and repetitive.** 14 sections; about 13,000 px tall on a 390 px phone. Medical insurance, the "journey", the ecosystem, the challenges, two separate process sections and three separate service sections covered overlapping ground.
- **Medical insurance not clearly the flagship.** It had its own section, but the hero led with "Talk to Our Experts". On phones, half of the medical program areas were behind "Show more".
- **Long vertical stacks on phones.** Numbered lists, a seven-step vertical timeline, accordions and service lists all stacked one under another.
- **Palette not the approved one.** The CSS, the CMS brand settings, the admin panel and the built-in illustrations still used the earlier ink #16191C and teals #0E7F75 / #19BAAB, not the approved logo navy #075475 and teal #0DA7B2.
- **Competing calls to action.** The header button, the hero buttons and a floating "Contact us" button were all visible on the first screen on desktop.

## What changed

| Area | Change |
|---|---|
| Palette | Navy #075475 is the primary colour. Logo teal #0DA7B2 is used for accents. #0A7A84, a teal derived from the logo teal, is used for text and buttons on white (5.1:1 contrast). A lighter teal is used for text on navy. Neutrals, shadows, service accents, admin colours (Filament), email button and illustrations were updated to match. A guarded migration updates the CMS brand colours only where they still hold the old defaults. |
| Homepage order | Hero → three service categories (medical flagship) → Corporate Medical Insurance → Why WAFA → How we work (5 steps) → Beyond medical insurance (tabs) → Insights → FAQ → Contact. |
| Hero | Concise. The main button is "Request a medical insurance consultation"; it opens the contact form with Medical Insurance preselected. |
| Medical flagship | Navy flagship card in the categories section, plus the dedicated section with eight areas: program design, insurer comparison & negotiation, claims, pre-approvals, HR coordination, analytics & reporting, renewals and account management. Buttons: "Request a consultation", "Request a policy review" and "Explore corporate medical insurance". The detailed medical page is unchanged. |
| Phones | The medical areas, categories, Why WAFA and the timeline are horizontal swipe rows. Each row shows part of the next card and has previous/next buttons and a progress bar. Other services use tabs. Arrow keys work on the rows, and Arabic swipes right-to-left. The hero button text wraps, and there is no autoplay. |
| Calls to action | The floating desktop "Contact us" button appears only after the first screen and hides over the footer. WhatsApp, Call and Contact are kept. |
| Client imagery | The homepage shows no client names, logos or event photos (covered by an automated test). Event galleries on the dedicated pages are unchanged. |
| CMS | All homepage sections are editable in Admin → Pages → home → Sections. The seven earlier sections are kept but hidden ("(hidden)"), so they can be switched back on. The previous homepage is also saved in the `home_backup` setting, and the migration's `down()` restores it. |

Nothing was invented: all copy reuses statements already on the site. No statistics, partners, certifications or guarantees were added.

## QA

- PHPUnit: 76/76 tests pass, including 7 new homepage tests.
- Layout sweep: 280 page and viewport combinations (360–1920 px, EN/AR). No horizontal overflow, no text under 12.5 px, no quickbar overlap.
- Swipe rows: 46 rows on 30 pages were exercised with their buttons. This found and fixed one bug, where a section shifted sideways.
- Lighthouse (mobile), homepage EN/AR and the medical page: Accessibility 100, Best Practices 100, SEO 100.
- Admin: the homepage editor and Site settings load without errors.
- Live Stage2:
  - All key EN/AR pages return 200 and `/admin/login` loads.
  - Sitemap and robots are served, and the 301/410/404 responses are unchanged.
  - noindex is kept.
  - The brand colours are applied, and the contact form preselect works.
- Production was checked as unchanged.

## Deployment record (Stage2)

1. Release `2026-12-13-ux-refinement` (code commit 8e6472c, package commit 7b2dabf, launcher d78922e) was deployed in `migrate` mode:
   - The patch script took a private database backup outside public_html; credentials were never printed.
   - The file backup is under `~/backups/patch-20261212-19…-stage2.wafa-cbt.com/`.
   - It then ran the guarded migration.
2. Release `2026-12-13-ux-fix1`, a CSS-only fix, was deployed: backup `~/backups/patch-20261212-191602-stage2.wafa-cbt.com`.
3. All deployment cron jobs were deleted afterwards. The launchers refuse any site other than stage2.

To release to production after approval: build a production launcher for the same packages, deploy with `migrate` (a database backup is taken first), then verify. The production release is a separate step.

Screenshots: `docs/screenshots-2026-12-13-ux/`.
