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
- **Offline consumption formula**: no distribution method has been approved. The Offline Adjustment Builder records requests and previews them, but every request stays "Draft — awaiting calculation-rule configuration" and nothing is published (see V2 below).
- **No budgets, limits, loss ratios or premiums**: the source files do not contain them.
- **No authentic Kazyon logo** is stored. A neutral monogram is shown until an approved logo is uploaded in Admin → Clients.

## V2: insurance months, month imports, visibility, families, offline, admin workbook

**Insurance months.** Months run from the policy anniversary day. For a policy starting 25 Apr 2026, Month 1 is 25 Apr–24 May and Month 2 is 25 May–24 Jun.
- Each start is computed from the original start day, so a start on the 29th–31st or 29 Feb does not drift.
- The last month is capped at the policy end, and there are no gaps or overlaps.
- A claim belongs to the month of its claim date.
- Policy dates lock once data exists, and policies of one client cannot overlap. A renewal is a new policy.
- To backfill months and families after deploying V2, run `php artisan portal:rebuild-derived [--client=slug] [--dry-run]`.

**Admin → Insurance policies → "Months & workbook".** This page shows one row per month: its state, actual and estimate totals, and the source imports. From it you can:
- **Add data** to a month that is not yet published;
- **Replace** a month;
- configure **Offline** for a month;
- **Prepare adjusted workbook**.

**Add vs Replace** (Data imports):
- **Add** refuses months that are already published.
- **Replace** supersedes everything published for the selected months, both actual lines and offline estimates. The review shows a before/after comparison per month.
- Lines dated in other months or outside the policy are never imported and never moved. They are listed in the review as "late claims".
- Identical-looking lines are listed by row number. Publishing them requires the explicit "I reviewed the identical-looking lines" confirmation, because the files carry no claim ID.
- Publication is atomic and refuses to run if another publication changed the same months.
- **Rollback** keeps every row (as `published = false`) and restores exactly what the replacement superseded, including offline estimates.

**Visibility & families** (Admin → Clients → "Visibility & families", Super Admin only):
- **Field matrix**: for each screen (Consumption Explorer, Employee & Family, Active Members, Members export), set each field to visible / searchable / filterable / detail / export.
- **Enforcement**: the server applies the matrix. Hidden fields are never selected, filtered or searched, and totals never change.
- **Privacy defaults**: card numbers, membership status, expiry and eligibility dates, the employee flag and endorsement reasons are off by default.
- **Family linkage**: a family is formed only from explicit identifiers. The options are:
  - the members list principal number;
  - the claim staff-number suffix (`1234-1` belongs to `1234`);
  - both.
  The page shows how many lines would link before you save. Until linkage is set, the client's Family View stays disabled. Unresolvable members are shown alone and flagged, never guessed.

**Offline Adjustment Builder** (Admin → Client portal → Offline adjustments):
- **Request scope**: client, policy, months, class, member status, category, sub-category, other filters, method (% or fixed) and value.
- **Preview**: affected actual lines, base amount and intended impact.
- **Pipeline**: calculate → approve → publish, then unpublish or withdraw. Every step is audited.
- **No rule configured**: `config('portal.offline_strategies')` is empty, so calculation, approval and publication are refused. Strategies are added there in code once the business rule is approved.
- **When a rule exists**: estimates become separate claim rows (`is_estimate`) at member and sub-category level. Actual amounts are never changed.
- **What clients see**: totals include the estimates, but line counts and records do not, and the note "Consumption figures may include estimated claims not yet fully settled." appears. Clients never see methods, percentages or rules.

**Adjusted consumption workbook** (admin only):
- **Source**: re-reads the original insurer files (checksum-verified) for the selected months. It keeps their columns, column order and row order, adds approved estimates to their line or as extra rows in the same schema, and shows a reconciliation (actual + estimates = workbook).
- **Storage**: kept privately under `storage/app/private/portal-exports/`, versioned and checksummed. Downloads are audited.
- **Originals**: original files remain downloadable from each import.
- **Access**: clients cannot reach either the workbooks or the original files.

## V3: Executive overview, Detailed analysis, families, zero-value transactions

Client navigation: **Executive overview** · **Detailed analysis** · **Zero-value transactions** · **Active members**.
The only date shown to clients is "Consumption through …" (the published data-through date). Policy period, upload dates,
file names, import or replacement history, offline rules, claim references and the old "View only" note are not shown.
The server still refuses every consumption export.

- **Executive overview** (`/client/dashboard`): aggregate KPIs and charts for the whole published period. It takes no
  filters, charts ignore clicks (hover only) and it never lists individuals. Its "Explore in Detailed analysis" link is
  the only way into filtering.
- **Detailed analysis** (`/client/analysis`): filters (insurance months, dates, class, plan, medical service, provider;
  diagnosis under *Advanced*) apply to aggregates only. Records appear only after one employee is selected via the
  server-side search (name, membership number or staff number; partial; min. 2 characters; top 12 matches; nothing preloaded).
  A selected employee shows profile, KPIs, family cards, breakdowns and paid claims (15 per page).
- **Families**: built from the existing family linkage. Each line belongs to exactly one family, so combined totals
  never double count. Dependants whose principal cannot be identified are not guessed.
- **Zero-value transactions** (`/client/zero-value`): lines with a paid amount of 0. They are excluded from paid-
  transaction counts, claimant counts and averages, never change totals and are not labelled "rejected".
- **Paid transactions** = lines with a non-zero amount. **Members with claims** = distinct people with paid lines (not the
  insured population).

### Employee status (final rule)

Active, deleted, inactive and out-of-service employees are all searchable and included in every total. The status, deletion
date and status reasons are never sent to client pages or APIs (`FieldAccess::NEVER_CLIENT`), whatever the visibility
settings say. WAFA admins still see the status in Filament.

### Who sees employee-level data

All of these must hold, otherwise the APIs return 403 and the search box is not rendered:
1. Client → *Allow employee-level (identifiable) claim detail* is on (WAFA admin setting).
2. The user's role has member identity (`client_admin`, `analyst`). `viewer` gets aggregates only.
3. The identity fields are Visible and Searchable in *Data visibility & families*.

Person references are encrypted and bound to the client, so a reference from one client returns 404 for another.

### Field visibility (Admin → Client portal → Clients → *Data visibility & families*)

For each field, tick **Visible**, **Searchable**, **Filterable**, **In detail views** (and **In export** for the Active
Members workbook). A field that is not Visible is never searchable, filterable or shown in detail. Hidden fields are
removed on the server from search, sorting, filters, charts, records, tooltips and exports. Totals never change.
Defaults: gender, condition group, coverage, ICD code, claim status, emergency and chronic flags are hidden.

### Known data limitations

- The consumption file has no region column, so there is no region analytics.
- Analytics show insurance class and benefit plan as supplied. With a single class, the plan split is shown instead.
- Active Members shows an empty state until a members workbook is published. Members are never derived from claims.
- Offline estimates appear only after an approved rule is published, with the note "Consumption figures may include
  estimated claims not yet fully settled."

## Prepared workbooks (original + offline = final)

A consumption workbook prepared by WAFA can carry, beside the insurer's `AMOUNT PAID BY RISK CARRIER`, an offline
addition column (`زيادة ال10%`, `OFFLINE ADDITION`, …) and a final adjusted amount column (`الاجمالي`, `FINAL ADJUSTED AMOUNT`, …).
Headers are matched with Arabic letters preserved (alef forms unified).

- When a final column is mapped, every line stores `amount` = final (the only figure clients ever see),
  `amount_original` and `amount_offline` (admin only, in `FieldAccess::NEVER_CLIENT`).
- A line is invalid unless original + offline = final exactly (4 decimals), the final amount is present and the offline addition is not negative.
  An offline column without a final column blocks the import. Nothing is computed or redistributed: the amounts are the workbook's.
- Amounts are stored with 4 decimals (`decimal(16,4)`), so totals equal the workbook exactly; client figures are rounded to 2 decimals on display.
- The import review shows the original / offline / final totals; the admin adjusted workbook writes each into its own column.
- Clients see no offline wording, amounts or warnings; offline is part of each line, never an extra estimate line.
- `N/A` in yes/no columns means "not provided" (same as an empty cell).

## V4: canonical plans & regions, zero-value count, Offline engine

### Plans and regions (Admin → Client portal → Clients → *Catalog*; *Value mappings*)
- Each client has a **catalog**: canonical plans with an annual **individual** limit (Kazyon: A+ 150,000 · A 100,000 · B+ 60,000 · B 60,000 EGP),
  canonical regions with approved aliases (Kazyon: HQ, Assiut, Behaira, 10 Ramadan, New Giza, Old Giza, Sadat) and the Offline target service groups.
  Apply a preset once with `php artisan portal:catalog <client-slug> --preset=kazyon [--exception-pool=500000]` (aggregates only are printed).
- Raw values found in the files are listed under **Value mappings** with their line/member counts. Normalisation ignores case, spacing and
  punctuation but keeps `+`, so **A+ is never equated with A** (nor B+ with B). A value is auto-approved only when it is an explicit plan tier whose
  written limit (e.g. "( 150k )") agrees with the catalog, or an exact region name / approved alias. Anything else (e.g. a plan without an explicit tier,
  "HO") stays **Needs review**, unmapped, until an admin decides. Admin decisions are never overwritten.
- Canonical values are written to DERIVED columns (`plan_label`, `plan_code`, `region`, `region_source`); raw values and amounts are never changed.
  They are rebuilt after every publication, rollback, Offline publication, catalog edit and mapping decision.
- Region of a claim line: the exact membership number in the published Active Members list, with exactly one region; otherwise (option) its verified
  family's region when that family has exactly one. Everything else stays unlinked and the client sees the linked share ("The region is known for x %").
- Every staged import shows a **Mapping validation** table (rows mapped / unmapped per plan, region, service) before acceptance.
- Clients see **Plan** (canonical) and **Region**; the insurance class and the raw branch code are internal (`FieldAccess::NEVER_CLIENT`).

### Zero-value transactions
- The client page and its API were removed (`/client/zero-value` redirects to the dashboard). The Executive Dashboard shows a count only
  ("Recorded with no amount · not part of any total"). The lines stay in the database and never enter monetary totals.

### Offline engine (Admin → Offline adjustments) — future months only
1. Select the policy and insurance months, target service groups, optional extra filters, and a fixed total or a percentage
   (percentage of all actual consumption of the selected months).
2. **Refresh preview** shows who qualifies: members out of service by ONE verified deletion date on or before the end of the last selected month
   (inconsistent dates, unmapped plans, no target-service consumption and people at their limit are excluded and counted).
3. **Calculate**: monthly target = total × month actual ÷ actual of all selected months (cents, largest remainder); within a month, proportional to
   eligible line amounts, capped per person at plan limit − (policy-year actual + other published estimates); capped shares are redistributed to people
   with capacity; cents never exceed a cap. One estimate row per source line (`estimate_of_claim_id`). Any **unallocated** remainder blocks approval.
4. **Approve**, **Publish** (atomic). **Replaces**: publishing withdraws the named earlier adjustment in the same step; a second adjustment on the same months
   without it is refused. **Unpublish** reverses.
- Months published from a prepared workbook (with an original/offline split, e.g. Kazyon months 1–6) are refused: they already include their Offline addition.
- Clients see only the final totals: no note, flag, percentage or rule.
- **Adjusted workbook** (Insurance policies → *Months & workbook*): insurer columns unchanged, plus `OFFLINE ADDITION` and `FINAL ADJUSTED AMOUNT`
  when estimates exist; it reconciles to actual + estimates.

### Exception pool
- Set per policy (Insurance policies → edit → *Exception pool*). Reported on *Months & workbook*: members whose actual consumption exceeds their limit and the
  excess (preserved, **not attributed**). Separate from Offline: nothing is deducted or attributed automatically and no balance is shown until verified
  approvals are recorded (future accounting phase).

## V5: navigation, Employees & Families, historical members, Service Requests, Profile & Security

**Navigation.** Grouped sidebar (Insights · People · Services · Account), collapsible groups (remembered per browser),
off-canvas drawer below 1024 px (mirrored in Arabic), notification bell with unread count, avatar → My Profile & Security.

**Employees & Families** (`/client/employees`, needs `member_identity`): search by name, membership number or staff number
(historical employees included, status never shown). Family cards show the principal, every dependant, individual and family
totals, service and provider breakdowns. Paid claims load only when asked. Family total = sum of its members (tested).

**Principal names** (`App\Portal\PrincipalResolver`): explicit principal line in the consumption data → current Active
Members list (principal number) → older (superseded) Active Members snapshots → staff-number linkage (suffix base, a single
PRINCIPAL row). Never by name similarity. Unresolved families show a family reference (`XXXX-XXXX`).
Admin: **Client Portal → Member history** lists snapshots with provenance, an audited reference search and the coverage report
(principal sources, region linkage lines/amounts, raw plan texts not mapped to a tier).

**Regions.** `HO` is an owner-confirmed alias of `HQ` (config + `portal:catalog <client> --alias=region:HQ=HO`).
Linkage order: membership number (current list, single region) → staff number (current list) → membership/staff number in older
snapshots → verified family. Steps 2–3 never touch a line whose membership number is in the current list (ambiguous stays
unmapped). Each line is updated once; amounts never change. Lines whose person is in no members snapshot stay without region.

**Services.** Raw sub-categories are kept; client labels come from `portal.service_labels` (e.g. Ambulatory → "Outpatient
services (radiology, labs, physiotherapy & other)"). Ambulatory is not split further (no field supports it).

**Service Requests** (`/client/requests`): Member addition, Member deletion (never removes a member), Urgent (no guaranteed
turnaround or insurer decision), Death / Life / Disability claim (policy may differ; no automatic decision). Drafts are private
to their author; submission validates per type and per client settings (Admin → Clients → Service requests: enabled types,
documents required, document list, instructions). Reference `SR-YYYY-NNNNN`. Statuses: Draft, Submitted, Under review,
Additional information required, In progress, Sent to insurer, Completed, Rejected / not approved, Cancelled. "Completed" with
an insurer outcome requires an uploaded WAFA response file; a rejection requires a reason.
Admin: **Client Portal → Service requests** (tabs, filters, detail page with reply, request documents, status, assign,
internal note, response upload, single-file and ZIP download). Internal notes/files and staff names are never shown to clients.

**Documents.** Private disk (`storage/app/private/service-requests/<client>/…`), type + content checks (PDF/JPG/PNG/WEBP/DOCX/XLSX,
10 MB, 10 files; PDFs with JavaScript refused), signed 10-minute links that also require an authorised session, every download
audited. Retention: `php artisan portal:requests-retention --days=2555` (dry run) / `--apply`.

**Notifications.** In-portal (bell + `/client/notifications`) and Filament database notifications for WAFA. Emails use the
existing SMTP settings, contain only the reference, type and a link (no names, health data or attachments), are sent after the
transaction commits, are deduplicated for 120 s and never break the request when mail fails. Recipients and bilingual templates:
**Settings → Request notifications**.

**My Profile & Security** (`/client/account`): display name and language; password change (current password, 12+ chars with
upper/lower/number/symbol) signs out other sessions; email change needs the link sent to the new address. Users can never change
their role or client. Client Administrators invite Analysts/Viewers (72-hour setup link) and can deactivate non-admin users.

Known limits: ClamAV is optional (`shell_exec` is disabled on the shared host); quick repeated identical events within 120 s send
one notice; historical directory depends on superseded snapshots being retained.

## V5.1 — Coming soon, one place per report, estimated-addition notices, Plan B, source region

- **Service requests switch.** WAFA Admin → Client portal → **Request settings** → *Client access* →
  "Enable online service requests for clients". Off by default. While off, the Services page shows the six request
  cards as "Coming soon / قريبًا". Every request page, API, file link and POST is also refused on the server
  (`PortalRequestsLive` middleware plus checks in `RequestService`). Workflows, data and Admin tools stay in place.
  Switching it on needs no rebuild or redeploy, and each change is audited (`requests.enabled` / `requests.disabled`).
- **Navigation.** Each report lives in one section:
  - *Executive Dashboard*: KPIs, trend, insights and mix.
  - *Consumption Analysis*: insurance month, Plan, Region, medical service, provider and diagnosis.
  - *Employees & Families*: person and family search and consumption.
  - *Active Members*: a flat directory plus export. Its "View consumption" button hands the identifier to Employees &
    Families through sessionStorage, never in the URL.
- **Estimated-addition notices.** The APIs return only `estimated: true|false` for the selection (company, person or
  family). The approved EN/AR wording (`portal.est.*`) is shown once per section, only when the flag is true.
- **Owner-confirmed mappings:** `php artisan portal:catalog <client> --map="plan:B=<raw value>"`. The raw value is kept;
  derived columns are rebuilt; the change is audited.
- **Region from the line's own source value.** `portal_claims.source_region` holds the insurer file's region / branch
  column ("REFERENCE"), kept as written. New imports store it. For existing lines, run
  `php artisan portal:source-region <client> [--dry-run]`. It matches each line to its own stored row (batch + row
  number) and checks that row's membership number and insurer amount, skipping the whole batch on any mismatch. Region
  order: membership number → staff number → historical list → **line source value** → verified family. Unmapped values
  are never guessed.

## V5.2 — Insurance Analytics workspace, compact estimate line, Support Center, Policies & Benefits

**Navigation.** The sidebar holds one *Insurance Analytics* entry. Its page has two tabs, *Executive Overview*
(`/client/dashboard`) and *Detailed Analysis* (`/client/analysis`); the sidebar entry stays highlighted on both.
Sidebar order: Insurance Analytics · Employees & Families · Active Members · Service Requests · Support Center ·
Policies & Benefits · My Account. A module that is switched off shows a small *Coming soon* badge.

**Estimated consumption.** Wherever the selected totals include an approved estimated addition, a single line appears
under the total: "Includes estimated offline consumption." (AR: "يشمل الإجمالي استهلاكات أوفلاين تقديرية."). Its info
button opens a popover with the approved explanation. The popover works with mouse, keyboard (Enter/Space toggles it,
Escape closes it and returns focus) and tap. Executive, Detailed, employee and family totals share the same component
(`estNote()` in `resources/js/portal/core.js`). No amount is changed.

**Service Requests.** The engine is unchanged. Clients are offered five cards: member addition, member deletion, urgent
request, and *Life Insurance Claims* (death claim, disability claim). The generic *life insurance claim* type is still
defined (`offered => false` in `RequestTypes`), so its existing records, Admin screens and settings keep working.
To offer it again, set `offered` back to true. The death-claim icon is a neutral claim document with a check.

**Feature switches (Admin → Client portal → Feature switches, `/admin/portal-features`).** These are three independent
switches, all OFF by default:

| Switch | Stored key (`settings.portal_features`) | Off = |
|---|---|---|
| Enable Service Requests | `requests_enabled` (V5.1 key, unchanged) | cards visible, all request URLs/APIs/POSTs refused |
| Enable Support Center Tickets | `support_enabled` | preview page; every ticket URL/POST/download refused |
| Enable Client Policy & Benefits Content | `policies_enabled` | preview page (catalog plans + placeholders); documents refused |

Off is enforced on the server (`portal.feature:<name>` middleware, plus a re-check in the services). A switch takes
effect immediately, with no rebuild. Every change is audited (`<feature>.enabled|disabled`). Client users can never
reach the page.

**Support Center.** Client side (when switched on): open a ticket (category, priority if allowed, subject,
description, attachments), My tickets, a ticket page with a reference (`ST-YYYY-NNNNN`), status, message thread and
replies. Client admins with `support_all` see the whole organisation's tickets; other roles see only their own.
Admin side: *Client portal → Support tickets* lets you filter by client, category, priority, status and assignee;
reply, request information, add internal notes (never shown to clients), assign, change status, close/reopen, and
download attachments. Files are stored privately (`support-tickets/`) and every action is audited.
Categories, the status workflow and whether clients may choose a priority are configured under
*Support settings* (`/admin/support-settings`). Notifications reuse the request notification mail settings.

**Policies & Benefits.** The page always shows the client's plans: names and annual limits come from the plan catalog
(*Clients → Catalog*), highest limit first. Medical and Life sections are placeholders until WAFA publishes content
under *Client portal → Policies & benefits* and switches the content on. Per policy you can manage the insurer,
number, overview, coverage/covered risks, effective dates, which sections are visible, and publish/unpublish. Benefits
can be set per plan or as general entries (covered / excluded / limit), each published separately. Documents are
versioned: a new version replaces the current one and keeps the history. Nothing is shown to clients that WAFA has not
published; contract details are never invented.

**Release checks (Production).** All three switches OFF; 0 support tickets, 0 policies, 0 policy documents; financial
baseline and CMS digest unchanged.

**Release lesson (V5.2 fix1).** `portal:status` fails while any temporary QA login exists, and a release that fails
verification switches the client portal OFF. Remove QA logins *before* starting another Production release. Never edit a
saved baseline to get past a check: re-verify against an untouched earlier record instead
(`deploy/releases/2026-12-21-portal-v52-fix1-production-verify.run.sh`).

## Employees & Families — consumption details workspace

Presentation only: same API (`/client/api/person/claims`, 15 per page, same sort options and field access), same totals.

- Family-member cards show summaries only. **View consumption details** opens one workspace *below* the cards at full
  content width, with: Back to family, the member's name and relation, membership and staff numbers, total consumption
  (with the estimated-addition line where it applies), paid transaction count, sort and pagination.
- Desktop: fixed-width date/amount columns, wrapping service and provider text. **Details** expands a row to show
  all visible fields (diagnosis, plan, …). Fields hidden by the client's field access are never sent or shown.
- Under 760px each transaction is a stacked card (date + amount, service, provider, Details); no horizontal scrolling.
- Back to family (or leaving the employee) closes the workspace and returns focus to the member's card.
- Checked at 360 / 390 / 430 / 1440 px in English and Arabic (RTL) on synthetic data.

## Stage2 demo data
- Only on Stage2 (`PORTAL_DEMO_DATA=true`), run `php artisan db:seed --class=KazyonDemoSeeder --force`.
- It (re)creates the synthetic demo:
  - about 1,450 fictional employees plus dependents;
  - V2 demo totals: 6,974 published claim lines over Months 1–4, about EGP 3.6 million;
  - V2 demo: policy 25 Apr 2026–24 Apr 2027, Months 1–4 published (one import per month), family linkage on, and one offline request awaiting a rule;
  - public WHO ICD-10 codes and generic provider names.
- Never copy Stage2's database or demo records to Production.
