# System architecture

## Stack

| Layer | Technology |
|---|---|
| Language / runtime | PHP 8.3 (production runs 8.3.37; composer requires `^8.3`) |
| Framework | Laravel 13 (`laravel/framework ^13.17`) |
| Admin / CMS | Filament 5 (`filament/filament ^5.10`, Livewire) at `/admin` |
| HTML sanitising | `symfony/html-sanitizer` (rich text from the CMS) |
| Frontend build | Vite, plain CSS and vanilla JavaScript modules (no framework) |
| Database | MySQL on Hostinger (SQLite in tests) |
| Hosting | Hostinger shared hosting, no SSH used; deploys via one-off cron jobs (see DEPLOYMENT-GUIDE) |

## Server layout (both sites)

```
/home/u792655537/
├── domains/
│   ├── wafa-cbt.com/             ← PRODUCTION
│   │   ├── wafa-app/             ← Laravel app (private: .env, app/, vendor/, storage/ …)
│   │   └── public_html/          ← web root (index.php, .htaccess, build/, uploads/, fonts/, images/)
│   ├── stage2.wafa-cbt.com/      ← STAGE2 (same layout, own database, noindex)
│   └── stage.wafa-cbt.com/       ← older, unrelated site; its cron job is not ours
├── backups/                      ← private (700) backups, never under public_html
└── deploy-work/                  ← temporary deploy working folders (emptied after each deploy)
```

`public_html/index.php` (source: `deploy/public_html-index.php`) boots `../wafa-app`. `APP_PUBLIC_PATH`
tells Laravel where the web root is. Nothing private lives in `public_html`; `public_html/uploads/.htaccess`
forbids script execution in uploaded media.

## Request flow

1. Global middleware (prepended in `bootstrap/app.php`):
   `SecurityHeaders` (CSP with per-request nonces, HSTS, nosniff, X-Frame-Options SAMEORIGIN,
   Referrer-Policy, Permissions-Policy) → `HandleRedirects` (Admin-managed 301/302/307/308/410 rules,
   hit counter) → `MaintenanceMode` (Admin switch; signed-in CMS users bypass it).
2. `routes/web.php` registers every public route twice: English at `/` and Arabic under `/ar`
   (route names prefixed `ar.`; build URLs with `lroute()`). `SetLocale` (alias `locale`) sets the
   language and direction (`dir="rtl"` for Arabic).
3. Controllers (`app/Http/Controllers`) load CMS records and render Blade views.

### Public routes

| URL (EN; AR adds `/ar`) | Controller | Notes |
|---|---|---|
| `/` | HomeController | Homepage built from CMS blocks |
| `/about`, `/contact` | PageController | |
| `/{slug}` | PageController@resolve | Service-category landing pages (e.g. `/medical`) and CMS pages |
| `/{category}/{service}` | ServiceController | Service detail pages |
| `/training-programs`, `/training-programs/{slug}` | ProgramController | Filter URLs are noindex + canonical to the list |
| `/corporate-engagements`, `/corporate-engagements/{slug}` | EngagementController | Gallery |
| `/insights…` | InsightController | Articles |
| `/sitemap.xml`, `/robots.txt` | SeoController | Generated; Stage2 robots blocks everything |
| `POST /enquiry` | ContactController | Throttle `enquiries` (3/min, 12/hour) |
| `POST /t` | TrackController | Cookie-free statistics / click tracking |
| `/install` | InstallController | One-time installer; 404 once any user exists or without `INSTALL_TOKEN` |

Reserved first segments that never match a CMS slug: `admin livewire filament install up ar sitemap
robots storage uploads build images fonts t enquiry`.

## Frontend

- Sources: `resources/css` (`tokens`, `base`, `layout`, `components`, `blocks`, `pages`, `services`,
  `fonts`, entry `app.css`) and `resources/js` (entry `app.js` + `modules/`: `areas`, `consent`,
  `disclosure`, `forms`, `gallery`, `header`, `rail` (swipe rows / carousels), `reveal`, `tabs`,
  `track`, `widget`).
- `npm run build` writes hashed files and `manifest.json` to `public/build`, which is deployed to
  `public_html/build`. The layout loads them through `@vite`. **A missing manifest breaks every page**
  (`ViteManifestNotFoundException`) — always ship `public/build` with code changes.
- Brand tokens: navy `#075475`, accessible teal `#0A7A84`, logo teal `#0DA7B2` (overridable in
  Admin → Site → General & brand; tints are derived). Logo and favicon are built in
  (`app/Support/Brand.php`).
- Views: `resources/views/layouts`, `pages/` (home, about, contact, category, generic, legal),
  `services/show`, `heroes/` (10 hero variants), `blocks/` (one partial per CMS block type),
  `partials/` (header, mega menu, footer, enquiry form, contact widget, mobile quick bar, SEO head,
  tracking, consent).

## CMS content model

Content is bilingual: translatable columns hold `{ "en": …, "ar": … }` JSON.

| Model | Key relationships / fields |
|---|---|
| `Page` | `heroImage` → Media; `sections` JSON (CMS blocks) |
| `ServiceCategory` | `services` (hasMany, sorted); `image` → Media |
| `Service` | `category` → ServiceCategory; `heroImage`, `secondaryImage`, `cardImage` → Media; `faqs` (published, sorted); `sections` JSON |
| `Faq` | `service` → Service |
| `TrainingProgram` / `ProgramCategory` | program → category; `image` → Media |
| `Post` / `PostCategory` | post → category; `author` → TeamMember; `image` → Media |
| `Engagement` | `image` → Media; `gallery` JSON (list of media ids) |
| `TeamMember`, `Testimonial` | `photo` → Media (none published at handover) |
| `Menu` | `items` JSON (header, mega menu, footer columns) |
| `Setting` | `group` + `value` JSON; groups include general/brand, contact, channels, social, seo, analytics, consent, footer, forms, behaviour, **mail** |
| `Lead` | Enquiries (status, notes, type, locale, page, UTM, consent, hashed IP) |
| `Redirect` | from, to, status code, `hits`, `last_hit_at` |
| `Media` | disk, path, alt (EN/AR), size, mime, dimensions, generated `variants` |
| `AnalyticsEvent` | Built-in statistics (pruned after 13 months by `wafa:prune-analytics`) |
| `User` | `role` (`super_admin` / `editor`), `is_active`, username, last login |

**CMS blocks** — `app/Cms/Blocks.php` defines 50 section types (hero variants, text, cards, process,
stats, FAQs, galleries, CTA, contact, etc.) with a background choice (`white`, `ivory`, `mist`,
`soft`, `dark`). `app/Filament/Support/BlockBuilder.php` turns that definition into the Admin
section builder; each type renders `resources/views/blocks/<type>.blade.php`.

Migrations: `0001_01_01_*` (users, cache, jobs), `2026_10_17_000100_create_cms_tables`, then
content/data migrations `2026_12_11`, `2026_12_13`, `2026_12_16`. Production: 7 ran, 0 pending.

## Media

- Uploads go through `MediaPicker` (images only, max 8 MB) to the `media` disk =
  `public_html/uploads`. `App\Support\MediaProcessor` records size/mime/dimensions and generates
  responsive WebP (and AVIF where GD supports it) variants with plain GD (no external tools).
- Pages output `<picture>`/`srcset` from the variants; images below the fold lazy-load.
- Production at handover: 13 media records, 54 files under `uploads/`, 0 missing files, 0 duplicates.

## Admin (Filament)

Panel at `/admin`. `User::canAccessPanel()` requires `is_active` and a valid role.

| Area | Editor | Super Admin |
|---|---|---|
| Pages, Services, Service categories, FAQs, Training programs & categories, Engagements, Posts & categories, Team, Testimonials, Menus, Media | ✔ | ✔ |
| Leads (enquiries), Redirects, Users, Site settings, Email & SMTP, Dashboard statistics | – | ✔ |
| SEO checks | ✔ | ✔ |

Restricted pages/resources use the `App\Filament\Concerns\SuperAdminOnly` trait.

## Enquiries and email

1. `ContactController@store` validates (honeypot `website`, encrypted timestamp `_ts`, consent),
   **saves the `Lead` first**, then sends `NewLeadMail` inside `try/catch`. A mail failure is logged
   through `MailSettings::sanitize()` (credentials stripped) and never loses the enquiry.
2. `App\Support\MailSettings` reads the `mail` settings group (Admin → Site → Email & SMTP).
   `apply()` overrides the `.env` mail config at runtime; the SMTP password is stored encrypted with
   the app key and never sent to the browser. Recipient: `mail.notify_email` → `forms.notify_email`
   → contact email.
3. Production at handover: SMTP via `smtp.hostinger.com:465` (SSL), sender `info@…`, notifications on.

## Scheduling, logs, caches

- `routes/console.php` schedules `wafa:prune-analytics` monthly. **Production has no
  `schedule:run` cron**, so it does not run automatically (low impact; see DEPLOYMENT-GUIDE §8).
- Logs: `wafa-app/storage/logs/laravel-YYYY-MM-DD.log`, level `warning`, kept 14 days.
- Production keeps config, route and event caches (`php artisan optimize`); every deploy runs
  `optimize:clear` then `optimize`.

## Artisan commands

| Command | Purpose |
|---|---|
| `wafa:admin` | Create or reset an admin user from the command line |
| `wafa:prune-analytics` | Delete statistics older than 13 months |
