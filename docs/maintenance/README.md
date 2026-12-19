# WAFA-CBT — maintenance documentation

Handover set, written on 17 Dec 2026 against the code at the production release
(see `RELEASE-HISTORY.md`). Start here:

| Document | For |
|---|---|
| [SYSTEM-ARCHITECTURE.md](SYSTEM-ARCHITECTURE.md) | How the application is built: Laravel, frontend, Admin, database, media |
| [DEPLOYMENT-GUIDE.md](DEPLOYMENT-GUIDE.md) | Development workflow, Stage2 and Production deploys, backup, rollback, recovery |
| [ADMIN-GUIDE.md](ADMIN-GUIDE.md) | Day-to-day editing: pages, services, images, enquiries, SMTP, social, SEO |
| [ENVIRONMENT-REFERENCE.md](ENVIRONMENT-REFERENCE.md) | Every `.env` variable, what it does and safe values (no secrets) |
| [FUTURE-CHANGE-GUIDE.md](FUTURE-CHANGE-GUIDE.md) | Adding pages, services, images and features without breaking things |
| [CLIENT-PORTAL.md](CLIENT-PORTAL.md) | Client analytics portal (Stage2): logins, roles, privacy controls, data imports |
| [EVENT-PHOTO-EDITING-HANDOFF.md](EVENT-PHOTO-EDITING-HANDOFF.md) | Pending retouch of engagement photos (tablecloth colour) |
| [RELEASE-HISTORY.md](RELEASE-HISTORY.md) | What was released, when, from which commit |
| [FINAL-ACCEPTANCE.md](FINAL-ACCEPTANCE.md) | Closure record: checks passed, backup, housekeeping, optional future maintenance |

Older documents in `docs/` remain as historical records. `docs/PROJECT-OVERVIEW.md` describes the
October 2026 build (old palette, earlier homepage) and is partly outdated; where it disagrees with
these files, these files are correct. `docs/PRODUCTION-MIGRATION.md` still carries its pre-launch
"NOT EXECUTED" banner; the migration was carried out on 11 Dec 2026 (see RELEASE-HISTORY).
