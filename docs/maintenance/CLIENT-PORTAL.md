# Client portal — medical insurance analytics (Stage2 demo)

**Status (19 Dec 2026):** deployed to **Stage2 only** and switched on there (`PORTAL_ENABLED=true`).
Production runs none of this code and answers `404` for `/client/*`. Do not deploy to Production without
explicit approval.

| | URL |
|---|---|
| Client login | https://stage2.wafa-cbt.com/client/login |
| Executive dashboard | https://stage2.wafa-cbt.com/client/dashboard |
| Consumption explorer | https://stage2.wafa-cbt.com/client/consumptions |
| Active members | https://stage2.wafa-cbt.com/client/active-members |
| Admin (Super Admin) | https://stage2.wafa-cbt.com/admin → *Client portal* group |

## Setting up the demo login (no passwords in chat or email)
1. Sign in to Stage2 Admin as a Super Admin → **Client portal → Client users → New**.
2. Client **Kazyon**, a role (see below), the presenter's name and e-mail, and a strong password
   (12+ characters, upper/lower case and a number). Locale EN or AR.
3. Give the password to the presenter in person or through a password manager. Do not send it by plain e-mail or chat.
4. After the meeting, set the user to inactive or delete it.

## Roles
| Role | Dashboard | Claim records | Members list | Members Excel export |
|---|---|---|---|---|
| Viewer | ✓ (aggregated) | — | — | — |
| Analyst | ✓ | ✓ | ✓ | — |
| Client admin | ✓ | ✓ | ✓ | ✓ |

Employee-level detail (names, staff numbers, top-members table, name and staff search) is shown only if the
client's **Allow employee-level claim detail** switch is on. It is on only for the synthetic Kazyon demo. For a
real client, keep it off until the client has confirmed in writing its authorisation, privacy basis and access policy.

## Privacy and security controls
- Separate login (`client` guard): portal users cannot reach `/admin`, and CMS users are not portal users.
- Tenant isolation: every query is scoped to the signed-in user's client (global scope plus explicit filters).
  A period id from another client is ignored, and no client id is ever accepted from a request.
- Consumption is **view only**. There are no export, CSV, PDF or download routes. Data APIs are POST plus CSRF,
  so filter values never appear in URLs or access logs. Pages hold at most 25 rows, and page numbers are capped.
- Small-group suppression: diagnosis, ICD and medical-category groups that reach fewer members than the client's
  threshold (default 5) are merged into one "suppressed" group. Filters that narrow to fewer people hide the figures.
- The Active Members Excel export is the only export. Only client admins can use it. It is rate-limited (5 per 10 min),
  capped at 20,000 rows, minimised to 15 columns (no national ID, phone, date of birth or NSSF), and audited.
- Audit log (`portal_audit_logs`): logins, failed logins, logouts, claim views, member exports and imports.
  No personal data is in the details, and IPs are stored as hashes.
- Rate limits: login (5/min per e-mail+IP), API (120/min), export (5/10 min). Every portal response sends
  `X-Robots-Tag: noindex` and `Cache-Control: no-store`.

## Importing a client's data (Admin → Client portal → Data imports → Upload data)
1. Choose the client, the data type (consumption or active members) and, for consumption, the policy period.
2. Upload the workbook. Accepted formats: `.xlsx`; `.xls` (including the insurer's tab-separated text saved as
   `.xls`, Windows-1256 Arabic); `.csv`/`.tsv`. Old binary `.xls` must first be saved as `.xlsx`.
   Files go to private storage (`storage/app/private/portal-imports`) and are never public.
3. The import is staged. The review page shows the detected format, the column mapping (detected from header names,
   so future files may differ), unmapped and deliberately ignored sensitive columns, validation issues, the
   reconciliation (file total = staged + excluded) and a 10-row preview.
4. **Adjust column mapping** if a header was not recognised; the data is re-validated.
5. **Approve & publish** makes the rows visible to the client. Rows already published by an earlier import are
   skipped, so nothing is counted twice. The exact same file cannot be uploaded twice while its import is staged or
   published. A new members list replaces the previous one, which stays in history.
6. **Roll back** removes a published import's rows from the portal. The file and the history are kept.

Consumption mapping used for the insurer's format: amount = *AMOUNT PAID BY RISK CARRIER* (actual paid
consumption), category = *RELATED SMQ*, sub-category = *SUB-CATEGORY*, claim status = *VALIDATION FLAG*,
coverage = *COVERAGE*. Never imported: national ID, phone, full date of birth (only the year is kept),
father's name, NSSF, TOTAL.

## Not implemented (by design or pending)
- **Offline / not-yet-received consumption:** not calculated (no agreed method). Only actual received claims
  are shown. The extension point is `App\Portal\ClaimAnalytics`.
- No budgets, limits, loss ratios or premium figures: the source files do not contain them.
- Real Kazyon data has **not** been imported. The demo uses a synthetic dataset (`KazyonDemoSeeder`).
- No authentic Kazyon logo is stored. The portal shows the name with a neutral monogram until an approved logo is
  uploaded in Admin → Clients.

## Demo data
`php artisan db:seed --class=KazyonDemoSeeder --force` (re)creates the synthetic Kazyon dataset: about
1,450 fictional employees plus dependents, 18,694 claim lines, EGP 9,816,768.95, 1 Jan–15 Dec 2026, public
WHO ICD-10 codes and generic provider names. It is deterministic (fixed seed) and replaces only demo imports.
