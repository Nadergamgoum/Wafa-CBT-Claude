# Production migration plan — stage2.wafa-cbt.com → wafa-cbt.com

> **Status: NOT EXECUTED.** Nothing on the live domain has been changed. Every step below that
> touches `wafa-cbt.com` needs WAFA's explicit approval first, and the live site must not be
> overwritten until the backups in Phase 1 are verified.

## 0. What we know about the two sites (checked 11 Dec 2026)

| | Live: `https://wafa-cbt.com` | Approved: `https://stage2.wafa-cbt.com` |
|---|---|---|
| Software | WordPress 6.9 + WooCommerce 10.7, Elementor, Woodmart theme, Revolution Slider, Contact Form 7, LiteSpeed Cache | This Laravel 13 / Filament CMS application |
| Hosting | Hostinger (hPanel, LiteSpeed web server, Hostinger CDN), PHP 8.3 | Hostinger (hPanel, Hostinger CDN) |
| Canonical host | `https://wafa-cbt.com` (www → apex 301) | — |
| Search engines | indexed | **currently indexable** — robots allow, canonical points to stage2 (must be fixed now, see §0.1) |

Unknown from outside and to be confirmed in hPanel before starting: whether both domains are in the
**same hosting account**, the exact folder names (`domains/wafa-cbt.com/public_html`,
`domains/stage2.wafa-cbt.com/public_html`, location of the private `wafa-app` folder), and the PHP
version selected for each domain.

### 0.1 Do now (independent of the launch): stop stage2 being indexed

This release adds an automatic safety net — any host starting with `stage`, `stage2`, `staging`, `dev`,
`test` or `preview` always answers `noindex` (meta tag, `X-Robots-Tag` header and a `Disallow: /`
robots.txt). Until it is deployed to stage2, also set **`SEO_FORCE_NOINDEX=true`** in stage2's `.env`
(then `php artisan config:clear`), and in Google Search Console remove any stage2 URLs that appear.

## Phase 1 — Backups (no changes to anything yet)

All backup files go **outside `public_html`** (e.g. `~/backups/2026-12-launch/`) and are then
downloaded to WAFA's own storage. Never leave a backup inside a web-accessible folder.

1. **Live WordPress — files.** hPanel → Files → Backups → *Generate new backup* (files), and also
   download a ZIP of `domains/wafa-cbt.com/public_html` (File Manager → Compress). This includes
   `wp-content/uploads`, `wp-config.php` and `.htaccess`.
2. **Live WordPress — database.** hPanel → Databases → phpMyAdmin → select the WordPress database →
   Export (SQL, all tables). Note the database name/user from `wp-config.php`.
3. **Stage2 — Laravel database.** phpMyAdmin → stage2 database → Export (SQL). With SSH:
   `mysqldump --single-transaction --routines -u USER -p DBNAME > ~/backups/stage2-db.sql`.
4. **Stage2 — uploaded media.** Download `domains/stage2.wafa-cbt.com/public_html/uploads/`
   (every CMS image and its WebP variants).
5. **Stage2 — application folder and `.env`.** Download the private `wafa-app/` folder (or at least
   `wafa-app/.env` and `wafa-app/storage/app/`). **Record the stage2 `APP_KEY`** in WAFA's password
   manager — it must be reused on production.
6. **Verify the backups**: open each ZIP, open the SQL files and check they end with complete
   `INSERT` statements, check the uploads count matches, and keep copies in two places.

✅ Gate: do not continue until WAFA confirms the backups are downloaded and readable.

## Phase 2 — Freeze content on stage2

1. Agree a content freeze window with WAFA's editors (no CMS edits on stage2 during the move).
2. Deploy this release to stage2 first (see `DEPLOYMENT.md` §11, *Updating the site later*:
   upload the new `wafa-app` code and `public_html/build`, `public_html/images`, then run
   `php artisan migrate --force` and `php artisan optimize`). The data migration
   `2026_12_11_000100_client_revisions_december` applies the December changes to stage2's existing
   content and **keeps any edits made on stage2** (it only changes values that still equal the
   original seeded text).
3. Final review of stage2 with WAFA. Then take the **final stage2 database export and uploads copy**
   (repeat Phase 1 steps 3–4) — this is what goes to production.

## Phase 3 — Prepare production in parallel (live site still untouched)

1. **New database** for production in hPanel → Databases (new name, new user, strong password).
   Do **not** point production at the stage2 database, and do not reuse the WordPress database.
2. **Import** the final stage2 SQL export into the new production database (phpMyAdmin → Import).
3. **Clean staging-only data** in the production database:
   ```sql
   TRUNCATE sessions; TRUNCATE cache; TRUNCATE cache_locks; TRUNCATE jobs; TRUNCATE failed_jobs;
   TRUNCATE password_reset_tokens;
   -- optional, if staging traffic should not appear in production statistics:
   TRUNCATE analytics_events;
   -- review test enquiries before deleting: SELECT id, name, email, created_at FROM leads;
   ```
4. **Look for staging URLs saved in content** (e.g. links typed into rich text):
   ```sql
   SELECT 'pages', id FROM pages WHERE sections LIKE '%stage2.wafa-cbt.com%' OR seo LIKE '%stage2%'
   UNION SELECT 'services', id FROM services WHERE sections LIKE '%stage2%' OR seo LIKE '%stage2%' OR hero LIKE '%stage2%'
   UNION SELECT 'service_categories', id FROM service_categories WHERE sections LIKE '%stage2%' OR seo LIKE '%stage2%'
   UNION SELECT 'posts', id FROM posts WHERE body LIKE '%stage2%' OR seo LIKE '%stage2%'
   UNION SELECT 'engagements', id FROM engagements WHERE body LIKE '%stage2%' OR seo LIKE '%stage2%'
   UNION SELECT 'menus', id FROM menus WHERE items LIKE '%stage2%'
   UNION SELECT 'settings', id FROM settings WHERE value LIKE '%stage2%';
   ```
   Any hit is corrected in the admin after launch (or by editing the record) — images and media are
   stored by ID, so they need no change; canonical URLs, hreflang and the sitemap are always
   generated from `APP_URL`.
5. **Private application folder.** Upload `wafa-app/` from the deployment ZIP to a folder next to —
   never inside — the production `public_html`, e.g. `domains/wafa-cbt.com/wafa-app`.
   (If stage2 and production are in the same account, use a separate copy, not stage2's folder.)
6. **Production `.env`** in `domains/wafa-cbt.com/wafa-app/.env` (permissions 600):
   ```ini
   APP_ENV=production
   APP_DEBUG=false
   APP_KEY=base64:…            # the SAME value as stage2 — never run key:generate
   APP_URL=https://wafa-cbt.com
   APP_PUBLIC_PATH=/home/<user>/domains/wafa-cbt.com/public_html
   INSTALL_TOKEN=              # empty: the web installer must stay disabled
   SEO_FORCE_NOINDEX=true      # keep true until the launch checks pass (Phase 5)
   DB_DATABASE=… DB_USERNAME=… DB_PASSWORD=…   # the NEW production database
   SESSION_SECURE_COOKIE=true
   MAIL_USERNAME=info@wafa-cbt.com (or a dedicated mailbox) MAIL_PASSWORD=…
   MAIL_FROM_ADDRESS=…
   ```
   Keep everything else as in `.env.example`.
7. **Prepare the new web root** in a staging folder first, e.g. `domains/wafa-cbt.com/public_html_new/`:
   the `public_html` contents of the deployment ZIP (`index.php`, `.htaccess`, `build/`, `images/`,
   `fonts/`, `favicon.ico`, `uploads/.htaccess`) **plus** the stage2 `uploads/` folder copied into
   `public_html_new/uploads/`. Set `APP_PUBLIC_PATH` to the final path (`…/public_html`).
8. From SSH, in `domains/wafa-cbt.com/wafa-app`: `php artisan migrate --force` (normally reports
   nothing to migrate if stage2 was updated in Phase 2) and `php artisan about` to confirm the
   environment, URL and database. Caches are built after the cutover (Phase 4 step 4).

## Phase 4 — Cutover (requires explicit approval; ~15 minutes)

1. Lower risk: do it at a quiet time; tell WAFA's team; have the backups at hand.
2. In hPanel → Advanced → **Cache Manager / LiteSpeed**: purge all cache. Disable the LiteSpeed
   Cache **plugin** only if WordPress is kept available elsewhere; it will stop applying once the
   WordPress files are gone.
3. Rename `public_html` → `public_html_wordpress_2026-12` (instant rollback copy — keep it **outside**
   the web root if possible, or at least not reachable: it contains `wp-config.php`).
   Rename `public_html_new` → `public_html`.
4. In `wafa-app`: `php artisan optimize:clear && php artisan optimize`.
5. hPanel → **SSL**: confirm the certificate for `wafa-cbt.com` and `www.wafa-cbt.com` is active;
   "Force HTTPS" may stay on (the site's own `.htaccess` also redirects to HTTPS and www → apex).
6. Purge the Hostinger CDN cache again (hPanel → Performance → CDN → Purge).

## Phase 5 — Launch checks (before allowing indexing)

| Check | How |
|---|---|
| Home EN/AR load over HTTPS, no mixed content | `https://wafa-cbt.com`, `https://wafa-cbt.com/ar` |
| `http://` and `www.` redirect to `https://wafa-cbt.com` | open both |
| Admin sign-in works; Super Admin account(s) correct | `/admin` — then Admin users: deactivate any test/setup accounts |
| Contact form: submission stored **and** notification email received | send one EN and one AR test, then delete the test leads |
| Call and WhatsApp buttons | on a phone: `tel:+201033300023`, `wa.me/201033300023` |
| New pages | `/employee-wellbeing`, `/business-executive-coaching`, menus EN/AR |
| Canonical and hreflang use `https://wafa-cbt.com` | view source on a few pages |
| Sitemap | `https://wafa-cbt.com/sitemap.xml` — only `wafa-cbt.com` URLs |
| Old WordPress URLs | `/about-us`, `/medical-insurance/`, `/events`, `/coaching` → 301; `/shop`, `/wp-login.php` → 410 |
| No sensitive files reachable | `/.env`, `/wafa-app/.env`, `/storage/logs/laravel.log`, `/install` → 403/404 |
| Error pages | a random URL shows the branded 404 |

When all pass and WAFA approves: set **`SEO_FORCE_NOINDEX=false`**, run `php artisan config:clear`,
check **Admin → Site settings → SEO → Allow indexing** is on, and confirm `robots.txt` now allows
crawling and lists the sitemap.

## Phase 6 — After launch

1. **Google Search Console**: verify `wafa-cbt.com` (Domain property via DNS, or paste the HTML tag
   code into Admin → Site settings → SEO), submit `https://wafa-cbt.com/sitemap.xml`, and inspect
   the home page. **Bing Webmaster Tools**: import from Search Console or verify the same way.
2. **Analytics**: add the GA4 / GTM / Meta / LinkedIn / TikTok IDs that WAFA wants in Admin → Site
   settings → Analytics (each has its own on/off switch; they load only after cookie consent).
3. Watch **Admin → Redirects & 410** hit counters for a few weeks and add redirects for any old
   URL that still receives traffic.
4. Keep `public_html_wordpress_2026-12` and the backups for at least 30 days, then archive them
   off the server.
5. Stage2 can remain as a private staging copy (automatically `noindex`), or be deleted.

## Rollback (if a launch check fails and cannot be fixed quickly)

1. Rename `public_html` → `public_html_laravel_failed` and `public_html_wordpress_2026-12` →
   `public_html`. The WordPress database was never modified, so WordPress works immediately.
2. Purge the LiteSpeed and CDN caches.
3. Investigate on stage2, fix, and repeat Phase 4 later. Nothing in the WordPress files or database
   needs restoring because neither was changed.

## Critical rules (summary)

- Never point production at the stage2 database; production gets its own database imported from a
  verified stage2 export.
- Never run `php artisan key:generate` on production; reuse stage2's `APP_KEY`.
- Never place `.env`, `wafa-app/`, SQL dumps, ZIPs or the old WordPress folder inside the web root
  in a reachable form; the web installer stays disabled (`INSTALL_TOKEN` empty).
- Production metadata comes from `APP_URL=https://wafa-cbt.com`; no staging URL may remain in
  `.env`. Staging stays `noindex`; production indexing is enabled only after the launch checks.
