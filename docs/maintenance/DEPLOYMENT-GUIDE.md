# Deployment, backup and recovery guide

Sites: **Production** `https://wafa-cbt.com` (indexable) · **Stage2** `https://stage2.wafa-cbt.com`
(`SEO_FORCE_NOINDEX=true`, robots `Disallow: /`). Each site has its **own database and `.env`**.
Never point one site at the other's database, never copy the Stage2 database over Production, and
never regenerate `APP_KEY` (it decrypts sessions and the stored SMTP password).

Repository: `github.com/Nadergamgoum/Wafa-CBT-Claude` (public — never commit `.env`, dumps or
credentials). Working/default branch: `claude/nice-ramanujan-x7k9vz`.

## 1. Development workflow

```bash
composer install && npm ci
cp .env.example .env && php artisan key:generate     # local only
# local SQLite: DB_CONNECTION=sqlite, then
php artisan migrate --seed
npm run build            # or `npm run dev` while editing CSS/JS
php artisan serve
php artisan test         # full suite (88 tests at handover)
```

GitHub Actions (`.github/workflows/tests.yml`) runs on every push: Node 22 → `npm ci && npm run build`
→ Composer → `php artisan test` on PHP 8.3, 8.4 and 8.5. Do not deploy a commit whose CI is red.

## 2. How releases reach the server (no SSH)

Changes ship as **patch releases**: a zip of only the changed files plus the freshly built
`public/build`, applied by `deploy/hostinger-patch.sh` from a one-off Hostinger cron job.

### 2.1 Build the release

1. Commit and push the change; CI green; `npm run build` locally.
2. `scripts/build-patch.sh <name> <base-commit> <changed files…>`
   - `<base-commit>` = the commit the **server currently runs** (see RELEASE-HISTORY). Its version of
     every replaced application file goes into `baseline.sha256`; the server refuses the patch if
     its files differ (protects against overwriting unknown changes).
   - Paths map `public/…` → `public_html/…`, everything else → `wafa-app/…`.
   - Prints the zip's SHA-256.
3. `git add -f deploy/releases/<name>.zip`, commit.
4. Copy an existing launcher (e.g. `deploy/releases/2026-12-16-production.run.sh`) to
   `deploy/releases/<name>.run.sh`; set `REL` = the commit containing the zip and `SUM` = the
   checksum; keep the site guard line (`[ "$1" = "stage2.wafa-cbt.com" ]` for Stage2-only launchers).
   Pass `migrate` as the 4th argument to `hostinger-patch.sh` only when the release has migrations.
   Commit and push. Wait until `raw.githubusercontent.com/…/<launcher-commit>/deploy/releases/<name>.run.sh`
   serves the file.

### 2.2 What `deploy/hostinger-patch.sh <site> <zip-url> <sha256> [migrate]` does

1. Downloads the zip to `~/deploy-work/<timestamp>-<site>/`, **verifies the checksum** and
   `baseline.sha256` — aborts without changing anything on a mismatch.
2. Backs up to `~/backups/patch-<timestamp>-<site>/`: `replaced-files.tgz` (current versions of every
   file it will overwrite) and `release-file-list.txt`; in `migrate` mode also `database.sql.gz`.
3. Copies the files, then (`migrate` mode) `php artisan migrate --force` — on failure the replaced
   files are restored.
4. `php artisan optimize:clear && php artisan optimize`.
5. Removes its work folder on success. `.env`, `storage/`, `uploads/` and data are not touched
   (except by migrations).

### 2.3 Deploy to Stage2, then Production

1. Hostinger hPanel → Advanced → **Cron Jobs** (or the Hostinger API), add a job, every minute:
   ```
   curl -fsSL https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/<launcher-commit>/deploy/releases/<name>.run.sh | bash -s stage2.wafa-cbt.com
   ```
   (Cron commands are limited to 255 characters.)
2. After ~1 minute **read the cron output, then delete the cron job immediately.** It fires every
   minute; leaving it creates repeated runs (a forgotten job left 5,078 leftover work folders that
   had to be cleaned up on 16 Dec 2026).
3. QA Stage2: EN and AR pages at phone/tablet/desktop widths, Admin, enquiry form, sitemap/robots
   (Stage2 must stay noindex).
4. Repeat step 1–2 with `wafa-cbt.com` (Production launcher). Re-check Production: home EN/AR,
   a service page, contact form, `/robots.txt` must **not** contain `Disallow: /`, `/sitemap.xml`.
5. Confirm `~/deploy-work` holds no new `<timestamp>-<site>` folders.

Releases that need new Composer packages cannot be shipped as patches: build a full deployment
(`vendor/` included) as in `docs/DEPLOYMENT.md` §1–6, after a full backup (§4).

## 3. Rollback

**Patch rollback (code only):**
1. Upload or extract on the server (cron or hPanel File Manager → Extract):
   `~/backups/patch-<timestamp>-<site>/replaced-files.tgz` **inside** `~/domains/<site>/`. This restores
   the previous version of every overwritten file. Files that were new in the release are listed in
   `release-file-list.txt` and may be removed.
2. Run in `~/domains/<site>/wafa-app`: `php artisan optimize:clear && php artisan optimize`.
3. If the release ran migrations and they must be undone, restore the database from that folder's
   `database.sql.gz` (§5.2) — this discards enquiries received after the deploy, so export new Leads
   first (Admin → Leads → Export).

## 4. Backups

| Location (all under `~/backups/`, mode 700, outside `public_html`) | Contents |
|---|---|
| `full-20261216-215902-wafa-cbt.com/` | **Handover full backup of Production**: `database.sql.gz` (26/26 tables, dump-completed marker), `app-files.tgz` (whole `wafa-app` incl. `.env` and `vendor`, without cache/sessions/compiled views; 21,948 entries), `public-files.tgz` (whole `public_html`, 54/54 uploads), `SHA256SUMS` — all verified |
| `patch-20261216-204102-wafa-cbt.com/` | Before the Dec 16 Production release: replaced files (108) + database |
| `media-removed-20261216-204102-wafa-cbt.com.tgz` | Photo files removed from Production on Dec 16 |
| `patch-2026121*-*/` | Earlier patch backups (Stage2 and Production) |
| `media-removed-202612162007…2014-stage2…tgz` | 8 identical copies from repeated Stage2 runs (kept; may be pruned with approval) |
| `smtp-feature-*`, `2026-12-launch/` | Dec 11 go-live and SMTP-feature backups (kept) |
| `test-enquiries-removed-20261217-<site>.json` | Private export of the test enquiries removed on 17 Dec |

Hostinger also keeps its own automatic backups (hPanel → Files → Backups), including databases.

**Taking a new full backup** — `deploy/tools/maintenance.run.sh` shows the exact, verified procedure
(mysqldump with a temporary private `.my.cnf`, `tar` of `wafa-app` and `public_html`, `gzip -t`,
table-count check, `sha256sum`). The simplest manual route: hPanel → Files → Backups → generate a new
backup, plus hPanel → Databases → phpMyAdmin → Export for the Production database. Always store
backups outside `public_html` and never commit them.

## 5. Recovery procedure (Production)

### 5.1 Verify the backup first
```bash
cd ~/backups/full-20261216-215902-wafa-cbt.com && sha256sum -c SHA256SUMS && gzip -t database.sql.gz
```

### 5.2 Restore the database only
Database credentials are in `~/domains/wafa-cbt.com/wafa-app/.env` (read them on the server; never
paste them into chat, tickets or Git). Either hPanel → phpMyAdmin → select the **Production** database
→ Import `database.sql.gz`, or on the server:
```bash
gunzip -c database.sql.gz | mysql --defaults-extra-file=<private .my.cnf with the production user> <production-db-name>
cd ~/domains/wafa-cbt.com/wafa-app && php artisan optimize:clear && php artisan optimize
```
Double-check the target database name matches Production's `.env` `DB_DATABASE` before importing.

### 5.3 Restore files
```bash
cd ~/domains/wafa-cbt.com
tar xzf ~/backups/full-20261216-215902-wafa-cbt.com/app-files.tgz      # → wafa-app/
tar xzf ~/backups/full-20261216-215902-wafa-cbt.com/public-files.tgz   # → public_html/
mkdir -p wafa-app/storage/framework/{cache/data,sessions,views}
chmod 600 wafa-app/.env
cd wafa-app && php artisan optimize:clear && php artisan optimize
```
The archives contain the paths `wafa-app/…` and `public_html/…` relative to `~/domains/wafa-cbt.com`.
List first with `tar tzf … | head` if unsure. The `.env` in `app-files.tgz` already holds the correct
`APP_KEY`; never generate a new one.

### 5.4 After any restore
Check `/`, `/ar`, a service page, `/contact` (send a test enquiry only if needed and delete it after),
`/admin` login, `/robots.txt` (no `Disallow: /`) and Admin → Site → Email & SMTP → Send test email.

## 6. Clean-up rules

- Delete every one-off deploy cron job right after reading its output. The only standing cron job
  on the account belongs to `stage.wafa-cbt.com` (an older, separate site) — leave it.
- `~/deploy-work/` should be empty apart from `maintenance.lock` (guards the one-off handover
  maintenance script against re-runs).
- Do not delete backups without the owner's approval.

## 7. Tools in `deploy/tools/` (read-only unless stated)

| Script | Purpose |
|---|---|
| `audit.run.sh` + `server-audit.php` | File permissions, public_html exposure, backups, leftovers, app config, migrations, users/leads (masked), media integrity, mail/social status, log summary. Prints no secret values. |
| `digest.run.sh` + `content-digest.php` | Per-record hash of CMS content to compare Stage2 and Production |
| `maintenance.run.sh` | **Writes**: the one-off Dec 16 handover backup + cleanup (already run; lock file prevents re-runs) |
| `lead-review.run.sh` | Lists stored enquiries with masked email/phone (to verify test records) |
| `remove-test-enquiries.run.sh` | **Writes**: one-off 17 Dec removal of three verified test enquiries (already run; re-runs are no-ops) |

## 8. Optional: scheduler

To run `wafa:prune-analytics` monthly, add one Production cron job:
`/usr/bin/php /home/u792655537/domains/wafa-cbt.com/wafa-app/artisan schedule:run` at `0 3 * * *`
(daily is enough; the command itself is scheduled monthly). Not configured at handover.
