# Environment reference (`.env`)

Each site has its own `wafa-app/.env` (mode **600**, outside `public_html`). Template:
`.env.example`. This file lists names and purpose only — **no real values**. Never commit `.env`,
paste it into chat/tickets, or copy it between sites unchanged (database and URL differ).

After editing `.env` on the server, run `php artisan optimize:clear && php artisan optimize` in
`wafa-app` — Production caches the configuration, so changes are ignored until the cache is rebuilt.

## Application

| Variable | Production | Stage2 | Purpose / notes |
|---|---|---|---|
| `APP_NAME` | `WAFA` | `WAFA` | Default mail sender name, titles |
| `APP_ENV` | `production` | `production` | Keep `production` on both (enables caches and safe error pages) |
| `APP_KEY` | set | set | **Secret.** Encrypts sessions, the stored SMTP password and the form timestamp. **Never regenerate** — the stored SMTP password and all sessions would become unreadable. Both sites currently share the same key (see risks below). |
| `APP_DEBUG` | `false` | `false` | Must stay `false` on any public site (true leaks stack traces and config) |
| `APP_URL` | `https://wafa-cbt.com` | `https://stage2.wafa-cbt.com` | Canonical URLs, sitemap, mail links; HTTPS is forced when it starts with `https` |
| `APP_PUBLIC_PATH` | `…/domains/wafa-cbt.com/public_html` | `…/domains/stage2.wafa-cbt.com/public_html` | Web root; uploads disk = `<this>/uploads` |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE` | `en` | `en` | English is the default; Arabic lives under `/ar` |
| `APP_FAKER_LOCALE` | `en_US` | | Tests/seeders only |
| `APP_MAINTENANCE_DRIVER` | `file` | | Laravel's own `artisan down` (the Admin maintenance switch is separate) |
| `INSTALL_TOKEN` | **not set** | **not set** | One-time web installer token. Leave unset; `/install` returns 404 anyway once an admin exists |
| `SEO_FORCE_NOINDEX` | `false` | **`true`** | `true` forces noindex meta, `X-Robots-Tag` and `Disallow: /` in robots.txt. Must be `true` on any staging copy and `false` on Production. (Hosts starting `stage.`, `stage2.`, `staging.`, `dev.`, `test.` are also noindexed automatically as a safety net.) |
| `BCRYPT_ROUNDS` | `12` | | Password hashing cost |

## Logging

| Variable | Value | Purpose |
|---|---|---|
| `LOG_CHANNEL` | `daily` | One file per day in `storage/logs` |
| `LOG_LEVEL` | `warning` | Records warnings/errors only (no request data) |
| `LOG_DAILY_DAYS` | `14` | Days kept |

## Database

| Variable | Purpose |
|---|---|
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` / `DB_PORT` | `localhost` / `3306` (Hostinger local MySQL) |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | **Secret / site-specific.** Production and Stage2 use **different** databases and users. Find them in hPanel → Databases. Verified separate at handover (different database fingerprints). |

## Session and cookies

| Variable | Value | Purpose |
|---|---|---|
| `SESSION_DRIVER` | `database` | Sessions in the `sessions` table |
| `SESSION_LIFETIME` | `120` | Minutes |
| `SESSION_ENCRYPT` | `true` | Session payload encrypted |
| `SESSION_COOKIE` | `wafa_session` | |
| `SESSION_SECURE_COOKIE` | `true` | HTTPS only |
| `SESSION_HTTP_ONLY` | `true` | Not readable by JavaScript |
| `SESSION_SAME_SITE` | `lax` | CSRF hardening |
| `SESSION_PATH` / `SESSION_DOMAIN` | `/` / `null` | Keep `null` so the cookie is host-only |

## Cache, queue, files

| Variable | Value | Purpose |
|---|---|---|
| `CACHE_STORE` | `file` | No Redis on shared hosting |
| `QUEUE_CONNECTION` | `sync` | Mail is sent during the request (the enquiry is saved before sending) |
| `FILESYSTEM_DISK` | `local` | Uploads use the dedicated `media` disk (from `APP_PUBLIC_PATH`) |
| `BROADCAST_CONNECTION` | `log` | Unused |

## Mail

| Variable | Purpose |
|---|---|
| `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT` | Defaults: `smtp`, `smtps`, `smtp.hostinger.com`, `465` |
| `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | **Fallback only.** Both sites leave username/password empty in `.env`; the live configuration is entered in **Admin → Site → Email & SMTP**, which overrides these at runtime and stores the password encrypted with `APP_KEY`. |

## Frontend

| Variable | Purpose |
|---|---|
| `VITE_APP_NAME` | Build-time app name (not secret) |

## Safe-configuration checklist

- `APP_DEBUG=false`, `APP_ENV=production` on both sites.
- `.env` is mode 600 and not inside `public_html` (verified: `/.env` and `/wafa-app/.env` return 403).
- `SEO_FORCE_NOINDEX=true` only on Stage2.
- `INSTALL_TOKEN` absent.
- No secrets in Git: `.env` is git-ignored; only `.env.example` (empty secrets) is committed.

## Known risk: shared `APP_KEY` (accepted at handover, not rotated)

**Finding (16 Dec 2026 audit):** Stage2 was created from Production and both `.env` files hold the
**same `APP_KEY`** (identical fingerprint). Databases, URLs and indexing are separate; only the key
is shared.

**Why it matters:** the key encrypts session cookies, the SMTP password stored by Admin → Email & SMTP
and the enquiry form's timestamp. With one shared key, anyone who obtained Stage2's `.env` (a less
watched site) could decrypt Production's stored SMTP password from a Production database backup or
forge Production session cookies. Today the exposure is low: both `.env` files are mode 600 outside
`public_html` and return 403 on the web, and Stage2 stores no SMTP password.

**Decision:** no rotation at handover (owner's instruction, 17 Dec 2026). **Production's key must
never be rotated** — it would make the stored SMTP password unreadable and sign everyone out.

### Safe future rotation plan — Stage2 only

Do this in a quiet period; it affects only `stage2.wafa-cbt.com`.

1. **Back up Stage2 first:** `~/domains/stage2.wafa-cbt.com/wafa-app/.env` (copy to a private
   `~/backups/stage2-env-<date>/`, mode 600) and a Stage2 database export.
2. **Confirm the target:** open `~/domains/stage2.wafa-cbt.com/wafa-app/.env` and check
   `APP_URL=https://stage2.wafa-cbt.com`. Never run the next step in `~/domains/wafa-cbt.com`.
3. **Generate the new key on Stage2:** in `~/domains/stage2.wafa-cbt.com/wafa-app` run
   `php artisan key:generate --force` (it rewrites only this site's `.env`). Optionally keep the old
   key for a short grace period with `APP_PREVIOUS_KEYS=<old key>` in Stage2's `.env` (Laravel then
   still decrypts old values), and remove that line afterwards.
4. `php artisan optimize:clear && php artisan optimize` (Stage2).
5. **Effects to expect:** Stage2 users are signed out; any Stage2 SMTP password saved in Admin must be
   entered again (none is saved at handover); an enquiry form that was open during the switch must be
   reloaded once.
6. **Verify:** compare fingerprints without printing keys —
   `grep '^APP_KEY=' .env | sha256sum | cut -c1-8` on each site — they must now differ. Check
   Stage2 `/`, `/ar`, `/admin` login and Production `/admin` login (unchanged).
7. Never paste either key into chat, tickets, Git or documentation.
