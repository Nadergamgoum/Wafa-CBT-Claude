# Admin guide (quick reference)

Sign in at **https://wafa-cbt.com/admin**. The full, step-by-step guide with every field is
`docs/ADMIN-GUIDE.md`; this page is the short version for day-to-day work, matching the code at
handover.

**Roles** — *Super Admin*: everything. *Editor*: content only (pages, services, images, menus,
programs, engagements, articles, FAQs, SEO checks); no Leads, Users, Redirects, Site settings or
Email & SMTP. Create users in **Users** (Super Admin); deactivate rather than delete leavers.

**Languages** — every text field has an **English** and **العربية** tab. Fill both; an empty Arabic
field falls back to the English text, so an untranslated field shows English on the Arabic site. Use "WAFA" as the brand name in both languages.

## Pages

**Content → Pages**. Each page has a title, slug, hero (image + text), **Sections** (the section
builder: add, reorder by drag, hide with *Show this section*, choose a background) and an **SEO** tab.
Homepage, About and Contact are pages too. Do not change slugs of live pages without adding a
redirect (Redirects, below).

## Services

**Services → Service categories** (Insurance / medical `/insurance`, People & Organization `/people-organization`, Learning, Growth & Wellbeing `/learning-leadership`) and
**Services → Services**. A service has category, slug, card text and **card image**, hero image,
optional secondary image, sections, FAQs (**Services → FAQs**, linked to the service), and SEO.
Its URL is `/<category-slug>/<service-slug>` (Arabic: `/ar/…`). Sort order controls menus and grids.

## Images and galleries

- **Media** library: upload JPG, PNG, WebP, AVIF or GIF up to **8 MB**. Responsive WebP/AVIF versions are
  made automatically. Always fill **Alt text** (EN and AR). Prefer landscape photos ≥ 1600 px wide.
- Images are chosen from the library in each record (hero, card, secondary image).
- **Corporate engagements**: each engagement has a cover image and a **Gallery** (pick several
  images, drag to order). The public gallery supports swipe and arrows on phones.
- Do not delete a media item that is still used; replace the file instead (Media → edit → upload),
  which keeps every reference.

## Enquiries (Leads) — Super Admin

**Leads → Form submissions**: every contact, consultation, medical and training enquiry, with
language, page and consent. Set status (New / Contacted / Qualified / Closed / Spam), add notes,
filter, search and **Export CSV**. Enquiries are saved even if the notification email fails.

## Email & SMTP — Super Admin

**Site → Email & SMTP**:
- *Enquiry notifications*: on/off and **Send notifications to** (empty = contact email).
- *SMTP server*: host `smtp.hostinger.com`, port `465`, encryption `SSL`, username = the full mailbox
  address, password. The password is **stored encrypted and never shown again**; leave it blank to
  keep it, or tick *Remove the saved password*.
- *Sender*: From address (use the same `@wafa-cbt.com` mailbox as the username) and name.
- **Send test email** checks the settings and shows a clear error (no password in it) if delivery fails.

If the mailbox password changes in Hostinger (hPanel → Emails), update it here. Never send
passwords by chat or email.

## Social media — Super Admin

**Site → Site settings → Social media**: *Add profile*, choose the platform, paste the full
`https://` profile address, toggle *Show in footer*, drag to reorder. Addresses that are not
`https://` URLs are rejected. Empty or switched-off profiles are hidden; icons open in a new tab.
At handover: Facebook, Instagram and LinkedIn are set; YouTube and others are empty (hidden).

## SEO

Each page/service/program/article has an **SEO** tab (title, description, social image, canonical,
index/noindex) per language with live checks. **Site → SEO checks** lists issues site-wide.
**Site settings → SEO & search engines**: title pattern, default description, Search Console and Bing
verification, sitemap contents. The sitemap (`/sitemap.xml`) and `robots.txt` update automatically.
Production must keep indexing on; Stage2 is forced to noindex by its server configuration.

## Redirects — Super Admin

**Site → Redirects & 410**: map old URLs to new ones (301) or answer 410 for removed content. The
hit counter shows old links still in use.

## Other settings (Super Admin)

Site settings tabs: *General & brand* (logo, colours, typography), *Contact & WhatsApp* (phone,
email, WhatsApp, mobile contact bar, contact widget), *Analytics & tracking*, *Cookies & consent*,
*Footer & forms*, *Site behaviour* (language switcher, **maintenance mode**).
