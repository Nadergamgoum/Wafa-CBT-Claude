# Future change guide

Rule of thumb: **content changes happen in the Admin; code changes go through Git → CI → Stage2 →
Production** (DEPLOYMENT-GUIDE). Never edit files directly on the server, and never edit Production
before the same change has been checked on Stage2.

## 1. Content-only changes (no developer needed)

| Task | Where |
|---|---|
| Change text, swap an image, reorder/hide a section | Admin → the page/service → Sections |
| New CMS page (e.g. a campaign page) | Admin → Pages → New. Slug becomes `/<slug>` and `/ar/<slug>`. Add it to a menu in **Menus** and fill both languages + SEO |
| New service in an existing category | Admin → Services → New: category, slug, card text, card + hero image, sections, FAQs, SEO. It appears in the category page, menus and sitemap automatically |
| New training program / engagement / article | Admin → Training programs / Corporate engagements / Insights |
| New images | Admin → Media (≤ 8 MB, JPG/PNG/WebP/AVIF/GIF, alt text EN + AR) |
| Rename a URL | Change the slug **and** add a 301 in Redirects from the old path |
| Contact details, WhatsApp, social, SMTP | Admin → Site settings / Email & SMTP |

Content edits are made directly on Production's Admin (Stage2 has its own, separate content; it is
not synced). If you want to rehearse a big content change, do it on Stage2 first, then repeat it on
Production by hand. **Never copy the Stage2 database to Production.**

## 2. Code changes — workflow

1. Branch from the default branch; make the change; add/adjust a test in `tests/Feature`.
2. `php artisan test` and `npm run build` locally; push; wait for green CI.
3. Release as a patch (DEPLOYMENT-GUIDE §2), Stage2 first, QA, then Production.
4. Add a line to `docs/maintenance/RELEASE-HISTORY.md`.

### Where things live

| Change | Files |
|---|---|
| Styling | `resources/css/*.css` (design tokens in `tokens.css`; RTL rules use logical properties — prefer `margin-inline-start` over `margin-left`) |
| Behaviour (menus, swipe rows, tabs, gallery, forms) | `resources/js/modules/*.js` |
| Page templates | `resources/views/pages`, `services/show.blade.php`, `heroes/` |
| A section type | `app/Cms/Blocks.php` (definition) + `resources/views/blocks/<type>.blade.php` (markup) |
| Fixed interface text (buttons, form labels) | `lang/en/*.php` and `lang/ar/*.php` — always both |
| Routes | `routes/web.php` (public routes are registered for EN and AR in one loop) |
| Admin screens | `app/Filament/Resources/*`, `app/Filament/Pages/*` |
| Database structure | a new migration in `database/migrations` (never edit an old one) |

## 3. Adding a new section (block) type

1. In `app/Cms/Blocks.php` add `'my_block' => ['Admin label', 'any', [fields…]]`. Scope `any` makes it
   available everywhere; `home`, `service`, etc. restrict it. Field types: `t` (short bilingual
   text), `ta` (long bilingual text), `link`, `media`, `icon`, `['items', [...]]` (repeater).
2. Create `resources/views/blocks/my_block.blade.php`. The block's values are in `$b` and its anchor id in
   `$bid` (copy an existing block such as `statement.blade.php`). Read text with
   `t($b['title'] ?? null)` (falls back to English), images with `media_find($b['image'] ?? null)`
   and the `<x-media>` component (responsive, lazy-loaded).
3. Style it in `resources/css/blocks.css`; check at 360 px, 768 px and desktop, in EN and AR.
4. The Admin section builder picks it up automatically.

## 4. Adding a new feature that needs data

- Create a migration + model; for bilingual fields use JSON columns cast to `array` and read them with
  `t()`. Add a Filament resource; use `SuperAdminOnly` if editors must not see it.
- Release with `migrate` mode (DEPLOYMENT-GUIDE §2.2); the patch script backs up the database first.
- New Composer packages cannot ship as a patch — `vendor/` must be rebuilt and uploaded (plan a full
  deployment with a full backup).

## 5. Avoiding breakage — checklist before every release

- [ ] `public/build` rebuilt and included (missing manifest = every page errors).
- [ ] Tests pass locally and in CI (`MaintenanceReadinessTest`, `PublicSiteTest`, `AdminTest`,
      `EnquiryFormTest`, `EmailSettingsTest` cover routes, admin access, the form, social and SMTP).
- [ ] Both languages checked; Arabic is right-to-left; no horizontal scroll on phones.
- [ ] No hard-coded business facts, statistics, client names or testimonials that WAFA has not
      approved. Medical/mental-health content stays educational. Brand name is "WAFA".
- [ ] No secrets in commits (`git diff --cached` before committing; `.env` stays ignored).
- [ ] Slug changes have redirects.
- [ ] Stage2 still noindex; Production `/robots.txt` has no `Disallow: /`.
- [ ] Deploy cron job deleted after it ran; `~/deploy-work` empty.

## 6. Things not to change casually

- `APP_KEY` (see ENVIRONMENT-REFERENCE).
- `deploy/public_html-index.php` / `public_html/.htaccess` (security headers, private paths, HTTPS).
- `public_html/uploads/.htaccess` (blocks script execution in uploads).
- The order "save enquiry, then send mail" in `ContactController` (enquiries must never be lost).
- Existing migrations and the reserved route list in `routes/web.php`.
