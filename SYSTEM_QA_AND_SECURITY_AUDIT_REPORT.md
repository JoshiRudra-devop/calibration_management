# Comprehensive QA & Application Security Audit Report

**Audit Date:** 2026-12-07  
**Auditor Role:** Senior QA Department Head & Application Security Lead  
**Workspaces Audited:**
- `/Applications/XAMPP/xamppfiles/htdocs/calibration(v3)` (Primary PHP/MySQL System)
- `/Applications/XAMPP/xamppfiles/htdocs/shreeji-react-app` (React/TypeScript/Supabase Migration)
- `/Users/rudrajoshi/Documents/Projects/pdf to reusable pdf generateore javascript code` (Standalone PDF Template Compiler & Editor)

---

## 1. Executive Summary & Overall Assessment

**Overall Assessment: High Risk — Not Production-Ready Without Immediate Remediation.**

Across the three interconnected codebases for the **Shreeji Instruments Calibration Management System**, this audit confirmed **30 findings** (4 Critical, 11 High, 10 Medium, 4 Low, 1 Informational/Test-Gap):
- **Critical security exposures**: production `.env` secrets committed and tracked in Git and deployed via plain FTP; Supabase RLS `USING (true)` policies granting `anon` full read/write/delete access plus client-controllable `admin` role on `signUp`; arbitrary HTTP `Host` header switching `SHREEJI_DEBUG`, DB credentials, `APP_URL`, and CORS origin; and arbitrary JavaScript execution via `new Function()` on fetched `.php` files.
- **High-severity functional & integrity breakages**: broken `deleteCertificate` button across Dashboard, Due Near, and Instrument Reports; parse-time `SyntaxError` (`let pdfSaved = false`) silently disabling `cube_mould.php` and `isi_cube.php`; 100% broken Contact Us form due to missing CSRF token; premature `certificate_counter` increments leaking sequence numbers before validation/upload/insert.
- **Conflicting & overridden logic**: contradictory overdue date checks across 5+ views; master instrument alias collisions overwriting edits in `master_instruments_manager.php`; shadowed global JS functions (`shareCombinedPDF`, `addQRCodeToPDF`, `applyLetterhead`, `calcNextDate`, `Loader`).
- **Zero automated test coverage** across all three repositories and **64 ESLint errors** in `shreeji-react-app`.

### System Architecture & Inventory
- **Primary PHP App (`calibration(v3)`)**: PHP 8.5 / MySQL (PDO) / Apache (`.htaccess`) / Vanilla JS + `jsPDF` + `pdf-lib` + Cloudinary PDF storage, deployed via `.github/workflows/deploy.yml` (FTP).
  - Entry points: `index.php`, `login.php`, `dashboard.php`, `create_certificate.php`, `companies.php`, `due_near.php`, `instrument_reports.php`, `master_instruments_manager.php`, `settings.php`, `change_credentials.php`, `admin.php`, `verify.php`, `contact.php`, `add_instrument.php`, 25 templates in `certificates/*.php`, and JSON APIs in `api/*.php`.
  - Roles: `admin`, `operator`, and unauthenticated public (`verify.php`, `api/verify_certificate.php`).
- **React/Supabase App (`shreeji-react-app`)**: React 19 / TypeScript / Vite 8 / Supabase Auth + PostgreSQL + Storage (`src/`), bundling static `public/certificates/*.php` scripts and `src/components/pdf-generator`.
- **PDF Template Compiler (`pdf to reusable pdf generateore javascript code`)**: React / Vite 8 / `jsPDF` / CDN-loaded `pdf.js`, `mammoth`, and `tesseract.js`.

### Checks Executed
| Check | Scope | Outcome |
| --- | --- | --- |
| `/Applications/XAMPP/xamppfiles/bin/php -l` | All root, `api/`, `includes/`, `certificates/` PHP files in `calibration(v3)` | Passed (`All PHP files syntax OK`) |
| `npx tsc -b --noEmit` | `shreeji-react-app` | Passed (`0` errors) |
| `npm run lint` (ESLint) | `shreeji-react-app` | **Failed** (`64` errors, `0` warnings) |
| `npm run lint` (Oxlint) | `pdf to reusable pdf generateore javascript code` | Passed with `27` warnings (`0` errors) |
| Non-destructive PHP CLI check | `calibration(v3)/includes/config.php` & date logic | Confirmed `SHREEJI_DEBUG=true` on CLI/local, `isOverdue_today=true` vs `verify_today=false` |

### Scope & Coverage Limitations
- **Live DB / Network Services**: Local MySQL/Apache and live Supabase/Cloudinary instances were not actively queried or mutated; DB/RLS/runtime findings are derived from static code/schema inspection and safe PHP CLI checks.
- **Dependency CVEs (`npm audit`)**: Offline sandbox prevented querying the npm advisory registry; `package-lock.json` dependency CVEs remain unverified (`Needs verification`).
- **Template Granularity**: Deep line-by-line review covered `autolevel.php`, `ctm.php`, `cube_mould.php`, `isi_cube.php`, `sieves.php`, `general.php`, plus automated scans across all 25 `certificates/*.php` files; individual PDF coordinate layouts in the remaining 19 templates were not audited line-by-line.
- **Excluded Folders**: `calibration(v3)/layout-clone` (only `package.json` inspected), `calibration(v3)/ignore`, and `calibration(v3)/scratch`.

### Confirmed Findings Summary
| Severity | Confirmed Count |
| --- | --- |
| **Critical** | 4 |
| **High** | 11 |
| **Medium** | 10 |
| **Low** | 4 |
| **Informational** | 1 |
| **Total** | **30** |

### Most Urgent Actions
1. **Rotate & Purge `.env` Secrets**: Rotate MySQL, Cloudinary, and FTP credentials; untrack and purge `.env` from Git history; add `exclude:` rules and FTPS to `.github/workflows/deploy.yml`.
2. **Harden Supabase RLS & Signup Trigger**: Drop legacy `USING (true)` policies in `shreeji-react-app`, hardcode `'operator'` in `handle_new_user()`, and block self-updates to `profiles.role`.
3. **Fix `Host` Header & Proxy IP Spoofing**: Remove `HTTP_HOST` substring detection for `$_isLocal` and `APP_URL`, stop trusting unverified `CF-Connecting-IP` / `X-Forwarded-For`, and switch login/verify rate limiters to persistent file-based `rateLimitCheck()`.
4. **Restore Broken Core Workflows**: Add `verifyCsrf()` to `settings.php` and `add_instrument.php` (plus admin role checks), add CSRF token to `contact.php`, move `deleteCertificate` to `app.js`, and remove duplicate `let pdfSaved = false;` in `cube_mould.php` and `isi_cube.php`.

---

## 2. Master Findings Table

| ID | Title | Area | Severity | Confidence | Affected Component | Status |
| --- | --- | --- | --- | --- | --- | --- |
| SEC-01 | `.env` with live secrets tracked in Git & deployed via unencrypted FTP | Security | Critical | High | `calibration(v3)/.env`, `.gitignore`, `.github/workflows/deploy.yml` | Confirmed |
| SEC-02 | Supabase RLS `USING (true)` grants `anon` full DB access & `signUp` allows self-assigning `admin` | Security | Critical | High | `shreeji-react-app/migrations/supabase_schema.sql`, `secure_auth_policies.sql` | Confirmed |
| SEC-03 | `Host` header controls `SHREEJI_DEBUG`, DB credentials, `APP_URL`, and `Access-Control-Allow-Origin` | Security | Critical | High | `calibration(v3)/includes/config.php` | Confirmed |
| SEC-04 | Arbitrary JS execution via `new Function` on fetched PHP templates | Security | Critical | High | `shreeji-react-app/src/utils/pdfGenerator.ts` | Confirmed |
| SEC-05 | Missing CSRF verification on password change, template image overwrite, and instrument creation | Security | High | High | `calibration(v3)/settings.php`, `add_instrument.php` | Confirmed |
| SEC-06 | Path restriction weakness, SSRF to internal host, and disabled TLS verification in `proxy_pdf.php` & `cloudinary.php` | Security | High | High | `calibration(v3)/api/proxy_pdf.php`, `includes/cloudinary.php` | Confirmed |
| SEC-07 | Login & verification rate limiters bypassable via session reset and spoofed `X-Forwarded-For` / `CF-Connecting-IP` | Security | High | High | `calibration(v3)/api/auth.php`, `api/verify_certificate.php`, `includes/config.php` | Confirmed |
| SEC-08 | Public QR verification GET endpoint bypasses CAPTCHA & rate limiting | Security | High | High | `calibration(v3)/verify.php` | Confirmed |
| SEC-09 | Unauthenticated access to `create_certificate.php` and `Settings.tsx` ignores `currentPassword` | Security | High | High | `calibration(v3)/create_certificate.php`, `shreeji-react-app/src/pages/Settings.tsx` | Confirmed |
| SEC-10 | Over-privileged `operator` access to stamp/signature replacement, master standards, and instrument types | Security | High | High | `calibration(v3)/settings.php`, `master_instruments_manager.php`, `add_instrument.php` | Confirmed |
| SEC-11 | `ProtectedRoute` fails open on profile lookup errors and `Home.tsx` allows PostgREST filter injection | Security | High | High | `shreeji-react-app/src/App.tsx`, `src/pages/Home.tsx` | Confirmed |
| FUN-01 | `deleteCertificate()` undefined on Dashboard, Due Near, and Instrument Reports | Functional | High | High | `calibration(v3)/dashboard.php`, `due_near.php`, `instrument_reports.php`, `assets/js/general-v3.js` | Confirmed |
| FUN-02 | Duplicate `let pdfSaved = false` causes parse-time `SyntaxError`, breaking `cube_mould.php` & `isi_cube.php` | Functional / Conflict | High | High | `calibration(v3)/certificates/cube_mould.php`, `isi_cube.php`, `assets/js/general-v3.js` | Confirmed |
| FUN-03 | `contact.php` omits CSRF token, breaking 100% of Contact Us submissions | Functional | High | High | `calibration(v3)/contact.php`, `api/contact.php` | Confirmed |
| FUN-04 | `certificate_counter` increments before validation/upload/insert, leaking sequence numbers | Data Integrity | High | High | `calibration(v3)/api/save_certificates.php` | Confirmed |
| CNF-01 | Conflicting overdue date calculations across Dashboard/Home/Reports vs SQL/Due Near/Verify | Conflicting Logic | Medium | High | `calibration(v3)/dashboard.php`, `index.php`, `instrument_reports.php`, `due_near.php`, `verify.php`, `shreeji-react-app/src/pages/Verify.tsx` | Confirmed |
| CNF-02 | Master instrument alias collisions overwrite edits in `master_instruments_manager.php` | Conflicting Logic | Medium | High | `calibration(v3)/master_instruments_manager.php`, `includes/master_instruments.php` | Confirmed |
| CNF-03 | Shadowed/duplicated JS functions (`shareCombinedPDF`, `addQRCodeToPDF`, `applyLetterhead`, `calcNextDate`, `Loader`) | Conflicting Logic | Medium | High | `calibration(v3)/dashboard.php`, `assets/js/app.js`, `assets/js/general-v3.js` | Confirmed |
| FUN-05 | `ctm_readings` table never populated by PHP frontend; CTM PDF duplicates single input across 4 columns | Data Integrity | Medium | High | `calibration(v3)/assets/js/general-v3.js`, `certificates/ctm.php`, `api/save_certificates.php` | Confirmed |
| FUN-06 | `save_certificates.php` silently swallows Cloudinary upload errors and skips `cert_number` on update | Data Integrity | Medium | High | `calibration(v3)/api/save_certificates.php` | Confirmed |
| FUN-07 | `rollback_version` can overwrite a different certificate if `cert_number` was reused after deletion | Data Integrity | Medium | High | `calibration(v3)/api/admin.php` | Confirmed |
| FUN-08 | Missing `certificates/full_lab.php`, missing `certificate_loader.php` in 17 templates, unclosed `<form>` in cube templates | Functional | Medium | High | `calibration(v3)/instrument_reports.php`, `certificates/*.php` | Confirmed |
| FUN-09 | `reset-db.php` CLI guard conflicts with `$_SERVER['REQUEST_METHOD']` check and drops incomplete table list | Functional | Low | High | `calibration(v3)/reset-db.php` | Confirmed |
| FUN-10 | `shreeji-react-app` `DueNear` and `Companies` use hardcoded mock data; non-atomic client counter | Functional | Medium | High | `shreeji-react-app/src/pages/DueNear.tsx`, `Companies.tsx`, `CreateCertificate.tsx` | Confirmed |
| FUN-11 | `generator.js` sticker size mismatch (`40x30` vs `60x30`), unescaped PHP strings, and negative table margins | Functional | Low | High | `pdf to reusable pdf generateore javascript code/src/lib/generator.js` | Confirmed |
| SEC-12 | Weak session lifecycle (1-year cookie, no idle timeout, no invalidation on password reset) & `Toast.show` XSS sink | Security | Medium | High | `calibration(v3)/includes/config.php`, `assets/js/app.js`, `settings.php` | Confirmed |
| SEC-13 | `api/auth.php` GET logout without CSRF & raw exception message disclosure | Security | Low | High | `calibration(v3)/api/auth.php`, `settings.php`, `api/delete_certificate.php`, `api/admin.php`, `api/save_certificates.php` | Confirmed |
| PERF-01 | Unbounded memory load in `backup_export`, `get_filtered_certificates.php`, and sequential browser PDF merge | Performance | Medium | High | `calibration(v3)/api/admin.php`, `api/get_filtered_certificates.php`, `dashboard.php` | Confirmed |
| PERF-02 | Temp-dir schema lock file & external CDN dependencies without SRI on core JS libs | Performance / Reliability | Low | High | `calibration(v3)/includes/schema.php`, `includes/header.php`, `pdf to reusable.../parser.js` | Confirmed |
| QA-01 | Complete absence of automated tests (0 tests) & 64 ESLint errors in React app | Testing / Readiness | High | High | All 3 repositories | Confirmed |

---

## 3. Conflicting, Duplicated, Shadowed, and Overridden Logic

### [CNF-01] Conflicting "Overdue" vs "Valid / Due Today" Date Logic
- **Severity**: Medium | **Status**: Confirmed
- **Locations**:
  - `calibration(v3)/dashboard.php:19` (`next_due_date < CURDATE()`) vs `dashboard.php:394` (`strtotime($cert['next_due_date']) < time()`)
  - `calibration(v3)/index.php:77` & `calibration(v3)/instrument_reports.php:120` (`strtotime($cert['next_due_date']) < time()`)
  - `calibration(v3)/due_near.php:124-133` (`strtotime($cert['next_due_date']) - strtotime(date('Y-m-d'))`)
  - `calibration(v3)/verify.php:50` & `calibration(v3)/api/verify_certificate.php:88` (`$cert['next_due_date'] < date('Y-m-d')`)
  - `shreeji-react-app/src/pages/Verify.tsx:87` (`new Date(data.next_due_date) < new Date()`)
- **Intended Behavior *(Assumption)***: A certificate whose `next_due_date` is today is "Due Today" (still valid on that calendar day) and becomes "Overdue / Expired" starting tomorrow (`next_due_date < today`).
- **Actual Behavior**: `strtotime('YYYY-MM-DD')` evaluates to `00:00:00` of that date while `time()` includes current time of day. On the due date itself, `dashboard.php` alert banners say **0 Overdue / Due This Week**, `due_near.php` shows **DUE TODAY**, `verify.php` shows **Valid**, while the table rows in `dashboard.php`, `index.php`, and `instrument_reports.php` (plus React `Verify.tsx`) mark the exact same certificate **OVERDUE / Expired**.
- **Recommended Fix**: Standardize on a single helper `isCertificateOverdue(string $nextDueDate): bool` comparing `Y-m-d` strings (`$nextDueDate < date('Y-m-d')`), and update React `Verify.tsx` to compare `YYYY-MM-DD` strings in local time.
- **Verification**: Unit test with `next_due_date = date('Y-m-d')` asserting `isOverdue === false` across all views and APIs.

### [CNF-02] Master Instrument Alias Collisions Overwrite Edits
- **Severity**: Medium | **Status**: Confirmed
- **Locations**:
  - `calibration(v3)/includes/master_instruments.php:69-79, 153-166`
  - `calibration(v3)/master_instruments_manager.php:27-61`
- **Intended Behavior**: Updating a master instrument updates all certificates referencing that instrument or its aliases.
- **Actual Behavior**: `getMasterInstruments()` injects alias keys (`vernier_caliper`, `digital_caliper`, `caliper`, `vernier` -> `digital_vernier_caliper`) into the returned map, and `initMasterInstrumentsTable()` seeds both `standard_thermometer` and `digital_thermo`. `master_instruments_manager.php` renders an editable card for **every key** in `$masters`. On `POST`, updating `digital_vernier_caliper` updates all 4 slugs in `$caliperSlugs`, then subsequent loop iterations for `vernier_caliper`, `digital_caliper`, and `caliper` execute with their unedited values—**overwriting** the user's changes. `vernier` is omitted from `$caliperSlugs`, and `standard_thermometer` / `digital_thermo` are never synced on update.
- **Recommended Fix**: Query canonical rows directly in `master_instruments_manager.php` without alias expansion, remove the duplicate `digital_thermo` DB row (or sync it), and perform alias resolution strictly on read.
- **Verification**: POST an update to `digital_vernier_caliper` and verify DB values persist after full-form submission.

### [CNF-03] Shadowed & Conflicting Global JS Functions
- **Severity**: Medium | **Status**: Confirmed
- **Locations & Conflicts**:
  1. **Duplicate `shareCombinedPDF()`**: `calibration(v3)/dashboard.php:862-892` is silently overridden by a second `shareCombinedPDF()` at `dashboard.php:1000-1030`.
  2. **Overridden `addQRCodeToPDF()`**: `assets/js/app.js:149` draws QR at `y=233`; `assets/js/general-v3.js:36` overrides it to `y=238`; then `footer.php:72` loads `app.js` *after* `general-v3.js`, re-overriding `window.addQRCodeToPDF` back to `y=233`; meanwhile `dashboard.php:681` draws QR at `y=236`.
  3. **Conflicting Letterhead Coordinates**: `app.js:396-399`, `general-v3.js:18-21`, and `dashboard.php:690-723` use 3 different positions for `footer`, `stamp`, and `sign`. `dashboard.php:662` whites out signature at `y=231..245`, failing to erase the lower edge (`245..249`) of `general-v3.js`'s signature (`y=241, h=8`).
  4. **Duplicate Date Initializers**: `general-v3.js:416-429` runs first using local time; `app.js:406-413` runs second in `footer.php` and calls `calcNextDate()` (`app.js:245-253`), which uses `d.toISOString().split('T')[0]` (UTC offset shift bug in IST `+05:30`) and can race with `prefillForm()` on edit.
  5. **Broken Callback & Double Loader Overlay**: `general-v3.js:1168` passes a callback to `showLoaderSuccess(msg, cb)`, but `general-v3.js:483` only accepts `(message)` and ignores the callback; `general-v3.js:1110-1118` opens both `#loaderOverlay` (`Loader.success`) and `#customLoaderOverlay` (`showLoaderSuccess`).
- **Recommended Fix**: Remove duplicate definitions, unify QR/letterhead/date/Loader utilities in `app.js`, and execute callbacks in `showLoaderSuccess`.

### [FUN-02] Duplicate `let pdfSaved = false;` Kills `cube_mould.php` & `isi_cube.php`
- **Severity**: High | **Status**: Confirmed
- **Locations**: `calibration(v3)/assets/js/general-v3.js:326`, `calibration(v3)/certificates/cube_mould.php:64`, `calibration(v3)/certificates/isi_cube.php:63`
- **Root Cause & Evidence**: `general-v3.js` declares global `let pdfSaved = false;`. Both `cube_mould.php` and `isi_cube.php` load `general-v3.js` and then redeclare `let pdfSaved = false;` in their inline `<script>` block. In ES6+, redeclaring a global `let` throws a parse-time `SyntaxError: Identifier 'pdfSaved' has already been declared`, aborting the entire `<script>` block (as explicitly noted in `ctm.php:240-242`). `getFormDetails()`, `addCertificateDetails()`, `generateSerialInputs()`, and `generateInfoSticker()` never register, and `general-v3.js` falls back to `drawFallbackCertificateContent()`.
- **Recommended Fix**: Remove `let pdfSaved = false;` from `cube_mould.php` and `isi_cube.php`.

### Additional Duplicated / Divergent Rules
- **Password & User Creation Rules**: PHP `admin.php` & `settings.php` require `>= 8 chars + 1 digit`; React `Settings.tsx:143` requires `>= 8 chars` (no digit), while duplicated `handleCreateUser` in `Settings.tsx:90` and `Dashboard.tsx:224` requires only `>= 6 chars`.
- **Checkbox/Radio Serialization Mismatch**: `general-v3.js` `collectCertFormData()` (`lines 755-770`) captures `.checked` using `id || name`, whereas the save handler (`lines 1040-1045`) captures `.value` (`'on'`) using `id` only, and `prefillForm()` (`line 877`) does not restore `.checked`.

---

## 4. Security Vulnerabilities & Threat Scenarios

### [SEC-01] Live `.env` Secrets Tracked in Git & Deployed via Unencrypted FTP
- **Severity**: Critical | **CWE-798, CWE-312, CWE-319** | **Status**: Confirmed
- **Locations**: `calibration(v3)/.gitignore:1-2`, `calibration(v3)/.github/workflows/deploy.yml:18-26`, git commit `53135fe`
- **Root Cause & Evidence**: `git ls-files` confirms `.env` (containing DB and Cloudinary credentials) plus `reset-db.php`, `setup.php`, `database.sql`, `scratch/*`, `.claude/settings.local.json`, and 80+ MB of PDFs are tracked in Git and deployed on every push to `main` via `SamKirkland/FTP-Deploy-Action@v4.3.5` over plain FTP without an `exclude:` filter.
- **Impact**: Repo access or FTP traffic interception compromises DB, Cloudinary API, and FTP credentials.
- **Recommended Fix**: Rotate all DB, Cloudinary, and FTP secrets; run `git rm --cached .env` and rewrite Git history (`git filter-repo`); switch `deploy.yml` to FTPS and exclude `.env`, `scratch/**`, `reset-db.php`, `setup.php`, `database.sql`, `.claude/**`, `layout-clone/**`, and sample PDFs.

### [SEC-02] Supabase RLS `USING (true)` Grants `anon` Full DB Access & `signUp` Allows `admin` Self-Assignment
- **Severity**: Critical | **CWE-284, CWE-269, CWE-862** | **Status**: Confirmed
- **Locations**: `shreeji-react-app/migrations/supabase_schema.sql:20-33, 214-234`, `shreeji-react-app/migrations/secure_auth_policies.sql:18-55`
- **Root Cause & Evidence**:
  1. `supabase_schema.sql` grants `FOR ALL USING (true) WITH CHECK (true)` without `TO authenticated` on `certificates`, `parties`, `certificate_counter`, `ctm_readings`, `cube_serials`, and `FOR SELECT USING (true)` on `profiles`.
  2. `secure_auth_policies.sql` adds policies with new names without dropping the permissive `supabase_schema.sql` policies; permissive RLS policies are OR'd in PostgreSQL, so `anon` retains full write/delete privileges.
  3. `secure_auth_policies.sql:23-24` permits users to update their own `profiles` row without protecting `role` or `active`.
  4. `handle_new_user()` (`supabase_schema.sql:28`) reads `role` from client-controlled `new.raw_user_meta_data->>'role'`.
- **Impact**: Any unauthenticated caller with the public `VITE_SUPABASE_ANON_KEY` can read/tamper/wipe all tables or register/escalate themselves to `admin`.
- **Recommended Fix**: Drop all legacy `USING (true)` policies; restrict write policies to active authenticated users; hardcode `'operator'` in `handle_new_user()`; add a `BEFORE UPDATE` trigger blocking non-admin edits to `profiles.role` / `profiles.active`; move user creation to a `service_role` Edge Function; expose public verification only via a restricted `SECURITY DEFINER` RPC.

### [SEC-03] HTTP `Host` Header Controls `SHREEJI_DEBUG`, DB Credentials, `APP_URL`, and CORS
- **Severity**: Critical | **CWE-640, CWE-20, CWE-942** | **Status**: Confirmed
- **Location**: `calibration(v3)/includes/config.php:16-32, 80-84`
- **Root Cause & Evidence**: `$_isLocal` triggers whenever `str_contains($_httpHost, 'localhost') || str_contains($_httpHost, '127.0.0.1')`, and `APP_URL` directly interpolates `$_SERVER['HTTP_HOST']`. A crafted `Host: localhost.attacker.com` header enables `SHREEJI_DEBUG = true`, overrides `DB_HOST`/`DB_USER`/`DB_PASS` to local XAMPP defaults (`127.0.0.1`/`root`/empty), and injects attacker domains into `Access-Control-Allow-Origin` and `Location:` redirects.
- **Recommended Fix**: Configure `APP_URL` and `SHREEJI_DEBUG` explicitly via `.env` (or strict allowlist of `SERVER_NAME`/`HTTP_HOST`), and never infer debug mode or DB credentials from `HTTP_HOST`.

### [SEC-04] Arbitrary JavaScript Execution via `new Function()` on Fetched Templates
- **Severity**: Critical | **CWE-95, CWE-79** | **Status**: Confirmed
- **Location**: `shreeji-react-app/src/utils/pdfGenerator.ts:69-115`
- **Root Cause & Evidence**: `loadTemplateDrawingCode()` fetches `/certificates/${slug}.php`, extracts `<script>` blocks, strips `<?php ... ?>` tags, and executes the string via `new Function(combinedScript)()`.
- **Recommended Fix**: Replace runtime script evaluation of `.php` files with static TypeScript/JSON template renderers.

### [SEC-05] Missing CSRF Protection on Password Change, Template Image Uploads, and Instrument Types
- **Severity**: High | **CWE-352** | **Status**: Confirmed
- **Locations**: `calibration(v3)/settings.php:15-87, 236-278`, `calibration(v3)/add_instrument.php:13-58`
- **Root Cause & Evidence**: POST handlers in `settings.php` (`change_password`, `upload_images`) and `add_instrument.php` do not call `verifyCsrf()` and omit `csrf_token` form fields.
- **Recommended Fix**: Add `csrfToken()` hidden fields and `verifyCsrf()` to all POST handlers in `settings.php` and `add_instrument.php`.

### [SEC-06] `proxy_pdf.php` Local File Read in `uploads/`, SSRF, Open Redirect & Disabled TLS Verification
- **Severity**: High | **CWE-22, CWE-918, CWE-295, CWE-601** | **Status**: Confirmed
- **Locations**: `calibration(v3)/api/proxy_pdf.php:20-100`, `calibration(v3)/includes/cloudinary.php:76-121`
- **Root Cause & Evidence**:
  - `proxy_pdf.php:20-28` serves any path starting with `uploads/` without `realpath()` containment or `.pdf` magic-byte checks, relying solely on Apache `.htaccess` `mod_rewrite` rules.
  - `proxy_pdf.php:40-52, 97` permits requests to `APP_URL` host (`localhost`) and redirects browsers via `header("Location: " . $url)` when non-PDF content is returned.
  - `proxy_pdf.php:67-80` and `includes/cloudinary.php:76-120` disable TLS peer/host verification (`verify_peer => false`, `CURLOPT_SSL_VERIFYPEER => false`).
- **Recommended Fix**: Enforce `realpath()` inside `uploads/` + `.pdf` extension + `%PDF` magic bytes; restrict remote proxy URLs strictly to `https://res.cloudinary.com/<cloud_name>/`; remove the `Location:` redirect fallback; enable TLS verification.

### [SEC-07] Session-Based Rate Limiters & Unconditional `CF-Connecting-IP` / `X-Forwarded-For` Trust
- **Severity**: High | **CWE-307, CWE-290, CWE-778** | **Status**: Confirmed
- **Locations**: `calibration(v3)/api/auth.php:79-98`, `calibration(v3)/api/verify_certificate.php:20-29`, `calibration(v3)/includes/config.php:223-245`
- **Root Cause & Evidence**: `api/auth.php` and `api/verify_certificate.php` store rate-limit counters in `$_SESSION`; dropping the `PHPSESSID` cookie resets the counter to `0` on every request, enabling unlimited brute-force attempts. Additionally, `getClientIp()` trusts client-supplied `CF-Connecting-IP` and `X-Forwarded-For` headers from any source, allowing IP spoofing in `audit_logs` and rate limiters.
- **Recommended Fix**: Use file/DB-backed `rateLimitCheck()` keyed by `REMOTE_ADDR` + target phone in `api/auth.php` and `api/verify_certificate.php`; trust proxy headers only when `REMOTE_ADDR` matches a configured trusted proxy list.

### [SEC-08] Public QR Verification `GET` Lookup Bypasses CAPTCHA & Rate Limiting
- **Severity**: High | **CWE-804, CWE-200** | **Status**: Confirmed
- **Location**: `calibration(v3)/verify.php:31-57`
- **Root Cause & Evidence**: `GET /verify.php?cert=...` performs an unauthenticated DB query with no CAPTCHA and no rate limit, enabling automated enumeration of all certificates, client names, site locations, and Cloudinary `pdf_url`s.
- **Recommended Fix**: Apply `rateLimitCheck()` to `GET ?cert=` lookups and sign QR URLs with an HMAC (`?cert=...&sig=...`), requiring CAPTCHA for un-signed manual lookups.

### [SEC-09] Unauthenticated `create_certificate.php` & Unverified `currentPassword` in `Settings.tsx`
- **Severity**: High | **CWE-306, CWE-620** | **Status**: Confirmed
- **Locations**: `calibration(v3)/create_certificate.php:1-14`, `shreeji-react-app/src/pages/Settings.tsx:138-160`
- **Root Cause & Evidence**: `create_certificate.php` lacks `requireLogin()`, exposing the certificate builder UI and `SHREEJI_CONFIG` (`cloudName`, `cloudinaryPreset`, `csrfToken`) to unauthenticated users. In React `Settings.tsx`, `handleChangePassword` collects `currentPassword` in the UI but calls `supabase.auth.updateUser({ password: newPassword })` without verifying `currentPassword`.
- **Recommended Fix**: Add `requireLogin();` to `create_certificate.php`; re-authenticate with `signInWithPassword` before `updateUser` in `Settings.tsx`.

### [SEC-10] Over-Privileged `operator` Access to Stamp/Signature Assets, Master Standards & Instrument Types
- **Severity**: High | **CWE-862, CWE-269** | **Status**: Confirmed
- **Locations**: `calibration(v3)/settings.php:4, 51-77`, `master_instruments_manager.php:5`, `add_instrument.php:3`
- **Root Cause & Evidence**: All three pages enforce only `requireLogin()`, permitting any `operator` to overwrite `assets/images/stamp.jpeg` and `sign.jpeg`, edit traceability master instruments, and register instrument types. `settings.php:60` also validates uploads only via `mime_content_type()` with no `getimagesize()` or file-size limit.
- **Recommended Fix**: Gate template image uploads, `master_instruments_manager.php`, and `add_instrument.php` with `requireRole('admin')`, and validate uploaded images via `getimagesize()` and size limits.

### [SEC-11] React `ProtectedRoute` Fails Open on Error & `Home.tsx` PostgREST Filter Injection
- **Severity**: High | **CWE-636, CWE-943** | **Status**: Confirmed
- **Locations**: `shreeji-react-app/src/App.tsx:36-45`, `shreeji-react-app/src/pages/Home.tsx:90`
- **Root Cause & Evidence**: `ProtectedRoute` defaults to `active = true, role = 'operator'` if the `profiles` query errors or returns `null`. `Home.tsx` interpolates raw `searchTerm` into `.or(\`cert_number.ilike.%${searchTerm}%,party_name.ilike.%${searchTerm}%\`)`, allowing PostgREST filter syntax injection.
- **Recommended Fix**: Fail closed (`active = false`) on profile lookup errors; strip/escape PostgREST special characters or query via parameterized RPC.

### [SEC-12] Weak Session Lifecycle & `Toast.show()` DOM XSS Sink
- **Severity**: Medium | **CWE-613, CWE-79** | **Status**: Confirmed
- **Locations**: `calibration(v3)/includes/config.php:91-104`, `calibration(v3)/assets/js/app.js:88`
- **Root Cause & Evidence**: Session cookies last 1 year (`31536000`s) with idle timeout removed; password changes/resets do not invalidate existing sessions or rotate session IDs; `Toast.show()` uses `innerHTML` with unescaped `message`.
- **Recommended Fix**: Set a bounded session lifetime/idle timeout, regenerate session IDs and increment a `session_version` column on password changes/disables, and use `textContent` in `Toast.show()`.

### [SEC-13] GET Logout Without CSRF & Exception Message Disclosure
- **Severity**: Low | **CWE-352, CWE-209** | **Status**: Confirmed
- **Locations**: `calibration(v3)/api/auth.php:27-51`, `settings.php:135`, `api/admin.php:390`, `api/save_certificates.php:380`, `api/delete_certificate.php:73`
- **Root Cause & Evidence**: Logout works via unauthenticated-CSRF `GET` link; `api/admin.php:390` and `api/save_certificates.php:380` return raw `$e->getMessage()` regardless of `SHREEJI_DEBUG`.
- **Recommended Fix**: Require `POST` + CSRF for logout; log internal exceptions and return generic error messages in production.

---

## 5. Functional Bugs & Data-Integrity Problems

### [FUN-01] `deleteCertificate()` Undefined on Dashboard, Due Near, and Instrument Reports
- **Severity**: High | **Status**: Confirmed
- **Locations**: `calibration(v3)/dashboard.php:417`, `due_near.php:164`, `instrument_reports.php:149`, `assets/js/general-v3.js:1144-1197`
- **Root Cause & Evidence**: Delete buttons on all three pages invoke `deleteCertificate(...)`, which is only defined in `general-v3.js` (loaded only in `certificates/*.php`). Clicking Delete throws `ReferenceError: deleteCertificate is not defined`.
- **Recommended Fix**: Move `deleteCertificate` into `assets/js/app.js` and fix its success callback.

### [FUN-03] Contact Us Form 100% Broken (Missing CSRF Token)
- **Severity**: High | **Status**: Confirmed
- **Locations**: `calibration(v3)/contact.php:141-145`, `api/contact.php:62`
- **Root Cause & Evidence**: `api/contact.php` requires `verifyCsrf()`, while `contact.php` omits `X-CSRF-Token` and `csrf_token`, causing every submission to fail with HTTP `403`.
- **Recommended Fix**: Include `X-CSRF-Token` header and `csrf_token` field from `SHREEJI_CONFIG.csrfToken` in `contact.php`.

### [FUN-04] `certificate_counter` Leaks Sequence Numbers Before Validation, Upload & Insert
- **Severity**: High | **Status**: Confirmed
- **Location**: `calibration(v3)/api/save_certificates.php:46, 77-117, 202-247, 295-325`
- **Root Cause & Evidence**: `certificate_counter` increments and commits in its own transaction before checking custom `cert_number` overrides, PDF upload validation (`422`), or `certificates` insert (`409`/`500`), permanently wasting sequence numbers on failures or custom numbers. Additionally, date validation uses `!strtotime($dateVal)`, accepting invalid calendar dates like `2026-02-31`.
- **Recommended Fix**: Validate dates strictly with `DateTime::createFromFormat('Y-m-d', ...)` and validate PDFs before touching `certificate_counter`; increment `certificate_counter` inside the main insert transaction only when auto-generating `cert_number`.

### [FUN-05] `ctm_readings` Table Never Populated by PHP Frontend; CTM PDF Duplicates One Input
- **Severity**: Medium | **Status**: Confirmed
- **Locations**: `calibration(v3)/assets/js/general-v3.js:1051-1080`, `certificates/ctm.php:471-563`, `api/save_certificates.php:332-350`
- **Root Cause & Evidence**: `general-v3.js` never constructs `payload.ctm_readings`, leaving `ctm_readings` empty in MySQL; `ctm.php` renders `details.inputs1000[i]` into all 4 reading columns (`1st SET`, `2nd SET`, `3rd SET`, `AVERAGE IN`).
- **Recommended Fix**: Populate `payload.ctm_readings` on save and verify CTM table column semantics with business requirements.

### [FUN-06] Silent Cloudinary Upload Failures & `cert_number` Update Discrepancy
- **Severity**: Medium | **Status**: Confirmed
- **Location**: `calibration(v3)/api/save_certificates.php:115-117, 217-240, 253-286`
- **Root Cause & Evidence**: Cloudinary upload exceptions are swallowed (`error_log` only), returning `success: true` with `pdf_url: null`. On updates, custom `cert_number` overrides the response variable without updating the DB column.
- **Recommended Fix**: Return an explicit error/warning when PDF upload fails, and preserve `$existingCert['cert_number']` on updates unless renaming is intentionally supported.

### [FUN-07] `rollback_version` Can Overwrite an Unrelated Certificate
- **Severity**: Medium | **Status**: Confirmed
- **Location**: `calibration(v3)/api/admin.php:258-265`
- **Root Cause & Evidence**: Restoring a deleted certificate falls back to matching `WHERE cert_number = ?`; if another certificate later reused that `cert_number`, rollback silently overwrites the newer record.
- **Recommended Fix**: Return `409 Conflict` if restoring a deleted record whose `id` is absent but `cert_number` already belongs to a different record.

### [FUN-08] Missing `certificates/full_lab.php`, Missing Loader/Timestamps in 17 Templates, Unclosed `<form>`
- **Severity**: Medium | **Status**: Confirmed
- **Locations**: `calibration(v3)/instrument_reports.php:87`, `certificates/*.php`, `certificates/cube_mould.php:57-60`, `certificates/isi_cube.php:58-60`
- **Root Cause & Evidence**: `instrument_reports.php` links to non-existent `certificates/full_lab.php` (404); 17 of 25 certificate templates omit `includes/certificate_loader.php` (no `#customLoaderOverlay` or admin `#certTimestampMeta`); `cube_mould.php` and `isi_cube.php` omit `</form>`.
- **Recommended Fix**: Implement or hide `full_lab`, include `certificate_loader.php` in all templates, and close `<form>` in cube templates.

### [FUN-09] `reset-db.php` Broken in CLI Mode & Incomplete Table List
- **Severity**: Low | **Status**: Confirmed
- **Location**: `calibration(v3)/reset-db.php:7-60`
- **Root Cause & Evidence**: Enforces `cli` SAPI (`line 7`) then checks `$_SERVER['REQUEST_METHOD'] !== 'POST'` (`line 21`), and drops only 5 of 11 tables.
- **Recommended Fix**: Gate via CLI `--confirm` flag and drop all schema tables in FK-safe order.

### [FUN-10] `shreeji-react-app` Mocked `DueNear` & `Companies` Pages + Non-Atomic Counter
- **Severity**: Medium | **Status**: Confirmed
- **Locations**: `shreeji-react-app/src/pages/DueNear.tsx:18-28`, `Companies.tsx:18-27`, `CreateCertificate.tsx:229-262`
- **Root Cause & Evidence**: `DueNear` and `Companies` return hardcoded mock data; `CreateCertificate` performs non-atomic client-side counter increments prone to race collisions.
- **Recommended Fix**: Query Supabase in `DueNear` and `Companies`, and use an atomic Postgres RPC for certificate numbers.

### [FUN-11] `generator.js` Sticker Dimensions (`40x30`), Unescaped PHP Strings & Negative Margins
- **Severity**: Low | **Status**: Confirmed
- **Location**: `pdf to reusable pdf generateore javascript code/src/lib/generator.js:16, 144, 315, 342, 374-375`
- **Root Cause & Evidence**: Emits `40x30` stickers instead of `60x30`, strips underscores from slugs, interpolates unescaped `name` into single-quoted PHP strings, permits negative `margin.right`, and uses `let stickerPdfBlob` instead of `window.stickerPdfBlob`.
- **Recommended Fix**: Escape PHP strings, preserve underscores in slugs, clamp margins `>= 0`, and align sticker dimensions (`60x30`).

---

## 6. Performance & Reliability Concerns

### [PERF-01] Unbounded Memory Loads in Backups, Filtered Exports & Combined PDF Merging
- **Severity**: Medium | **Status**: Confirmed
- **Locations**: `calibration(v3)/api/admin.php:643-667`, `api/get_filtered_certificates.php:64-82`, `dashboard.php:576-736`
- **Evidence**: `backup_export` (`full_gz`) buffers all 10 tables (including `LONGTEXT` `form_data` and `snapshot_json`) + `json_encode` + `gzencode` in PHP memory under a `128M` limit (`.user.ini:14`); `get_filtered_certificates.php` returns unbounded rows with `form_data`; `dashboard.php` sequentially downloads and merges all PDFs in browser memory.
- **Recommended Fix**: Stream `backup_export` table-by-table with unbuffered queries; drop unused `form_data` from `get_filtered_certificates.php`; cap/paginate combined PDF batches.

### [PERF-02] External CDN Single Points of Failure Without SRI & Temp-Dir Migration Lock
- **Severity**: Low | **Status**: Confirmed
- **Locations**: `calibration(v3)/includes/header.php:25-33`, `pdf to reusable.../parser.js:35-55`, `calibration(v3)/includes/schema.php:22-29`
- **Evidence**: `header.php` loads `jspdf`, `jspdf-autotable`, and `qrcodejs` from `cdnjs` without SRI `integrity` attributes; `parser.js` loads CDN scripts dynamically instead of using bundled `package.json` dependencies; `schema.php` stores schema lock files in `sys_get_temp_dir()`.
- **Recommended Fix**: Add SRI hashes or self-host JS libs, import npm packages directly in Vite, and track migrations in a DB `schema_migrations` table.

---

## 7. Test Gaps & Inaccessible / Unaudited Areas

### [QA-01] Zero Automated Tests & Failing ESLint Gate
- **Severity**: High | **Status**: Confirmed
- **Evidence**: `0` automated unit, integration, API, or E2E tests exist in any of the three repositories; `.github/workflows/deploy.yml` deploys directly on push with no checks; `shreeji-react-app` fails `npm run lint` with **64 errors**.
- **Critical Untested Journeys**: Auth/rate-limit/CSRF/RBAC boundaries; certificate create/update/delete/rollback transactions (`ctm_readings`, `cube_serials`, `cube_mould.php`, `isi_cube.php`); public QR verification; Supabase RLS policies under `anon`/`operator`/`admin`.

---

## 8. Prioritized Remediation Plan & Verification Procedures

### Immediate (0–48 Hours)
1. Rotate DB, Cloudinary, and FTP secrets; purge `.env` from Git history; add `exclude:` globs and FTPS to `.github/workflows/deploy.yml` (**SEC-01**).
2. Fix `includes/config.php` (`Host` header validation, explicit `.env` `APP_URL`/`SHREEJI_DEBUG`, trusted proxy check for `getClientIp()`), switch login/verify rate limiters to `rateLimitCheck()`, add `requireLogin()` to `create_certificate.php`, and rate-limit/HMAC-sign `verify.php?cert=` (**SEC-03, SEC-07, SEC-08, SEC-09**).
3. Remove duplicate `let pdfSaved = false;` in `cube_mould.php` and `isi_cube.php` (**FUN-02**); move `deleteCertificate` to `app.js` (**FUN-01**); add CSRF token to `contact.php` (**FUN-03**); add `verifyCsrf()` and `requireRole('admin')` on `settings.php` uploads, `master_instruments_manager.php`, and `add_instrument.php` (**SEC-05, SEC-10**).
4. Harden Supabase RLS policies, `handle_new_user()`, `profiles` update trigger, and remove `new Function()` in `pdfGenerator.ts` (**SEC-02, SEC-04, SEC-11**).

### Next (1–2 Weeks)
5. Wrap `certificate_counter` + `certificates` insert in a single transaction after strict date (`DateTime::createFromFormat`) and PDF validation (**FUN-04**); surface Cloudinary errors (**FUN-06**); prevent `rollback_version` `cert_number` collisions (**FUN-07**).
6. Unify overdue date logic (**CNF-01**), deduplicate `master_instruments_manager.php` (**CNF-02**), wire `ctm_readings` (**FUN-05**), consolidate QR/letterhead/date/Loader JS (**CNF-03**), and harden `proxy_pdf.php` + TLS verification (**SEC-06**).
7. Fix 64 ESLint errors, wire `DueNear.tsx` / `Companies.tsx`, enforce `currentPassword` re-auth in `Settings.tsx`, and use Postgres RPC for sequence numbers (**FUN-10, SEC-09, QA-01**).

### Later (2–4 Weeks)
8. Stream `backup_export` (**PERF-01**), add SRI/self-hosted JS (**PERF-02**), resolve `full_lab.php` & `certificate_loader.php` across all 25 templates (**FUN-08**), and add PHPUnit + Playwright smoke tests gating CI/CD (**QA-01**).

### Regression Verification Procedures
- **Security Checks**: Verify HTTP `401` on unauthenticated `create_certificate.php`, `403` on missing CSRF (`settings.php`, `add_instrument.php`, `contact.php`), `403` for `operator` on stamp/sign upload, `429` after 5 failed logins across fresh cookies, and `403` on `proxy_pdf.php` traversal/localhost SSRF.
- **Functional & Conflict Checks**: Verify `contact.php` returns `200`, `Delete` works on Dashboard/Due Near/Instrument Reports, `cube_mould.php` & `isi_cube.php` parse cleanly and render custom PDFs, and `next_due_date = today` displays consistently as non-overdue across all views.
