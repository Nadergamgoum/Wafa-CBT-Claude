# Final acceptance record — WAFA-CBT website

Closed 17 Dec 2026 (repository head at closure: the commit that added this file). Only checks that were actually performed are listed as passed.

## Release and locations

| Item | Value |
|---|---|
| Production application code | commit **`01730b2`**, shipped as zip `c6709d9` (launcher `2a0ce06`), deployed 16 Dec 2026 20:41 UTC |
| Stage2 application code | same (`01730b2`); content verified identical to Production |
| Repository head at closure | see `git log` on `claude/nice-ramanujan-x7k9vz` (later commits: tests, CI, tools, docs only — no application code) |
| Tests | 88 tests / 845 assertions; GitHub Actions green on PHP 8.3, 8.4, 8.5 |
| Full Production backup | `~/backups/full-20261216-215902-wafa-cbt.com/` — database (26/26 tables), app files incl. `.env`, web root (54/54 uploads), `SHA256SUMS` verified; private (700/600) |
| Other backups | all retained (patch backups, media-removed archives, Dec 11 launch and SMTP backups, WordPress recovery copies) |
| Maintenance documentation | `docs/maintenance/` (this folder) |

## Acceptance checks

| Area | Result | Evidence |
|---|---|---|
| Public pages EN/AR (75 URLs) | PASSED | all 200, 0 broken links/assets, canonical/hreflang/robots correct |
| Layout & behaviour (15 pages × EN/AR × 360–1920 px) | PASSED | 0 JS/console errors, 0 horizontal overflow, 0 broken images, brand colour/logo correct, RTL correct |
| Security headers, HTTPS, cookies, private-file blocking | PASSED | external checks + server audit |
| Server configuration (debug off, caches, permissions, uploads) | PASSED | server audit |
| Database integrity (separate DBs, migrations, media) | PASSED | server audit: 7/0 migrations, 0 missing/duplicate media |
| SMTP test email | PASSED | two test emails received in the owner's Gmail |
| **Production enquiry notification** | **PASSED** | controlled enquiry of 16 Dec 21:24 UTC saved; notification **confirmed received in the WAFA inbox by the owner (17 Dec 2026)**; test enquiry then deleted |
| Social media settings | PASSED | add/update/remove/invalid-URL tests; footer shows only configured profiles |
| Admin | PASSED (local + automated tests); Production verified at login page level | no Production credentials used |
| Backup and restore readiness | PASSED (backup verified); restore procedure documented, not rehearsed on Production | DEPLOYMENT-GUIDE §5 |
| Test data removed | DONE | Production and Stage2 now hold 0 enquiries; removed rows exported to `~/backups/test-enquiries-removed-20261217-<site>.json` (private) |

## Housekeeping at closure

- Test enquiries removed after verification (each row exported first to a private file in `~/backups/`):
  Production #7 ("Test Company", "Test Request"), Stage2 #1 and #2 (Stage2 QA, `example.com`).
  Handover test enquiries Production #8 and Stage2 #4 were removed on 16 Dec.
- All one-off cron jobs deleted; the only remaining cron job belongs to `stage.wafa-cbt.com` (not this project).
- Production scheduler left unchanged (no cron), as instructed.
- Shared `APP_KEY` between Stage2 and Production: **documented, not rotated** — see
  ENVIRONMENT-REFERENCE.md for the Stage2-only rotation plan.

## Optional future maintenance (not required for go-live)

1. Rotate Stage2's `APP_KEY` (Stage2 only) using the documented plan.
2. If the built-in statistics should be pruned automatically, add a daily `schedule:run` cron job on
   Production (runs `wafa:prune-analytics` monthly). Without it, statistics simply accumulate.
3. Lengthen the Terms of Use meta descriptions (EN 48, AR 40 characters) in Admin → Pages → SEO.
4. With the owner's approval, prune the 8 identical `media-removed-…-stage2` archives (~2.7 MB) and
   old Dec 12 patch backups; keep the Production backups and WordPress recovery copies.
5. Decide when the WordPress recovery copies can be archived (the migration plan suggested ≥ 30 days).
6. Refresh `docs/PROJECT-OVERVIEW.md` (describes the October build) and the "NOT EXECUTED" banner
   in `docs/PRODUCTION-MIGRATION.md`.
7. Rehearse a restore of the full backup on Stage2 once a year (proves the recovery procedure).
8. Change the Hostinger mailbox password periodically and re-enter it in Admin → Email & SMTP.
