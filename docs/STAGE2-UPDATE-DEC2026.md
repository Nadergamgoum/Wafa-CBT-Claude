# WAFA Stage2 — December 2026 safe update runbook

Status: **NOT EXECUTED**. This file describes the supported update from the already-running Stage2 site to the December 11 release. It does not authorize a production cutover.

Target: `https://stage2.wafa-cbt.com`  
Private app: `/home/u792655537/domains/stage2.wafa-cbt.com/wafa-app`  
Web root: `/home/u792655537/domains/stage2.wafa-cbt.com/public_html`  
Release package: `dist/wafa-hostinger-deploy-20261211.zip`  
Source branch: `claude/nice-ramanujan-x7k9vz`

## Safety gate

- Confirm `stage2.wafa-cbt.com` is the selected site in hPanel. Never use the `stage.wafa-cbt.com` database or folders.
- Confirm the archive is the newest December 11 package and matches the checked-in release. Do not deploy the source ZIP.
- Take and verify **two separate** Stage2 backups: (1) MySQL database export, (2) private `wafa-app` including its `.env` and `storage`, plus public `uploads`. Keep backups privately outside the public web root and download a copy.
- Ensure there are no active editing sessions/content edits during the update.
- Never post `APP_KEY`, database passwords, SMTP passwords, or the complete `.env` to a chat, GitHub, or a public file.

## Staging indexing protection

This release implements automatic noindex for Stage2, but the *old* deployed code must not be assumed to enforce a newly added environment flag. Once the December release is installed:

1. Ensure the **private** `wafa-app/.env` contains `SEO_FORCE_NOINDEX=true` (no duplicate keys).
2. Ensure `APP_URL=https://stage2.wafa-cbt.com` and `APP_PUBLIC_PATH=/home/u792655537/domains/stage2.wafa-cbt.com/public_html`.
3. Clear and rebuild caches from the private app directory.
4. Verify the actual HTML and HTTP headers report `noindex`; check `robots.txt` separately.
5. Consider Hostinger password protection for Stage2. A robots instruction alone is not access control and does not undo already indexed URLs.

## Safe file replacement

1. Unpack the release *outside* the active web root, and inspect its sibling `wafa-app/` and `public_html/` directories.
2. Replace application code and packaged dependencies in the private `wafa-app` only while **preserving** the existing private `.env`, application encryption key, `storage` and all CMS-created runtime data.
3. Replace release-owned public files (front controller, assets such as `build`, `images`, `fonts` and related release CSS/JS) in Stage2 `public_html`. **Preserve all of `public_html/uploads`**, including the actual logo, founder portrait, event photography and converted variants.
4. Do not replace the whole site with a freshly seeded database. The Stage2 content, media IDs, forms and Admin accounts must survive.
5. Do not run `key:generate`, `migrate:fresh`, `db:seed --force`, `wafa:admin`, or the installer during this update.
6. On SSH, from the existing private Stage2 app directory, execute one command at a time and stop on any failure:

   ```sh
   php artisan optimize:clear
   php artisan migrate --force
   php artisan optimize
   ```

The December content migration is intended to update default values while preserving CMS edits. Confirm this with a pre/post content comparison, not merely a success exit code.

## Verification gate before calling the update complete

- English and Arabic homepages; official logo and main headline eyebrow.
- Navigation: **Learning, Growth & Wellbeing** with Training, Business & Executive Coaching and Employee Wellbeing on desktop and mobile.
- `/employee-wellbeing` and `/ar/employee-wellbeing` with five approved areas.
- Al Raya event photos display in the appropriate Wellbeing gallery and remain in Corporate Engagements; no unauthorized client name.
- Founder portrait and all media URLs resolve under `https://stage2.wafa-cbt.com/uploads/`.
- Call and WhatsApp use the confirmed number `+20 10 33300023`.
- Admin login, role restrictions, existing content, submissions and images remain intact.
- Forms and password reset must be smoke-tested once SMTP is correctly configured.
- No irrelevant legal-theme demo content appears.
- Inspect canonical and hreflang URLs and confirm Stage2 noindex response and no staging URLs in the production deployment configuration.
- Test mobile layout at 360, 375, 390, 412 and 430 px.

If verification fails, restore a **matching** pre-update code/database/media snapshot rather than blindly rerunning seeders. Production `wafa-cbt.com` must remain untouched until a separate explicit cutover approval and verified backup.

For the eventual live cutover see `docs/PRODUCTION-MIGRATION.md`.
