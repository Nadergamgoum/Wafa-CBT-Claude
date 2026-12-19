# Release history

Times are UTC. Commits are on `claude/nice-ramanujan-x7k9vz` in `Nadergamgoum/Wafa-CBT-Claude`.
Server backup folders named below are in `~/backups/` on the Hostinger account.

## Current state (17 Dec 2026)

| | Production `wafa-cbt.com` | Stage2 `stage2.wafa-cbt.com` |
|---|---|---|
| Application code | Cumulative release zip from **`c6709d9`** (launcher `2a0ce06`), deployed 16 Dec 20:41 = code of **`01730b2`** | Final-revisions patch (`1351b1e`, launcher `a66b8db`), deployed 16 Dec 20:14 = code of **`01730b2`** |
| Built assets | `app-nCHWNgns.css`, `app-ZNBe1Mzi.js` | identical |
| Migrations | 7 ran, 0 pending | 7 ran, 0 pending |
| Content | Verified identical to Stage2 by per-record digest (only redirect hit counters differ) | — |
| Indexing | indexable | noindex (`SEO_FORCE_NOINDEX=true`) |

Later commits (`70f6cc6` CI/tests, `9723f68`…`61af7d7` tools, docs) changed **no application code**
on the server; they add tests, CI, read-only audit tools and documentation.

**Tested release:** `01730b2` application code + tests at `70f6cc6` — 88 tests / 845 assertions pass
locally; GitHub Actions green on PHP 8.3/8.4/8.5.

## Client portal on Stage2 (19 Dec 2026)

Stage2 additionally runs the **client portal** (code `f4a91fb` via launcher `2dd3e52`, chart fix `f54bc1a` via
assets patch `6189e18` / launcher `e9ca5e2`). It added one migration (8 ran on Stage2) and set `PORTAL_ENABLED=true`
in Stage2's `.env` only (previous `.env` copy: `~/backups/env-before-portal-*`). Backups:
`patch-20261219-191902-stage2.wafa-cbt.com/` (files + database) and `patch-20261219-193702-stage2.wafa-cbt.com/`.
**Production is unchanged** (still `01730b2`, `/client/*` → 404). See [CLIENT-PORTAL.md](CLIENT-PORTAL.md).

## Client portal on Production, real-data mode (19 Dec 2026, 20:58 UTC)

Production runs the client portal in **real-data mode**:
- Code `3780651`; package `41337b9f`, which contains no seeder and no demo data; launcher `6771175`.
- Two portal migrations ran on Production's own database.
- `.env` has `PORTAL_ENABLED=true`; `PORTAL_DEMO_DATA` is not set.
- An empty real client `kazyon` was provisioned: no users, no data, employee-level detail off.

**Backups**
- `full-20261219-205802-wafa-cbt.com/`: database, wafa-app including `.env`, and public_html. Verified by table count, dump marker and SHA256SUMS.
- `patch-20261219-205815-wafa-cbt.com/`: replaced files and database.
- `env-before-portal-20261219-205802-wafa-cbt.com`.

**Gates passed**
- Baseline check (Production was `01730b2`).
- `portal:status` OK, with 0 synthetic markers.
- 0 claims, members, imports or users.
- CMS content digest identical before and after the release.
- All 40 public sitemap URLs return 200, with the same public assets, still indexable and no portal URLs in the sitemap.

**Live checks**
- A temporary QA user, removed afterwards, confirmed the empty state in EN/AR at 360/390/430/1440px.
- Viewer restrictions return 403 for members, claim records and export.

Stage2 received the same code first:
- patch `162b04e`, launcher `9d74c03`, backup `patch-20261219-204202-stage2.wafa-cbt.com/`;
- it keeps the synthetic demo with `PORTAL_DEMO_DATA=true`.

## Releases

| Date | What | Commits | Where |
|---|---|---|---|
| 17 Oct 2026 | Initial build: Laravel 13 site, Filament CMS, bilingual content, design system, deployment tooling; reconciliation with verified WAFA facts | `c5c7e6a`, `5ad53cd`, `7f1d822`, `4baf6fc`, `1ee86a1` | Stage2 |
| 11 Dec 2026 | December client revisions (Learning, Growth & Wellbeing; Employee Wellbeing; print-ready logo) | `f43d190`, `485d5d7`, build `f688a80` | Stage2, then **Production go-live** (replaces the WordPress site; backup `2026-12-launch/`) |
| 11 Dec 2026 | Admin **Email & SMTP** page (encrypted password, test email, safe error logging) | `8b9e684` | Stage2 19:22, Production 19:37 (backups `smtp-feature-*`) |
| 12 Dec 2026 | New official WAFA logo and refined typography; version-stamped logo/icon URLs | `3bda4d5` (launcher `6401c4a`), `4dc0926` (launcher `3c7e88f`) | Stage2 and Production 16:25–16:33 (backups `patch-20261212-16*`) |
| 12 Dec 2026 | UX/UI refinement: approved navy/teal palette, medical-first homepage, mobile swipe rows | `8e6472c` (package `7b2dabf`, launcher `d78922e`) | Stage2 18:37 |
| 12 Dec 2026 | Fix: swipe rows no longer shift decorative sections sideways | `01491fb` (package `3375c7a`, launcher `278177b`); patch script fix `510dc47` | Stage2 19:16 |
| 12 Dec 2026 | Mobile UX pass: compact Why WAFA, process stepper, tab list, insights swipe row | `a7fa044` (package `c056bd4`, launcher `8012a79`) | Stage2 20:30 |
| 16 Dec 2026 | Client final revisions: WAFA hero introduction, unified category cards, no repeated/oversized illustrations, approved photos, social links, engagement gallery | `01730b2` (package `1351b1e` rebuilt `90622f1`, launcher `a66b8db`); notes `docs/RELEASE-2026-12-16-FINAL-REVISIONS.md` | Stage2 20:14 |
| 16 Dec 2026 | **Cumulative Production release** of everything since 12 Dec (UX refinement + fix, mobile pass, final revisions), migrations `2026_12_13` and `2026_12_16` on Production's own database | zip `c6709d9`, launcher `2a0ce06` | Production 20:41 (backup `patch-20261216-204102-wafa-cbt.com/` incl. database, `media-removed-20261216-204102-wafa-cbt.com.tgz`) |
| 16 Dec 2026 | CI fixed (assets built before tests, runs on every push); handover regression tests | `70f6cc6` | repository only |
| 16 Dec 2026 | Read-only audit/digest tools; one-off handover maintenance (full Production backup `full-20261216-215902-wafa-cbt.com/`, removal of 5,078 leftover deploy work folders and handover test enquiries) | `9a7283d`, `ebc5c2b`, `9723f68`, `259201f`, `61af7d7` | server maintenance only |
| 17 Dec 2026 | Maintenance documentation (`docs/maintenance/`) | `1ddf437` | repository only |
| 17 Dec 2026 | Housekeeping: verified test enquiries removed (Production #7, Stage2 #1 and #2; rows exported privately first); APP_KEY rotation plan documented; final acceptance record | `406d25f`, `8b31e0d`, closure commit | server data clean-up only, no code deployed |
| 19 Dec 2026 | Multi-client medical insurance analytics portal (Kazyon synthetic demo), Super Admin import pipeline, 22 feature tests | `f4a91fb` (launcher `2dd3e52`), `f54bc1a` (launcher `e9ca5e2`) | **Stage2 only** 19:19 and 19:37 (backups `patch-20261219-19*`) |
| 19 Dec 2026 | Portal real-data mode: reporting dates / Data through, correction uploads, audited date edits, mobile header fix, 16 more tests | `3780651`; Stage2 `9d74c03`, Production package `41337b9`, launcher `6771175` | Stage2 20:42, **Production 20:58** (backups `patch-20261219-204202-stage2…`, `full-20261219-205802-wafa-cbt.com/`, `patch-20261219-205815-wafa-cbt.com/`) |
| 19 Dec 2026 | Portal V2: insurance months, month Add/Replace/rollback, field visibility, Active Members by employee, Family View, Offline Adjustment Builder (awaiting rule), admin-only adjusted workbook; 20 more tests | `3c3bd83`; Stage2 package `101444f`, launcher `073bf21`; Production package `d74ad76`, launcher `4e7d80d`; read-only verification tool `ab979ea` | Stage2 22:26 UTC (backup `patch-20261219-222602-stage2.wafa-cbt.com/`); **Production 22:41 UTC after owner approval** (backups `full-20261219-224102-wafa-cbt.com/`, `patch-20261219-224114-wafa-cbt.com/`); client portal figures verified identical before and after (reported privately, not recorded here) |

## How to add an entry

One row per deployment: date, what changed (user-visible), the code commit, the package/launcher
commits, the site and time, and the backup folder the patch script printed.
