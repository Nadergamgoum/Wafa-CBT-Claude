# Client portal — medical insurance analytics

| Site | Mode | Client login | Admin |
|---|---|---|---|
| Production `wafa-cbt.com` | **Real data** (`PORTAL_ENABLED=true`, `PORTAL_DEMO_DATA` unset) | https://wafa-cbt.com/client/login | https://wafa-cbt.com/admin → *Client portal* |
| Stage2 `stage2.wafa-cbt.com` | **Synthetic demo** (`PORTAL_ENABLED=true`, `PORTAL_DEMO_DATA=true`) | https://stage2.wafa-cbt.com/client/login | https://stage2.wafa-cbt.com/admin → *Client portal* |

The deployment state is in [RELEASE-HISTORY.md](RELEASE-HISTORY.md).

## Real-data mode and demo mode
- `PORTAL_DEMO_DATA` is off unless it is set. When it is off:
  - clients flagged *demo* cannot sign in and are not offered in Admin;
  - `KazyonDemoSeeder` refuses to run, and it never converts a real client;
  - no DEMO banner is shown.
- Before the first approved import, the dashboard says *"No consumption data has been published for this reporting
  period."* Staged (unapproved) data is never shown to clients.
- `php artisan portal:status` is a read-only check:
  - it prints the flags, per-client counts, synthetic markers, the storage location, the export routes, the session flags and the PHP upload limits;
  - in real-data mode it exits with an error if any synthetic or test record exists (demo clients or imports, generated imports, `.invalid` or `.test` users).
- `php artisan portal:provision-client kazyon Kazyon --ar=كازيون` creates a real client (no users, no data,
  employee-level detail **off**, suppression threshold 5). It is idempotent.

## Creating client users (no passwords in chat or email)
1. Admin → **Client portal → Client users → New**.
2. Choose client **Kazyon**, a role (below), the person's name and e-mail, a strong password (12+ characters with
   upper case, lower case and a number) and a language.
3. Give the password in person or through a password manager. Ask the user to keep it private.
4. Deactivate users who leave. Failed and successful logins are in the audit log.

## Roles
| Role | Dashboard | Claim records | Members list | Members Excel export |
|---|---|---|---|---|
| Viewer | ✓ (aggregated) | — | — | — |
| Analyst | ✓ | ✓ | ✓ | — |
| Client admin | ✓ | ✓ | ✓ | ✓ |

Employee-level detail (names, staff numbers, top-members table, name and staff search) also needs the client's
**Allow employee-level claim detail** switch, which is **off** for the real Kazyon client. Turn it on only after
Kazyon confirms in writing its authorisation, privacy basis and the list of people allowed to see it. Diagnosis
groups that reach fewer than 5 members are always merged ("suppressed"), whatever the role.

## Insurance policies (Admin → Client portal → Insurance policies)
- A policy holds the name, the policy number and the policy start (inception) and end (expiry) dates.
- These dates are **not** the data dates. They are used only to warn when a reporting period falls outside the policy.
- Create the policy before uploading its consumption.

## Uploading consumption (Admin → Client portal → Data imports → Upload client data)
1. **Client and data type:** Kazyon, *Medical consumption (claims)*.
2. **Insurance policy and reporting dates**
   - *Insurance policy*.
   - *Upload type*:
     - **New / additional claims**: rows already published are skipped, so monthly files can overlap.
     - **Correction / replacement**: replaces every published claim of that policy dated within the reporting period.
   - *Reporting period start* and *end*.
   - **Consumption data through**: the last date the file covers, e.g. 15 Dec 2026. Clients see it as
     "Consumption data through 15 December 2026". It cannot be in the future. The portal never assumes "today".
3. **File**
   - *File received / uploaded at*: Cairo time; defaults to now.
   - Optional *internal notes*, visible to WAFA admins only.
   - The workbook: `.xlsx`, tab-separated `.xls` (Windows-1256 Arabic) or `.csv`/`.tsv`, up to 40 MB.
     Old binary `.xls` must be saved as `.xlsx` first.
   - Files are stored privately in `storage/app/private/portal-imports` and are never public.
   - The same file cannot be uploaded twice while its import is staged or published.
4. **Review** (nothing is visible to the client yet):
   - Reporting dates and the claim date range found in the file.
   - **Date checks**:
     - ⛔ blocking: claims dated after *Data through*; *Data through* in the future or outside the reporting
       period; missing dates; claims before the start in a replacement upload.
     - ⚠ warnings: reporting period outside the policy dates; claims before the start in an additional upload;
       latest claim more than a month before *Data through*.
   - Reconciliation: file total = staged + excluded.
   - **Affected data review**: class, relation, category, sub-category and top diagnoses, with the distinct members and staff numbers.
   - Column mapping, ignored sensitive columns, validation issues and a 10-row preview.
5. Fix any problem:
   - **Adjust column mapping**: the data is re-validated.
   - **Edit reporting dates**: a reason is required, and old and new values are written to the audit log.
     After publication, changes that would contradict the published claims are refused.
6. **Approve & publish** (disabled while a blocking check is open). You can set the publication date and time; the
   client sees it as "Last updated". The dashboard changes only at this step.
7. **Roll back** removes a published import from the portal and restores the claims it replaced. An older import
   cannot be rolled back while a newer correction has replaced its claims: roll back the correction first.

Consumption mapping for the insurer's format:
- amount = *AMOUNT PAID BY RISK CARRIER* (actual paid consumption);
- category = *RELATED SMQ*; sub-category = *SUB-CATEGORY*;
- status = *VALIDATION FLAG*; coverage = *COVERAGE*.

Never imported: national ID, phone, full date of birth (only the year is kept), father's name, NSSF, TOTAL.

## Uploading active members
1. Same page, data type *Active members*. Enter **Members list as of** (required, not in the future).
2. Review, then publish. The new list replaces the previous one, which becomes *superseded* and stays in history.
   Rolling back the new list restores the previous one.
3. Clients see "Members as of …" and "Last updated" on the Active members page.
   - Search and filters are available to analysts and client admins.
   - **Export to Excel** is for client admins only: the current filters, at most 20,000 rows and 15 columns, 5 exports per 10 minutes, audited.

## Privacy and security controls
- **Separate login** (`client` guard): portal users cannot reach `/admin`, and CMS users are not portal users.
- **Tenant isolation**: every query is scoped to the signed-in user's client. A policy id from another client is ignored, and no client id is accepted from a request.
- **Consumption is view-only**:
  - there are no export, CSV, PDF or download routes (enforced server-side; `portal:status` checks that the only export route is the members export);
  - data APIs are POST with CSRF, so filters never appear in URLs or access logs;
  - pages hold at most 25 rows.
- **Small-group suppression**: diagnosis, ICD and medical-category groups that reach fewer members than the threshold are merged, and filters that narrow to fewer people hide the figures.
- **Audit log** (`portal_audit_logs`): logins, failed logins, logouts, claim views, member exports, imports, date changes, publications and rollbacks. There is no personal data in the details, and IPs are stored hashed.
- **Rate limits**: login 5/min, API 120/min, export 5/10 min.
- **Response headers**: every portal response sends `X-Robots-Tag: noindex` and `Cache-Control: no-store`.

## Not implemented (by design or pending)
- **Offline / not-yet-received consumption** is not calculated (no agreed method). Only received claims are shown.
- **No budgets, limits, loss ratios or premiums**: the source files do not contain them.
- **No authentic Kazyon logo** is stored. A neutral monogram is shown until an approved logo is uploaded in Admin → Clients.

## Stage2 demo data
- Only on Stage2 (`PORTAL_DEMO_DATA=true`), run `php artisan db:seed --class=KazyonDemoSeeder --force`.
- It (re)creates the synthetic demo:
  - about 1,450 fictional employees plus dependents;
  - 18,694 claim lines, EGP 9,816,768.95;
  - reporting period 10 Jan–15 Dec 2026, Data through 15 Dec 2026;
  - public WHO ICD-10 codes and generic provider names.
- Never copy Stage2's database or demo records to Production.
