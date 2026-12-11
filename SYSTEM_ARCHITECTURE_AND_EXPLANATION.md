# Calibration Management System (Shreeji Instruments) — Complete System Architecture & Reference

> **Workspace:** `/Applications/XAMPP/xamppfiles/htdocs/calibration(v3)`  
> **Stack:** PHP 8+ (PDO / MySQL), Vanilla JavaScript (ES6+), Apache (`.htaccess`), `jsPDF` + `jsPDF-AutoTable`, `pdf-lib`, `QRCode.js`, `Chart.js`, Cloudinary REST API.

---

## 1. Conceptual Architecture Overview

The **Calibration Management System** is a hybrid **server-rendered PHP + client-side PDF engineering** web application built for managing calibration certificates, customer parties, reference master instruments, recalibration schedules, public QR verification, and administrative auditing/rollback.

### Core Architectural Principles

1. **Client-Side Vector PDF Rendering + Cloud Binary Storage:**
   - Calibration certificates and 60 mm × 30 mm Info Stickers are generated directly in the user's browser using **`jsPDF`** (and `jsPDF-AutoTable`).
   - Letterhead graphics (`header.jpeg`, `footer.jpeg`, `stamp.jpeg`, `sign.jpeg`) are preloaded into canvas-backed Base64 data URLs (`getImg()` / `prepareImages()`), and a QR verification code (`verify.php?cert=<CERT_NO>`) is stamped onto every page.
   - **Print vs. Save Separation:** Preview, Save, and Share include full letterhead graphics; **Print** (`printBlankCertificate()` / `printAllCertificates()` / `printCombinedPDF()`) intentionally omits letterhead images so certificates can be printed directly onto pre-printed physical stationery.
   - Upon saving, the client converts the generated PDF Blob to Base64 and posts it alongside structured metadata and a full `form_data` JSON snapshot to `api/save_certificates.php`, which uploads the PDF to **Cloudinary** (`shreeji_certificates/{InstrumentLabel}/{PartyName}/{SiteLocation}/{CertNo}`) and persists only the metadata + `pdf_url` + `pdf_public_id` in MySQL.

2. **Dual Certificate Authoring Modes (Standalone vs. Multi-Instrument Iframe Orchestrator):**
   - Each of the **25 instrument templates** (`certificates/<slug>.php`) works both as a **standalone page** (with side action dock, unsaved-change guard, timestamp metadata, and sticker preview) and as an **embedded iframe** (`?embed=true`) inside the unified multi-instrument builder (`create_certificate.php`).
   - In batch mode, `create_certificate.php` acts as a parent coordinator: it captures shared company/site/date fields once, pushes updates down into child iframes (`syncAllIframes()`), de-conflicts certificate numbers across sibling iframes of the same type (`getUniqueCertificateNumber()` / `resequenceCertificateNumbers()`), monkey-patches a shared `jsPDF` instance to render multi-instrument combined PDFs (`generateUnifiedPDF()`), and triggers sequential saves via synthetic DOM events (`iframeSaveSuccess` / `iframeSaveError`).

3. **Zero-Trust Auditability & Versioned Rollback:**
   - Every authentication attempt, user management change, master instrument edit, certificate creation/update/deletion, rollback, contact submission, and backup export is recorded in `audit_logs` with **User ID/label, IP address, `X-Forwarded-For`, User-Agent, parsed Device/OS/Browser, and resolved Geo-Location**.
   - Before any certificate update, deletion, or rollback, `saveCertificateVersion()` writes a complete JSON snapshot (`certificate` row + `ctm_readings` + `cube_serials`) into `certificate_versions`, enabling one-click **Restore** (for deleted certificates) or **Rollback** (for modified certificates) from `admin.php`.

4. **Database Resilience & Auto-Bootstrapping:**
   - `includes/config.php` auto-detects local XAMPP vs. production hosting via `HTTP_HOST` / directory path and tries fallback MySQL connection profiles in `getDB()`.
   - `includes/schema.php` (`ensureAdminSchema()`) and `includes/master_instruments.php` (`initMasterInstrumentsTable()`) lazily bootstrap new columns/tables and seed default master instruments if missing.

### High-Level System Context Diagram

```
+-------------------------------------------------------------------+
|                        Browser / Client                           |
|  - PHP-rendered UI (header.php, footer.php, page scripts)         |
|  - jsPDF / AutoTable (Certificate & Sticker PDF generation)       |
|  - pdf-lib (Dashboard bulk PDF merging + letterhead re-stamping)  |
|  - QRCode.js (Verification QR stamp) & Chart.js (Dashboard charts)  |
+-------------------+---------------------------+-------------------+
                    | HTTPS / JSON / Form       | Direct Upload (Combined PDF)
                    v                           v
+-----------------------------------+   +---------------------------+
|     Apache (.htaccess WAF)        |   |        Cloudinary         |
|  - Request cap: 50 MB             |   |  api.cloudinary.com       |
|  - Query SQLi/XSS/Traversal block |   |  res.cloudinary.com       |
|  - Blocks .env, setup.php, etc.   |   |  (Stores final PDF blobs) |
+-------------------+---------------+   +---------------------------+
                    |                           ^
                    v                           | Server Upload / Proxy
+-----------------------------------+           |
|       PHP 8 Application Layer     |-----------+
|  - Pages (*.php, certificates/*)  |
|  - REST JSON APIs (api/*.php)     |-------> ip-api.com (optional geo lookup
|  - Security: Session, RBAC, CSRF, |         on login, 500-800ms timeout,
|    File-based & Session RateLimit |         cached in /tmp/shreeji_geo)
+-------------------+---------------+
                    | PDO (utf8mb4, prepared statements)
                    v
+-----------------------------------+
|      MySQL / MariaDB Database     |
|     (db: shreeji_instruments)     |
+-----------------------------------+
```

---

## 2. Structural Breakdown (Directory & File Map)

```
calibration(v3)/
├── .htaccess                      # Apache WAF, security headers, compression, 50x error routing, sensitive file deny
├── .env / .env.example            # Environment overrides (DB, Cloudinary, App/Support/Cert constants)
├── .setup_locked                  # Lock marker restricting setup.php to admin role
├── database.sql                   # Base MySQL schema + seeded instrument_types, certificate_counter, default admin
├── migrations/
│   ├── 001_soft_delete_audit_log.sql  # Legacy soft-delete column & certificate_audit_log table
│   ├── 002_ctm_proving_rings.sql      # ctm_proving_rings lookup table & 3 proving ring seed rows
│   └── 003_admin_audit_versions.sql   # users login tracking cols, audit_logs, certificate_versions
│
├── includes/                      # Shared backend infrastructure & layout partials
│   ├── config.php                 # Env loading, DB PDO singleton, session/CSP/headers, Auth, CSRF, IP/Device/Geo, Rate limit
│   ├── schema.php                 # Lazy idempotent DDL bootstrapper ensureAdminSchema()
│   ├── audit.php                  # logAudit(), captureCertificateSnapshot(), saveCertificateVersion(), logCertificateAudit()
│   ├── cloudinary.php             # cloudinaryUpload(), cloudinaryCurl(), cloudinaryDelete()
│   ├── master_instruments.php     # initMasterInstrumentsTable(), getMasterInstruments(), getMasterInstrument(), checkMasterInstrumentsExpiration()
│   ├── error_page.php             # Styled HTML/JSON error renderer with exponential auto-retry (10s/20s/40s)
│   ├── header.php                 # HTML <head>, SHREEJI_CONFIG, MASTER_INSTRUMENTS, Global Preview Modal, Party Autocomplete, Nav, Expiry Modal
│   ├── footer.php                 # Conditional company footer (about/contact), Desktop/Mobile bottom nav bar, loads app.js
│   ├── certificate_dock.php       # Floating Back button & Side Actions Dock for standalone certificates
│   └── certificate_loader.php     # Admin timestamp meta box, unsaved reminder, sticker iframe preview, loader overlay
│
├── Root Pages (*.php)
│   ├── index.php                  # Home: 100 most recent certificates with live client search
│   ├── login.php                  # Public login form (10-digit phone + password + browser timezone hint)
│   ├── dashboard.php              # Analytics KPIs, Chart.js graphs, multi-criteria filtering, pagination, bulk PDF/Sticker ops
│   ├── create_certificate.php     # Multi-instrument batch builder (shared party/date + dynamic embedded certificate iframes)
│   ├── companies.php              # Paginated directory of saved parties, contact info, site tags, cert counts
│   ├── instrument_reports.php     # Grid of all 26 instrument types + drill-down paginated table per instrument
│   ├── due_near.php               # Overdue & upcoming recalibrations (7/30/60/90 days, overdue, all)
│   ├── verify.php                 # PUBLIC QR/manual certificate verification portal (rate-limited + math CAPTCHA)
│   ├── admin.php                  # ADMIN-ONLY Control Center (Overview, Audit Logs, Version Rollback, Certs, Users, Backups)
│   ├── master_instruments_manager.php # Update master reference equipment dates, serials, traceability
│   ├── settings.php               # Profile, Logout, Offline folder UI, DB stats, PDF Company Name, Change Password, Template Images
│   ├── add_instrument.php         # Add new instrument_types row + certificate_counter prefix
│   ├── change_credentials.php     # ADMIN-ONLY form to update own phone + password
│   ├── contact.php                # Contact details & inquiry submission form
│   ├── setup.php                  # Setup & schema diagnostics (locked to admin when .setup_locked exists)
│   ├── reset-db.php               # CLI-only destructive DB reset script (403 on HTTP)
│   └── error_50x.php              # Standalone fallback for HTTP 500/502/503/504
│
├── api/                           # JSON / Binary / Export HTTP endpoints
│   ├── auth.php                   # Login, Logout, Session Check (with IP rate limiting, device/geo logging)
│   ├── admin.php                  # Admin API: overview, audit_logs (+CSV), versions, rollback_version, certificates, users CRUD, backup_export
│   ├── save_certificates.php      # Create/Update certificate, monthly counter generation, party upsert, Cloudinary PDF upload, version snapshot
│   ├── get_certificate.php        # Fetch certificate + decoded form_data + ctm_readings + cube_serials by ID
│   ├── delete_certificate.php     # Snapshot certificate_versions(before_delete) -> hard DELETE -> audit log
│   ├── get_filtered_certificates.php # Unpaginated filtered certificate list for Dashboard bulk PDF/sticker operations
│   ├── get_next_certificate_number.php # Preview next monthly sequence certificate number (without incrementing)
│   ├── get_parties_try.php        # Autocomplete feed merging distinct parties from `certificates` and `parties`
│   ├── get_cloudinary_signature.php # Generates SHA-1 signed params for direct browser->Cloudinary combined PDF upload
│   ├── upload_combined_pdf.php    # Server-side fallback upload of Base64 combined PDF to Cloudinary
│   ├── proxy_pdf.php              # CORS-bypassing PDF stream proxy (restricted to Cloudinary & APP_URL hosts)
│   ├── verify_certificate.php     # PUBLIC JSON verification endpoint (rate-limited + math CAPTCHA)
│   └── contact.php                # GET ?action=stats (auth) or POST save contact_messages (CSRF + rate-limited)
│
├── certificates/                  # 25 instrument-specific calibration form & PDF layout templates
│   ├── aggregate_impact.php, autolevel.php, cone_penetro.php, core_cutter.php, ctm.php,
│   ├── cube_mould.php, digital_thermo.php, elongation.php, flakness.php, general.php,
│   ├── hydrometer.php, isi_cube.php, measuring_cyl.php, oven.php, ph_meter.php,
│   ├── pycnometer.php, rapid_moisture.php, sand_pouring.php, sieves.php, slumcone.php,
│   └── total_station.php, vernier_caliper.php, water_bath.php, weigh_batcher.php, weight_balance.php
│
└── assets/
    ├── css/
    │   ├── style.css              # Global theme, nav bars, cards, modals, responsive styles
    │   └── general.css            # Certificate form & side-dock styles
    ├── images/                    # brand-logo.png, logo.png, header.jpeg, footer.jpeg, stamp.jpeg, sign.jpeg
    └── js/
        ├── app.js                 # Loader, Toast, QRCode helpers, buildCloudinaryPdfUrl, UnsavedTracker, date helpers, imgToB64
        ├── general-v3.js          # Core certificate lifecycle: prefillForm(), safeGetFormDetails(), safeAddCertificateDetails(), preview(), printBlankCertificate(), sharePDF(), save handler, deleteCertificate()
        ├── master-instruments.js  # window.getMasterDetails(slug) with alias mapping & hardcoded fallbacks
        ├── pdf-lib.min.js         # Client-side PDF merging & manipulation library (used in dashboard.php)
        └── offline_storage.js     # Deprecated (1-line deprecation comment)
```

---

## 3. Database Schema & Entity Relationships

Default database name: `shreeji_instruments` (`utf8mb4`).

### Entity-Relationship Diagram

```
users (1) ──────< certificates (N) >────── (1) instrument_types (1) ──── (1) certificate_counter
  │                    │     │
  │                    │     └──────< ctm_readings (N)       [ON DELETE CASCADE]
  │                    │     └──────< cube_serials (N)       [ON DELETE CASCADE]
  │                    │     └──────< certificate_audit_log (N) [ON DELETE CASCADE]
  │                    │
  │                    └────────────> parties (1)            [ON DELETE SET NULL]
  │
  └──────< audit_logs (N)                                    [ON DELETE SET NULL]

certificate_versions  (Standalone — NO foreign key cascade so snapshots survive certificate deletion)
master_instruments    (Standalone — Master reference equipment registry)
ctm_proving_rings     (Lookup — Proving ring load/deflection standards)
contact_messages      (Standalone — Contact form submissions)
```

### Table Specifications

| Table | Purpose | Key Columns & Indexes |
| :--- | :--- | :--- |
| **`users`** | System accounts (`admin` / `operator`) & last login telemetry | `id` (PK), `name`, `phone` (UNIQUE), `email`, `password_hash` (bcrypt cost 12), `role` (`admin`\|`operator`), `active` (`TINYINT(1)`), `last_login_ip`, `last_login_at`, `last_login_device`, `last_login_location`, `last_seen_ip`, `last_seen_at`, `created_at`. |
| **`instrument_types`** | Registry of 26 instrument types & UI attribute flags | `id` (PK), `slug` (UNIQUE), `label`, `has_make`, `has_serial`, `has_model`, `has_capacity`, `has_size`, `has_quantity`, `sort_order`. |
| **`certificate_counter`** | Monthly sequence generator per instrument type | `id` (PK), `instrument_type_id` (UNIQUE FK -> `instrument_types.id` CASCADE), `prefix` (e.g., `CTM`, `AL`), `current_no`, `current_year`, `current_month`. |
| **`parties`** | Customer / company directory | `id` (PK), `name` (`FULLTEXT ft_name`, `idx_party_name`), `address`, `phone`, `email`, `created_at`. |
| **`certificates`** | Master calibration certificate records | `id` (PK), `cert_number` (UNIQUE), `instrument_type_id` (FK), `party_id` (FK SET NULL), `party_name`, `site_location`, `calibration_date`, `next_due_date`, `make`, `model_no`, `serial_no`, `capacity`, `size_val`, `quantity`, `operated_type`, `ring_type`, `pdf_public_id`, `pdf_url`, `form_data` (`LONGTEXT` JSON), `created_by` (FK SET NULL), `created_at`, `updated_at`. Indexes on `calibration_date`, `party_name`, `instrument_type_id`, `next_due_date`, `party_id`, `(party_id, next_due_date)`. |
| **`ctm_readings`** | CTM proving ring reading rows (schema/rollback support) | `id` (PK), `certificate_id` (FK CASCADE), `ring_type`, `load_kn`, `deflection`, `reading_set1`, `reading_set2`, `reading_set3`, `average_kn`. |
| **`cube_serials`** | Individual cube mould serial numbers | `id` (PK), `certificate_id` (FK CASCADE), `sr_no`, `serial_no`. |
| **`master_instruments`** | Reference calibration equipment used to calibrate customer tools | `id` (PK), `slug` (UNIQUE), `name`, `serial_no`, `range_capacity`, `least_count`, `calib_date` (`DD/MM/YYYY`), `due_date` (`DD/MM/YYYY`), `cert_no`, `calibrated_by`, `traceability`, `updated_at`. Auto-seeded by `initMasterInstrumentsTable()`. |
| **`audit_logs`** | Unified security & activity log | `id` (PK), `user_id` (FK SET NULL), `user_label`, `ip_address`, `forwarded_for`, `user_agent`, `device_info`, `location_ref`, `action`, `entity_type`, `entity_id`, `summary`, `details` (`LONGTEXT`), `created_at`. Indexed on `user_id`, `ip_address`, `action`, `(entity_type, entity_id)`, `created_at`. |
| **`certificate_versions`** | Immutable pre-change snapshots for undo/restore | `id` (PK), `certificate_id`, `cert_number`, `party_name`, `instrument_label`, `event_type` (`before_update`\|`before_delete`\|`before_rollback`), `snapshot_json` (`LONGTEXT`), `changed_by`, `changed_by_label`, `ip_address`, `device_info`, `location_ref`, `created_at`. |
| **`certificate_audit_log`** | Legacy per-certificate audit log (Migration 001) | `id` (PK), `certificate_id` (FK CASCADE), `action` (`create`\|`update`\|`delete`\|`restore`), `changed_by` (FK SET NULL), `changed_at`, `snapshot`. |
| **`ctm_proving_rings`** | Proving ring reference curves (Migration 002) | `id` (PK), `ring_key` (UNIQUE), `ring_label`, `ring_no`, `load_steps` (JSON), `deflection_steps` (JSON), `sort_order`, `active`. |
| **`contact_messages`** | Contact form inbox | `id` (PK), `name`, `email`, `subject`, `message`, `is_read`, `created_at`. |

---

## 4. Security, Session, Error Handling & Infrastructure

### 4.1 Environment & Database Connection (`includes/config.php`)
- Parses `.env` if present (`parse_ini_file()`).
- Sets `SHREEJI_DEBUG` to `true` when running locally (detects `localhost`, `127.0.0.1`, `::1`, private LAN IPs `192.168.*`/`10.*`/`172.16-31.*`, `.local`, `xampp` paths, or CLI).
- `getDB()` uses a static `PDO` singleton with `ATTR_ERRMODE => ERRMODE_EXCEPTION`, `ATTR_EMULATE_PREPARES => false`, `ATTR_TIMEOUT => 3`, `utf8mb4`, and `SET time_zone = '+05:30'` (Asia/Kolkata). Includes fallback attempts against `127.0.0.1` / `localhost` / `shreeji_instruments`.
- Dynamically computes `APP_URL` by comparing `dirname(__DIR__)` to `$_SERVER['DOCUMENT_ROOT']`.

### 4.2 HTTP Security & Apache WAF (`.htaccess` & `includes/config.php`)
- **`.htaccess`:**
  - Denies direct HTTP access (`Require all denied`) to `.env`, `.env.example`, `database.sql`, `reset-db.php`, `setup.php`.
  - Sets `LimitRequestBody 52428800` (50 MB cap).
  - `mod_rewrite` blocks query strings matching path traversal (`../`), SQLi keyword pairs (`union...select`, `drop...table`, etc.), and XSS tokens (`<script`, `javascript:`, `onload=`, etc.) with `403 Forbidden`.
  - Routes `500`, `502`, `503`, `504` to `error_50x.php`.
  - Enables `mod_deflate` gzip compression and `mod_expires` caching (1 month images, 1 week CSS/JS).
- **PHP Headers (`includes/config.php`):**
  - `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`.
  - Strict `Content-Security-Policy` whitelisting `'self'`, `'unsafe-inline'`, `cdnjs.cloudflare.com`, `fonts.googleapis.com`, `fonts.gstatic.com`, `res.cloudinary.com` / `*.cloudinary.com`, and `api.cloudinary.com`.

### 4.3 Authentication, RBAC, CSRF & Rate Limiting
- **Session Hardening:** 1-year cookie lifetime (`31536000`), `httponly: true`, `samesite: 'Strict'`, `secure` when HTTPS is active. No idle timeout—sessions persist until explicit logout.
- **Auth Guard (`requireLogin()`):**
  - Checks `$_SESSION['user_id']`. Unauthenticated API/AJAX requests receive HTTP `401` JSON; browser pages redirect to `login.php`.
  - Every 60 seconds (`_last_seen_ping`), re-queries `users` to verify `active = 1`, refreshes `$_SESSION['user']`, and updates `last_seen_ip` & `last_seen_at`. Disabled users are immediately logged out.
- **Role Guard (`requireRole('admin')`):** Calls `requireLogin()`, then verifies `$_SESSION['user']['role'] === 'admin'` (returns `403` JSON for API calls or redirects to `dashboard.php` for pages).
- **CSRF (`csrfToken()` / `verifyCsrf()`):** Generates a 64-char hex token (`random_bytes(32)`) per session, exposed to JS via `SHREEJI_CONFIG.csrfToken`. `verifyCsrf()` validates `X-CSRF-Token` header → pre-decoded JSON body `csrf_token` → raw `php://input` `csrf_token` → `$_POST['csrf_token']` using `hash_equals()`.
- **Rate Limiting:**
  - **Login (`api/auth.php`):** Session-based per-IP counter (`rl_<md5(ip)>`), max 5 failed attempts per 15-minute window.
  - **Verify Portal (`verify.php` & `api/verify_certificate.php`):** Session-based `verify_rate`, max 15 attempts per 15-minute window + arithmetic CAPTCHA (`2..19 + 1..12`, 10-min TTL).
  - **Data & Contact APIs (`rateLimitCheck()` in `config.php`):** File-locked (`flock(LOCK_EX)`) JSON counters stored in `sys_get_temp_dir()/shreeji_rl/` that survive reloads and cookie clears (120 req/min on `get_next_certificate_number.php` & `get_parties_try.php`; 5 req/hr on `api/contact.php`).

### 4.4 Global Exception & Error Handling (`includes/error_page.php`, `error_50x.php`)
- `config.php` registers `set_exception_handler()` calling `renderErrorPage()`.
- If the request expects JSON (`X-Requested-With`, `Accept: application/json`, `?api`, or `/api/` in URI), outputs structured JSON `{ success: false, error: true, code, message, timestamp }`.
- For browser requests, renders a dark-themed error card with exponential backoff auto-reload (`10s -> 20s -> 40s`, tracked in `sessionStorage`), technical detail toggle (only when `SHREEJI_DEBUG` is `true`), and support contact info.

---

## 5. Page-to-Page Navigation & Linking Map

### Global Navigation Shell (`includes/header.php` & `includes/footer.php`)
*(Hidden automatically when `?embed=true` is passed to any page, used by `create_certificate.php` iframes.)*

1. **Top Brand Header (`includes/header.php`):**
   - Brand Logo/Title → `index.php`
   - `Verify Certificate` → `verify.php` (visible even when logged out)
   - `Admin Panel` → `admin.php` (only if `role === 'admin'`)
   - `Master Instruments` → `master_instruments_manager.php`
   - `Dashboard` → `dashboard.php`
   - `Settings` → `settings.php`
   - If logged out: `Login` → `login.php`
   - Responsive Mobile Slide-Out Drawer (`#mobileNavDrawer`) mirrors the exact same links.

2. **Persistent Bottom Navigation Bar (`includes/footer.php`):**
   - `Home` → `index.php`
   - `All Companies` → `companies.php`
   - Center FAB (`+ New Report`) → `create_certificate.php`
   - `Instrument Wise` → `instrument_reports.php`
   - `Due Near` → `due_near.php`

3. **Master Recalibration Alert Modal (`includes/header.php`):**
   - Rendered globally on all authenticated pages (except `master_instruments_manager.php`) whenever `checkMasterInstrumentsExpiration(60)` finds master instruments expired or due within 60 days.
   - CTA links to `master_instruments_manager.php`; "Remind Me Later" sets `sessionStorage.master_recalib_remind_later = 'true'`.

### Complete Page Interconnection Graph

```
[login.php] ──(POST api/auth.php)──> role == 'admin' ──> [admin.php]
                                 └── role == 'operator' ─> [dashboard.php]

[verify.php] <──(Public / QR Code URL: verify.php?cert=XXXX)──> [login.php] / [index.php]

[index.php] (Recent 100 Certs)
   ├── "+ New" ─────────────────────────────────────> [create_certificate.php]
   ├── "PDF" button ────────────────────────────────> Cloudinary pdf_url (new tab)
   ├── "Edit" button ───────────────────────────────> [certificates/<slug>.php?id=<id>]
   └── "View all in Instrument Reports" ────────────> [instrument_reports.php]

[companies.php] (All Parties, paginated 25/page)
   └── "View Certificates" ─────────────────────────> [dashboard.php?party_id=<id>]

[instrument_reports.php] (26 Instrument Cards Grid)
   ├── Card / "View Certificates" ──────────────────> [instrument_reports.php?instrument_type_id=<id>]
   │      ├── "Create New" ─────────────────────────> [certificates/<slug>.php]
   │      ├── "PDF" ────────────────────────────────> Cloudinary pdf_url
   │      ├── "Edit" ───────────────────────────────> [certificates/<slug>.php?id=<id>]
   │      └── "Delete" ─────────────────────────────> POST api/delete_certificate.php
   └── "Create New" (on grid card) ─────────────────> [certificates/<slug>.php]

[due_near.php] (Filter: 7/30/60/90 days, overdue, all)
   ├── "PDF" ───────────────────────────────────────> Cloudinary pdf_url
   ├── "Recalibrate" ───────────────────────────────> [certificates/<slug>.php?id=<id>]
   └── "Delete" ────────────────────────────────────> POST api/delete_certificate.php

[dashboard.php] (KPIs, Charts, Filtered History 50/page, Bulk Ops)
   ├── Alert Banner links ──────────────────────────> [dashboard.php?due_status=overdue|week|month]
   ├── "Create First Certificate" ──────────────────> [create_certificate.php]
   ├── "View PDF" ──────────────────────────────────> [api/proxy_pdf.php?url=<pdf_url>]
   ├── "Edit/Prefill" ──────────────────────────────> [certificates/<slug>.php?id=<id>]
   ├── "Delete" ────────────────────────────────────> POST api/delete_certificate.php
   └── Bulk Toolbar ────────────────────────────────> api/get_filtered_certificates.php + api/proxy_pdf.php
                                                      + api/get_cloudinary_signature.php / api/upload_combined_pdf.php

[create_certificate.php] (Batch Multi-Instrument Builder)
   ├── Dynamically embeds N iframes ────────────────> [certificates/<slug>.php?embed=true&v=1.3]
   └── On "Save All" completion ────────────────────> Opens Combined PDF tab + redirects to [index.php]

[certificates/<slug>.php] (25 Templates)
   ├── "<- Back" (goBackOrPromptSave) ──────────────> history.back() or [index.php]
   ├── "Delete Certificate" ────────────────────────> POST api/delete_certificate.php -> [dashboard.php]
   └── Save updates URL via history.replaceState ───> [certificates/<slug>.php?id=<new_id>]

[admin.php] (Admin Control Center)
   ├── "New Certificate" ───────────────────────────> [create_certificate.php]
   ├── Cert "PDF" ──────────────────────────────────> [api/proxy_pdf.php?url=<pdf_url>]
   ├── Cert "Edit" ─────────────────────────────────> [certificates/<slug>.php?id=<id>]
   └── Backup Export buttons ───────────────────────> [api/admin.php?action=backup_export&mode=...]

[settings.php]
   ├── "Logout" ────────────────────────────────────> [api/auth.php?action=logout] -> [login.php]
   └── "View Detailed Analytics Dashboard" ─────────> [dashboard.php]
```

*(Note: `add_instrument.php`, `change_credentials.php`, and `contact.php` exist as direct-URL pages not linked in the primary top/bottom nav bars.)*

---

## 6. Detailed User Flows

### Flow A: Authentication & Session Lifecycle
1. Unauthenticated user visits any protected page → `requireLogin()` redirects to `login.php`.
2. User enters 10-digit phone and password on `login.php`. JS captures `Intl.DateTimeFormat().resolvedOptions().timeZone` (`timezone` hint) and sends `POST api/auth.php?action=login` with `X-CSRF-Token`.
3. `api/auth.php`:
   - Verifies CSRF token.
   - Checks IP rate limit (`5` failures / `15` min).
   - Queries `users` by `phone` and verifies bcrypt password (`password_verify`).
   - On failure: increments `$_SESSION['rl_<ip>']`, logs `LOGIN_FAILED` in `audit_logs`.
   - Checks `active == 1` (else logs `LOGIN_BLOCKED`).
   - On success: clears rate limit, calls `session_regenerate_id(true)`, parses device/browser (`parseDeviceInfo()`), resolves IP geo-location (`resolveIpLocation($ip, $tzHint, true)`), updates `users.last_login_*` and `last_seen_*`, logs `LOGIN_SUCCESS`, returns JSON with user object.
4. `login.php` redirects `admin` users to `/admin.php` and `operator` users to `/dashboard.php`.
5. Clicking Logout in `settings.php` hits `api/auth.php?action=logout`, which logs `LOGOUT`, expires the session cookie, destroys the session, and redirects to `login.php`.

### Flow B: Standalone Certificate Creation, Editing & Deletion (`certificates/<slug>.php`)
1. **New Certificate:**
   - User opens `certificates/<slug>.php` (from `instrument_reports.php`).
   - `app.js` sets `calibrationDate` to today and calculates `nextCalibrationDate` (`+1 year - 1 day`).
   - `general-v3.js` `prefillForm()` detects no `?id=`, locks `#certificateNumber` as `readOnly`, and fetches `GET api/get_next_certificate_number.php?instrument_type=<slug>` to preview the next monthly sequence number (e.g., `CTM-261201`).
   - `header.php` loads party autocomplete options from `GET api/get_parties_try.php`. Typing in `#partyName` suggests companies and auto-populates `#siteLocation`.
   - Side Dock (`certificate_dock.php`): `Print`, `Generate Info Sticker`, `Download Sticker`, and `Share PDF` are disabled (`data-requires-save`) until saved.
2. **Preview:** Clicking `Preview Certificate` (`preview()`) validates form HTML5 constraints, calls `safeGetFormDetails()` + `safeAddCertificateDetails(doc, details)` + `applyLetterhead(doc)` + `addQRCodeToPDF(doc, certNo)`, and opens the resulting PDF blob URI inside `#globalPreviewModal`.
3. **Save (`#uploadBtn` click in `general-v3.js`):**
   - Checks if editing an existing cert with unchanged fingerprint (`getCertFormFingerprint() === window._savedFormFingerprint`) and existing `pdf_url` → short-circuits immediately without re-uploading or writing DB.
   - Otherwise, generates full PDF with letterhead + QR code, converts Blob to Base64 via `FileReader`, collects all form inputs into `form_data` JSON, and posts to `POST api/save_certificates.php`.
   - On success: updates `window.CURRENT_CERT_ID`, updates browser URL to `?id=<cert_id>` via `history.replaceState`, shows `#dockDeleteBtn`, unlocks dock action buttons, marks `UnsavedTracker.markSaved()`, and updates `#certTimestampMeta` (for admins).
4. **Edit / Recalibrate:**
   - Opening `certificates/<slug>.php?id=<id>` triggers `prefillForm()` → `GET api/get_certificate.php?id=<id>`.
   - Restores every input in `form_data` by DOM `id`, dispatches `input`/`change` events, triggers template-specific hooks (`showInputBoxes()` for CTM, `updateSubSizes()` / `restoreSievesState()` for Sieves, `generateSerialInputs()` for ISI Cube Mould), unlocks the dock, and records `_savedFormFingerprint`.
5. **Delete:** Clicking `Delete Certificate` calls `deleteCertificate(certId, certNo)` → `POST api/delete_certificate.php` → snapshots into `certificate_versions` (`before_delete`), deletes row, logs `CERT_DELETE`, and redirects to `dashboard.php`.

### Flow C: Batch Multi-Instrument Report Creation (`create_certificate.php`)
1. User enters shared **Company Name** (autocomplete), **Site Location**, **Date of Calibration**, and **Next Suggested Date** in the top card.
2. User clicks **Select Instrument**, toggles one or more instruments in the inline grid, sets quantity (1–50 per instrument), and clicks **Add Selected Instruments**.
3. `addInstrumentFormCard(slug, label)` appends an `.instrument-wrapper-card` containing an `<iframe src="certificates/<slug>.php?embed=true&v=1.3">`.
4. `initEmbeddedIframe()` runs on each iframe load:
   - Injects embed CSS hiding standalone docks/headers/footers.
   - Proxies `Loader` calls inside the iframe to the parent `Loader`.
   - Hides duplicate `partyName`, `siteLocation`, `calibrationDate`, `nextCalibrationDate` fields inside the iframe.
   - Syncs parent values down (`syncSingleIframe()`) and assigns unique sequential certificate numbers across same-type iframes (`getUniqueCertificateNumber()`).
   - Attaches a `ResizeObserver` to dynamically size the iframe height.
5. **Batch Preview / Print / Share / Save All:**
   - Clicking **Save All** (`saveAllCertificates(false)`) first builds a unified preview PDF (`generateUnifiedPDF(true)`) and opens `#globalPreviewModal` with a **Confirm & Save All** button (`saveAllCertificates(true)`).
   - `generateUnifiedPDF()` creates one `jsPDF` instance and loops over all iframes, temporarily monkey-patching `doc.addPage`, `doc.setPage`, and `doc.internal.getNumberOfPages` so multi-page templates (like `cube_mould` or `sieves`) render into the shared document seamlessly.
   - On confirm: opens a placeholder blank tab synchronously (to avoid popup blockers), fetches fresh `get_next_certificate_number.php` for each new iframe, sequentially triggers `#uploadBtn.click()` and awaits `iframeSaveSuccess` / `iframeSaveError` via `saveIframePromise()`, then loads the unified combined PDF into the pre-opened tab and redirects to `index.php`.

### Flow D: Dashboard Analytics & Bulk Filtered PDF Operations (`dashboard.php`)
1. Loads KPI counts (`totalCerts`, `totalParties`, `totalTypes`, `thisMonth`, `overdueCount`, `dueThisWeekCount`, `dueThisMonthCount`), 6-month trend (`Chart.js` bar), and Top 5 instruments (`Chart.js` horizontal bar).
2. User filters certificates by `period`, `date_val`, `instrument_type_id`, `party_id` (dynamically populates `location` dropdown via `onPartyChange()`), or `due_status` (paginated 50/page).
3. **Bulk Filtered Operations Toolbar** (`previewFilteredPDF`, `exportCombinedPDF`, `printCombinedPDF`, `generateCombinedStickers`, `shareCombinedPDF`):
   - Fetches all matching records (unpaginated) via `GET api/get_filtered_certificates.php`.
   - `getCombinedPDFBlob(includeLetterhead)` fetches each certificate's existing PDF through `api/proxy_pdf.php?url=...`, validates `%PDF` magic bytes, copies pages into a `PDFLib.PDFDocument`, **whites out** the 5 image zones (header, footer, stamp, sign, QR area), draws a fresh QR code on every page, and optionally draws fresh `header.jpeg`, `footer.jpeg`, `stamp.jpeg`, `sign.jpeg` (omitted when `includeLetterhead = false` for printing).
   - `exportCombinedPDF()` uploads the merged PDF directly browser-to-Cloudinary using a signature from `api/get_cloudinary_signature.php` (Strategy 1), falls back to `POST api/upload_combined_pdf.php` (Strategy 2), or downloads locally (Strategy 3).
   - `generateCombinedStickers()` renders a multi-page 60 mm × 30 mm sticker PDF using `jsPDF` for all filtered certificates and downloads it directly.

### Flow E: Public Certificate Verification (`verify.php` & `api/verify_certificate.php`)
- **QR Scan Flow (`GET verify.php?cert=CTM-260601`):** Immediately queries `certificates` joined with `instrument_types` and displays validity badge (`Valid` vs. `Expired` based on `next_due_date < CURDATE()`), company, site, instrument, dates, and `View PDF Certificate` link.
- **Manual Lookup Flow (`POST verify.php` or `POST api/verify_certificate.php`):** Enforces session rate limit (15 attempts / 15 min) and arithmetic CAPTCHA (`$_SESSION['captcha_a']`) before querying and returning certificate authenticity status. CAPTCHA rotates after every attempt.

### Flow F: Admin Control Center (`admin.php` & `api/admin.php`)
Protected by `requireRole('admin')`. Features 6 tabs:
1. **Overview & Logins:** 8 KPI cards, last 20 login/logout events, last 20 system activities with clickable `#user_id` and `IP` filter pills.
2. **Activity Logs:** Searchable/filterable log viewer (`user_id`, `ip`, `action`, `entity_type`, `date_from`, `date_to`, `q`), JSON detail inspection modal, and CSV export (`export=csv`, up to 5,000 rows).
3. **Versions & Rollback:** Lists `certificate_versions` (`before_update`, `before_delete`, `before_rollback`), shows whether the certificate currently exists or is deleted, allows inspecting full JSON snapshots, and executes one-click **Rollback** / **Restore** (`action=rollback_version`), which wraps DB updates/inserts + `ctm_readings` + `cube_serials` in a transaction and logs `CERT_ROLLBACK` or `CERT_RESTORE`.
4. **Certificates:** Admin table showing `created_at`, `updated_at`, creator name, version count (`History (N)` jumps to Versions tab filtered by cert ID), PDF proxy link, Edit link, and Delete.
5. **Users & Devices:** Lists users with `last_login_ip`, `last_login_at`, `last_login_device`, `last_login_location`, and audit log counts. Supports Create User, Edit User, Reset Password, and Delete User (with self-demotion/self-deletion guards).
6. **Backup & Export (`action=backup_export`):**
   - `mode=full_gz`: Exports 10 tables as a GZIP-compressed `.json.gz` archive (excludes `users.password_hash`).
   - `mode=incremental_gz&since=YYYY-MM-DD`: Exports modified/created certificates, child readings/serials, and versions since date.
   - `mode=index_csv`: Exports a lightweight searchable CSV index linking Certificate Numbers & Companies to Cloudinary PDF URLs.

---

## 7. Detailed Data Flows

### 7.1 Certificate Save Pipeline (`general-v3.js` → `api/save_certificates.php`)

```
[Certificate Form DOM]
   │
   ├── 1. Change Check: getCertFormFingerprint() == _savedFormFingerprint && _hasExistingPdfUrl?
   │        └── YES ─> Short-circuit, dispatch iframeSaveSuccess(unchanged:true), exit.
   │
   ├── 2. Client PDF Build:
   │        safeGetFormDetails() ─> safeAddCertificateDetails(doc, details)
   │        ─> applyLetterhead(doc) ─> addQRCodeToPDF(doc, certNo) ─> FileReader Base64
   │
   ├── 3. POST /api/save_certificates.php (JSON + X-CSRF-Token)
   │        │
   │        ├── verifyCsrf() & required fields & YYYY-MM-DD validation
   │        ├── Lookup `instrument_types` by slug
   │        ├── If Insert (no cert_id):
   │        │     BEGIN TX -> SELECT ... FROM certificate_counter WHERE instrument_type_id=? FOR UPDATE
   │        │     Reset counter to 1 if year/month changed, else current_no + 1
   │        │     Format: {PREFIX}-{YY}{MM}{NN} (e.g. CTM-261201) -> COMMIT
   │        ├── Resolve/Insert `parties` by LOWER(name)
   │        ├── Server unchanged-check (if update & no new PDF & same scalars/form_data -> return unchanged)
   │        ├── Decode & validate pdf_base64 (<= 50MB, starts with `%PDF-`)
   │        │     └─> cloudinaryUpload() -> POST api.cloudinary.com/v1_1/{cloud}/auto/upload
   │        │         Folder: shreeji_certificates/{Label}/{Party}/{Site} | public_id: {certNumber}
   │        └── BEGIN TX
   │              ├── If Update: saveCertificateVersion('before_update') -> UPDATE certificates
   │              │     -> logCertificateAudit('update') -> DELETE/re-insert ctm_readings & cube_serials
   │              ├── If Insert: INSERT certificates -> logCertificateAudit('create')
   │              │     -> INSERT ctm_readings & cube_serials (if provided)
   │              └── COMMIT -> Return { cert_id, cert_number, pdf_url, created_at, updated_at }
```

### 7.2 Combined PDF Merge & Re-Stamping Pipeline (`dashboard.php`)

```
[Filtered Query String]
   │
   ├── GET api/get_filtered_certificates.php ─> returns all matching certificates[]
   │
   ├── Preload local letterhead JPEGs: header.jpeg, footer.jpeg, stamp.jpeg, sign.jpeg
   │
   └── For each cert with pdf_url:
         ├── GET api/proxy_pdf.php?url=<encoded pdf_url> (validates host & %PDF magic bytes)
         ├── PDFLib.PDFDocument.load(bytes)
         ├── Multi-page guard: copies all pages only for `cube_mould` & `sieves`; page [0] otherwise
         ├── Generates fresh QR PNG for verify.php?cert=<cert_number>
         └── For each copied page:
               1. Whiteout 5 zones (top 35mm header, bottom 42mm footer, stamp, sign, QR box)
               2. Draw fresh QR PNG at (8mm, 236mm, 19x19mm)
               3. If includeLetterhead=true: draw header, footer, stamp, sign images
   │
   └── mergedPdf.save() -> Blob -> Preview / Print (no letterhead) / Share / Upload to Cloudinary
```

---

## 8. Complete Function & Endpoint Reference

### 8.1 PHP Core Functions (`includes/*.php`)

| File | Function | Responsibility |
| :--- | :--- | :--- |
| `includes/config.php` | `getDB(): PDO` | Returns static PDO MySQL connection with local/prod fallback profiles & `+05:30` timezone. |
| | `jsonResponse(bool $success, string $message, array $data = [], int $statusCode = 200): void` | Sends JSON HTTP response and terminates execution. |
| | `getClientIp(): string` | Resolves IP from `HTTP_CF_CONNECTING_IP`, `HTTP_X_FORWARDED_FOR`, `REMOTE_ADDR`, strips `::ffff:`. |
| | `getForwardedFor(): ?string` | Returns truncated `HTTP_X_FORWARDED_FOR` header (max 255 chars). |
| | `parseDeviceInfo(?string $userAgent = null): string` | Parses User-Agent into `"DeviceType • OS • Browser"`. |
| | `resolveIpLocation(string $ip, ?string $tzHint = null, bool $allowNetwork = false): string` | Detects private/localhost IPs; optionally queries `ip-api.com` (cached in `sys_get_temp_dir()/shreeji_geo`). |
| | `clean(string $val): string` | Sanitizes input via `htmlspecialchars(strip_tags(trim($val)))`. |
| | `requireLogin(): void` | Enforces authenticated session; refreshes `$_SESSION['user']` & `last_seen_*` every 60s. |
| | `requireRole(string $role): void` | Enforces login + specific role (`'admin'`), returning 403 or redirecting to `dashboard.php`. |
| | `csrfToken(): string` | Generates/returns 32-byte hex `$_SESSION['csrf_token']`. |
| | `verifyCsrf(?string $bodyToken = null): void` | Constant-time (`hash_equals`) validation of CSRF token across header, JSON body, or POST. |
| | `rateLimitCheck(string $identifier, int $maxHits, int $windowSec): void` | Persistent file-locked (`flock`) sliding-window rate limiter in `sys_get_temp_dir()/shreeji_rl`. |
| `includes/schema.php` | `createTableWithFkFallback(PDO $db, string $sqlWithFk, string $sqlWithoutFk): void` | Executes DDL with FK constraint, falling back to non-FK DDL if engine/table forbids it. |
| | `ensureAdminSchema(PDO $db): void` | Idempotently adds tracking columns on `users`, creates/alters `audit_logs` and `certificate_versions`; caches completion via lockfile & session flag. |
| `includes/audit.php` | `resolveAuditUserLabel(PDO $db, ?int $userId): ?string` | Formats `"#ID Name (phone/email)"` from session or DB. |
| | `logAudit(?int $userId, string $action, ...): void` | Inserts full actor, IP, device, location, entity, summary, and JSON details into `audit_logs`. |
| | `captureCertificateSnapshot(PDO $db, int $certId): ?array` | Captures `certificates` row + `ctm_readings` + `cube_serials` arrays. |
| | `saveCertificateVersion(PDO $db, int $certId, string $eventType, ?int $userId = null, ?array $preCapturedSnapshot = null): ?int` | Saves full snapshot JSON to `certificate_versions` before update/delete/rollback. |
| | `logCertificateAudit(PDO $db, int $certId, string $action, ?int $userId, ?array $snapshot = null): void` | Writes to legacy `certificate_audit_log` and delegates to `logAudit()`. |
| `includes/cloudinary.php` | `cloudinaryUpload(string $filePathOrData, string $publicId, bool $isRawData = false, string $folderPath = 'shreeji_certificates'): array` | Generates SHA-1 Cloudinary signature and POSTs multipart PDF via `file_get_contents` or `cloudinaryCurl()`. |
| | `cloudinaryCurl(...)` | `CURLFile`-based upload fallback. |
| | `cloudinaryDelete(string $publicId): bool` | Calls Cloudinary `/image/destroy` endpoint. |
| `includes/master_instruments.php` | `initMasterInstrumentsTable(): void` | Creates `master_instruments` table if missing and seeds 8 default standards. |
| | `getMasterInstruments(): array` | Returns slug-indexed dictionary of master instruments with caliper/thermometer alias resolution. |
| | `getMasterInstrument(string $slug): ?array` | Fetches a single master instrument record resolving aliases (`vernier_caliper`, `digital_thermo`, etc.). |
| | `checkMasterInstrumentsExpiration(int $daysThreshold = 60): array` | Parses `DD/MM/YYYY` or `YYYY-MM-DD` due dates and returns expired or soon-expiring instruments. |
| `includes/error_page.php` | `resolveErrorHomeUrl(): string` | Computes root/subfolder path to `index.php`. |
| | `renderErrorPage(string $title, string $message, ?Throwable $exception = null, int $statusCode = 500): void` | Renders JSON error for APIs or styled HTML retry page for browsers. |

### 8.2 API Endpoints (`api/*.php`)

| Endpoint | Method | Auth / CSRF | Parameters / Payload | Behavior & Tables Touched |
| :--- | :--- | :--- | :--- | :--- |
| `api/auth.php` | `GET`/`POST` | Public (`login`/`check`); Session (`logout`) / CSRF on `login` | `?action=login\|logout\|check`; JSON `{phone, password, timezone, csrf_token}` | Authenticates `users`, enforces IP rate limit (5/15m), updates `last_login_*`, logs to `audit_logs`. |
| `api/save_certificates.php` | `POST` | `requireLogin()` / `verifyCsrf()` | JSON or FormData: `cert_id`, `instrument_type`, `party_name`, `site_location`, `calibration_date`, `next_due_date`, scalar specs, `cube_serials`, `ctm_readings`, `pdf_base64`/`pdf_file`, `form_data` | Auto-increments `certificate_counter`, upserts `parties`, uploads PDF to Cloudinary, snapshots `certificate_versions`, inserts/updates `certificates`, `ctm_readings`, `cube_serials`, logs audit. |
| `api/get_certificate.php` | `GET` | `requireLogin()` | `?id=<certId>` | Reads `certificates` + `instrument_types`, `ctm_readings`, `cube_serials`, decoded `form_data`. |
| `api/delete_certificate.php` | `POST` | `requireLogin()` / `verifyCsrf()` | JSON/POST `{certificate_id\|id, csrf_token}` | Snapshots `certificate_versions` (`before_delete`), deletes from `certificates` (cascades children), logs `CERT_DELETE` in `audit_logs`. |
| `api/get_filtered_certificates.php` | `GET` | `requireLogin()` | `?period`, `date_val`, `instrument_type_id`, `party_id`, `location`, `due_status` | Returns all matching `certificates` joined with `instrument_types` (unpaginated) for bulk dashboard exports. |
| `api/get_next_certificate_number.php` | `GET` | `requireLogin()` / Rate limit 120/m | `?instrument_type=<slug>` | Reads `instrument_types` & `certificate_counter` to preview next `{PREFIX}-{YY}{MM}{NN}` without mutating DB. |
| `api/get_parties_try.php` | `GET` | `requireLogin()` / Rate limit 120/m | Optional `?q=<search>` | Unions distinct `(party_name, site_location)` from `certificates` and `(name, address)` from `parties`. |
| `api/get_cloudinary_signature.php` | `GET`/`POST` | `requireLogin()` | None | Signs `folder=shreeji_certificates/combined` + `timestamp` with `CLOUDINARY_API_SECRET`. |
| `api/upload_combined_pdf.php` | `POST` | `requireLogin()` / `verifyCsrf()` | JSON `{pdf_base64, csrf_token}` | Validates `%PDF` magic bytes and uploads merged PDF via `cloudinaryUpload()`. |
| `api/proxy_pdf.php` | `GET` | `requireLogin()` | `?url=<url>` | Streams local `uploads/` or whitelisted hosts (`res.cloudinary.com`, `cloudinary.com`, `APP_URL` host), validates `%PDF`, falls back to HTTP 302 redirect. |
| `api/verify_certificate.php` | `POST` | Public / Rate limit 15/15m + CAPTCHA | JSON `{cert_number, captcha_answer}` | Validates session math CAPTCHA and returns certificate validity status & PDF URL. |
| `api/contact.php` | `GET`/`POST` | `?action=stats` requires login; `POST` uses `verifyCsrf()` + rate limit 5/hr | JSON `{name, email, subject, message, csrf_token}` | `stats` aggregates `certificates` & `parties`; `POST` inserts into `contact_messages` and logs audit. |
| `api/admin.php` | `GET`/`POST` | `requireRole('admin')` / `verifyCsrf()` on POST | `?action=overview\|audit_logs\|versions\|rollback_version\|certificates\|delete_certificate\|users\|create_user\|update_user\|reset_user_password\|delete_user\|backup_export` | Full admin observability, CSV/GZIP exports, version rollback/restore, certificate deletion, and user CRUD. |

### 8.3 JavaScript Functions & Global Objects

#### `assets/js/app.js`
- **`Loader`**: `{ init(), show(msg), success(msg, autoHideMs), error(msg, autoHideMs), hide() }` — Controls `#loaderOverlay` spinner and animated SVG checkmark.
- **`Toast`**: `{ show(msg, type, duration), success(), error(), warn(), info() }` — Floating toast notifications.
- **`generateQRDataURLSync(text, pixelSize = 128)`** / **`addQRCodeToPDF(doc, certNumber)`**: Renders QR code via hidden `QRCode` DOM element to PNG data URL and places it at `(8, 233, 19, 19)` mm on every PDF page.
- **`INSTRUMENT_LABELS`** & **`buildCloudinaryPdfUrl(certNumber, instrSlug, partyName, siteLocation)`**: Client-side mirror of Cloudinary path builder.
- **`UnsavedTracker`**: `{ init(formId, bannerId), markSaved(), update() }` — Attaches `beforeunload` warning when unsaved.
- **`calcNextDate(fromId, toId)`**, **`setTodayDate(id)`**: Date calculation helpers (`+1 year - 1 day`).
- **`savePDFBlob(blob, filename)`**: Uses File System Access API (`showSaveFilePicker`) on desktop or `<a download>` fallback.
- **`uploadToCloudinary(pdfBlob, certNumber)`**, **`saveCertificateToDB(payload, pdfBlob, certNumber)`**: Client upload/save helpers.
- **`imgToB64(url)`**, **`getImg(url)`** (cached in `ImgCache`), **`addLetterhead(doc)`**: Image-to-Base64 canvas converters.
- **`toggleDock()`**, **`toggleNav()`**, **`initCardSearch()`**.

#### `assets/js/general-v3.js`
- **`applyLetterhead(doc)`**: Loads `../assets/images/{header,footer,stamp,sign}.jpeg` via `getImg()` and stamps them on every page.
- **`window.addQRCodeToPDF(doc, certNumber)`**: Places QR at `(8, 238, 19, 19)` mm on every page.
- **`window.toggleCertNoAsSerial(checkboxElem)`** & **`initCertNoAsSerial()`**: Syncs `#serialNo` to `#certificateNumber` when `#useCertNoAsSerial` is checked.
- **`safeGetFormDetails()`** & **`safeAddCertificateDetails(doc, details)`** & **`drawFallbackCertificateContent(doc, details)`**: Safe wrappers calling each template's `getFormDetails()` / `addCertificateDetails()`, with a generic fallback renderer if missing.
- **`window.isPdfSaved()`** & **`updateDockState()`**: Locks/unlocks `[data-requires-save]` dock buttons and notifies parent iframe (`window.parent.notifyIframeChange()`).
- **`goBackOrPromptSave()`**, **`calculateNextDate()`**, **`showLoader()`**, **`showLoaderProgress()`**, **`hideLoader()`**, **`showLoaderSuccess()`**.
- **`preview()`**: Validates form, builds full PDF, opens `showGlobalPreviewModal()`.
- **`printBlankCertificate()`**: Validates form, builds PDF *without* `applyLetterhead()`, opens new tab and triggers `window.print()`.
- **`sharePDF()`**: Builds full PDF and invokes Web Share API (`navigator.share({ files })`) or opens PDF tab.
- **`generatePDF()`** / **`generatePDFblankpg()`** / **`savePDFWithLocation()`**: Direct PDF download helpers.
- **`collectCertFormData()`**, **`getCertFormFingerprint()`**, **`formatCertTimestamp()`**, **`updateCertificateTimestampsUI()`**.
- **`prefillForm()`**: Fetches next cert number (new) or `api/get_certificate.php` (edit), populates DOM, triggers template hooks (`showInputBoxes`, `updateSubSizes`, `restoreSievesState`, `generateSerialInputs`, `generateInfoSticker`).
- **Save Handler (`#uploadBtn` click)**: Performs fingerprint no-op check, builds Base64 PDF, POSTs to `api/save_certificates.php`, updates URL/dock/timestamps, and dispatches `iframeSaveSuccess` / `iframeSaveError` when embedded.
- **`deleteCertificate(certId, certNumber, callback)`**: Confirms and calls `POST api/delete_certificate.php`.

#### `assets/js/master-instruments.js` & `includes/header.php`
- **`window.getMasterDetails(slug)`**: Resolves aliases (`vernier_caliper` / `digital_caliper` / `caliper` / `vernier` → `digital_vernier_caliper`; `digital_thermo` → `standard_thermometer`) against `window.MASTER_INSTRUMENTS` (injected from DB in `header.php`), falling back to hardcoded defaults.
- **`window.showGlobalPreviewModal(pdfUrl, onConfirmSave)`** & **`window.closeGlobalPreviewModal()`** (in `header.php`): Full-screen PDF preview iframe modal with optional `Confirm & Save All` callback.
- **Global Party Autocomplete** (in `header.php`): Fetches `api/get_parties_try.php`, debounces input (280 ms), supports keyboard navigation (`ArrowUp`/`ArrowDown`/`Enter`/`Escape`) and mobile touch selection.

#### `create_certificate.php` (Batch Orchestrator Functions)
- `incrementCertificateNo(no)`, `getUniqueCertificateNumber(slug, baseNumber, currentWindow)`, `resequenceCertificateNumbers()`
- `addInstrumentFormCard(slug, label)`, `syncInstrumentSelectItemUI()`, `updateSelectedInstrumentsSummary()`, `clearInstrumentSelections()`, `removeInstrument(uniqueId)`
- `updateGlobalActionsState()`, `checkAllCertificatesSaved()`, `updateBatchActionsLock()`, `window.notifyIframeChange()`
- `validateAllForms()`, `generateUnifiedPDF(includeLetterhead)`, `previewAllCertificates()`, `printAllCertificates()`, `shareUnifiedPDF()`, `saveIframePromise(iframe)`, `saveAllCertificates(forceSave)`
- `toggleMoreActionsDropdown(uniqueId)`, `triggerIframeAction(iframeId, action)`, `initEmbeddedIframe(iframeId)`, `syncAllIframes()`, `syncSingleIframe(...)`, `calculateParentNextDate()`

#### `dashboard.php` (Bulk & Chart Functions)
- `fetchFilteredCertificatesData()`, `getCombinedPDFBlob(includeLetterhead)`, `previewFilteredPDF()`, `exportCombinedPDF()`, `printCombinedPDF()`, `shareCombinedPDF()`, `generateCombinedStickers()`, `onPartyChange()`

### 8.4 The 25 Instrument Certificate Templates (`certificates/*.php`)

Every template includes `includes/header.php`, `includes/certificate_dock.php`, `includes/certificate_loader.php`, `assets/js/general-v3.js`, and `includes/footer.php`, and implements `window.INSTRUMENT_SLUG`, `getFormDetails()`, `addCertificateDetails(doc, details)`, `generateInfoSticker()`, and `downloadSticker()`:

| Slug | File | Notable Template Features / Integrations |
| :--- | :--- | :--- |
| `aggregate_impact` | `certificates/aggregate_impact.php` | Single-page dimensional & weight calibration |
| `autolevel` | `certificates/autolevel.php` | Optical instrument (`make`, `modelNo`, `serialNo`) |
| `cone_penetro` | `certificates/cone_penetro.php` | Cone penetrometer calibration |
| `core_cutter` | `certificates/core_cutter.php` | Core cutter dimensional/weight calibration |
| `ctm` | `certificates/ctm.php` | Proving ring selector (`1000KN`, `2000KN`, `2000KN new`) + `showInputBoxes()` |
| `cube_mould` | `certificates/cube_mould.php` | Multi-page PDF (`10` moulds/page via `autoTable`), `prepareImages()`, auto-incrementing ref no per page |
| `digital_thermo` | `certificates/digital_thermo.php` | Digital thermometer (`make`, `capacity`) |
| `elongation` | `certificates/elongation.php` | Uses `getMasterDetails('digital_vernier_caliper')` for master traceability |
| `flakness` | `certificates/flakness.php` | Uses `getMasterDetails('digital_vernier_caliper')` for master traceability |
| `general` | `certificates/general.php` | Custom equipment name (`equipmentType`), `make`, `serialNo`, `capacity` |
| `hydrometer` | `certificates/hydrometer.php` | Hydrometer calibration |
| `isi_cube` | `certificates/isi_cube.php` | Dynamic `generateSerialInputs()` per quantity + `prepareImages()` + `cube_serials` |
| `measuring_cyl` | `certificates/measuring_cyl.php` | Measuring cylinder (`size`) |
| `oven` | `certificates/oven.php` | Uses `getMasterDetails('digital_thermo')` for master traceability |
| `ph_meter` | `certificates/ph_meter.php` | pH meter calibration |
| `pycnometer` | `certificates/pycnometer.php` | Pycnometer bottle calibration |
| `rapid_moisture` | `certificates/rapid_moisture.php` | Rapid moisture meter (`make`, `serialNo`) |
| `sand_pouring` | `certificates/sand_pouring.php` | Sand pouring cylinder (`size`) |
| `sieves` | `certificates/sieves.php` | Multi-page sieve set (`updateSubSizes()`, `restoreSievesState()`) + `getMasterDetails('digital_vernier_caliper')` |
| `slumcone` | `certificates/slumcone.php` | Slump cone calibration |
| `total_station` | `certificates/total_station.php` | Electronic total station (`make`, `modelNo`, `serialNo`) |
| `vernier_caliper` | `certificates/vernier_caliper.php` | Vernier caliper (`make`, `size`) |
| `water_bath` | `certificates/water_bath.php` | Water bath (`make`, `capacity`) |
| `weigh_batcher` | `certificates/weigh_batcher.php` | Weigh batcher (`make`, `serialNo`, `capacity`) |
| `weight_balance` | `certificates/weight_balance.php` | Weight balance (`make`, `serialNo`, `capacity`) |

---

## 9. Verified Implementation Notes & Caveats

These observations were verified directly in the source files:

1. **CSRF Token Missing on `contact.php` & `settings.php` Forms:**
   - `api/contact.php` calls `verifyCsrf($body['csrf_token'] ?? null)`, whereas `contact.php` sends `POST` JSON `{ name, email, subject, message }` without `csrf_token` or `X-CSRF-Token`.
   - `settings.php` handles `change_password` and `upload_images` POSTs without calling `verifyCsrf()`, and `add_instrument.php` also processes POST without `verifyCsrf()`.
2. **File Naming vs. Docblock Comments:**
   - The save endpoint file is `api/save_certificates.php` (plural), though its header comment states `/api/save_certificate.php`. All active JS callers use `save_certificates.php`.
3. **Deprecated Offline Storage Module:**
   - `assets/js/offline_storage.js` is deprecated (`// This file has been deprecated...`). However, `settings.php` still displays the "Offline Saving & Sync" card (`#btnSettingsFolderPick`, `#localStorageStatus`) and `create_certificate.php` retains the commented-out directory picker code.
4. **CTM Readings Storage Path:**
   - `api/save_certificates.php` and `api/admin.php` support relational `ctm_readings` rows, and `certificates/ctm.php` stores reading inputs (`i1..i10`, `i21..i210`, `i31..i310`) inside `form_data` JSON (without sending a separate `ctm_readings` array in `general-v3.js`).
5. **Duplicate `shareCombinedPDF()` in `dashboard.php`:**
   - `dashboard.php` defines `async function shareCombinedPDF()` twice (lines 862 and 1000); the second declaration overrides the first and invokes `getCombinedPDFBlob()` with its default `includeLetterhead = true`.
6. **Hard Delete vs. Versioned Snapshot:**
   - `migration 001` added `certificates.deleted_at` for soft deletes, while active deletion (`api/delete_certificate.php` and `api/admin.php?action=delete_certificate`) performs a `saveCertificateVersion(..., 'before_delete')` snapshot followed by a hard `DELETE FROM certificates`. Queries in `index.php`, `dashboard.php`, `due_near.php`, and `verify.php` therefore do not need `WHERE deleted_at IS NULL`.
