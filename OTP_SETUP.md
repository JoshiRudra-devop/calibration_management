# Email OTP Verification Setup & Deployment Guide

This document describes the Email OTP two-step authentication system implemented for the **Calibration Management System** using **Brevo Transactional Email API (HTTPS)**.

---

## 1. Architecture Overview

### Dual Sign-In Options (`login.php`)
Users can sign in using **either** method independently:
1. **Sign in with Password** (`action=login`) — Enter registered 10-digit phone number + password to sign in directly.
2. **Sign in with OTP** (`action=request_login_otp`) — Enter registered 10-digit phone number; a single-use 6-digit OTP is sent via Brevo to the user's verified email address, and the user completes verification on `verify_otp.php`. Every time a user logs in with OTP after logging out, a fresh OTP is required (no trusted-device skip).

Sessions remain signed in (`session.gc_maxlifetime = 31536000`, 1-year cookie `Max-Age`) until the user manually clicks **Logout**.

### Authentication States
1. **Unauthenticated** — Neither `$_SESSION['user_id']` nor `$_SESSION['otp_pending']` is set. Protected pages redirect to `login.php`; protected APIs return `401 Unauthorized`.
2. **OTP Pending** — `$_SESSION['otp_pending']` is set (`user_id`, `challenge_id`, `masked_email`, `expires_at`), `$_SESSION['user_id']` and `$_SESSION['auth_verified']` remain **unset**. Protected pages redirect to `verify_otp.php`; protected APIs return `401 OTP verification required`.
3. **Fully Authenticated** — `session_regenerate_id(true)` called, `$_SESSION['user_id']` and `$_SESSION['auth_verified'] = true` established, and user redirected by role (`admin` → `admin.php`, `operator` → `dashboard.php`).

### Email Provider Abstraction
- `includes/EmailService.php` defines `EmailProviderInterface` and `EmailService`.
- `includes/BrevoEmailProvider.php` implements `EmailProviderInterface` using PHP `cURL` against Brevo v3 REST API (`https://api.brevo.com/v3/smtp/email`) over HTTPS — compatible with shared hosts (such as InfinityFree) that block outbound SMTP ports (`25`, `465`, `587`).
- Providers can be swapped in `EmailService::createDefaultProvider()` without modifying `api/auth.php` or `includes/OtpService.php`.

---

## 2. Database Changes

Migration file: `migrations/004_otp_authentication.sql`  
Rollback file: `migrations/004_otp_authentication_rollback.sql`

### Tables & Columns Added
1. **`users` columns** (`DEFAULT 0` for verification):
   - `email_verified TINYINT(1) NOT NULL DEFAULT 0`
   - `two_factor_enabled TINYINT(1) NOT NULL DEFAULT 1`
2. **`otp_challenges` table** (all timestamps stored in **UTC**):
   - `id`, `user_id` (`INT UNSIGNED` FK → `users.id` `ON DELETE CASCADE`), `challenge_id` (`CHAR(64)` unique), `email`, `otp_hash` (`CHAR(64)` HMAC-SHA256), `ip_address`, `user_agent`, `expires_at`, `attempts`, `max_attempts`, `last_resent_at`, `resend_count`, `consumed_at`, `invalidated_at`, `created_at`.
3. **`otp_rate_limits` table** (all timestamps stored in **UTC**):
   - `id`, `rl_key` (unique), `hits`, `window_start`, `locked_until`, `updated_at`.

---

## 3. Security Controls Implemented

- **6-digit CSPRNG OTP**: Generated via PHP `random_int(0, 999999)` zero-padded to 6 digits.
- **Keyed Hashing**: `hash_hmac('sha256', "$challengeId|$userId|$otp", OTP_HMAC_SECRET)` — plaintext OTP is never stored or logged.
- **Constant-Time Verification**: `hash_equals()`.
- **Expiry & Attempt Caps**: 5-minute validity (`300s` UTC), single-use, max 5 incorrect attempts per OTP.
- **Atomic Consumption**: InnoDB `SELECT ... FOR UPDATE` inside a transaction prevents simultaneous replay races.
- **Rate Limiting**:
  - Minimum 60-second resend cooldown (`OTP_RESEND_COOLDOWN=60`).
  - Maximum 5 OTP requests per account per 15 minutes (`OTP_MAX_REQUESTS_15M=5`).
  - IP-level request, verification, and login failure limits persisted in `otp_rate_limits`.
- **Previous OTP Invalidation**: Issuing/resending a new OTP invalidates all prior unconsumed challenges for that user.
- **Session & Request Hardening**:
  - `HttpOnly`, `SameSite=Strict`, and `Secure` (on HTTPS) session cookies.
  - `session_regenerate_id(true)` on pending session creation and on OTP completion.
  - CSRF token verification (`verifyCsrf()`) and prepared SQL statements on all queries.
  - Audit logging (`audit_logs`) for `OTP_REQUESTED`, `OTP_RESENT`, `OTP_DELIVERY_FAILED`, `OTP_VERIFY_FAILED`, `OTP_MAX_ATTEMPTS`, `OTP_RATE_LIMITED`, `OTP_VERIFIED`, `OTP_CANCELLED`, and `LOGIN_SUCCESS`.

---

## 4. Brevo Setup Instructions

1. **Create / Sign in to Brevo**: Visit https://www.brevo.com and sign in (free tier allows 300 transactional emails/day).
2. **Verify a Sender Email or Domain**:
   - In Brevo Dashboard, go to **Senders, Domains & Dedicated IPs → Senders**.
   - Click **Add a sender**, enter your sender name (`Calibration Management System`) and sender email address, and complete the verification email link.
   - *(Recommended for production)* Also verify your custom domain with SPF/DKIM DNS records under **Domains** so emails do not land in spam.
3. **Generate a Brevo API Key**:
   - Go to **SMTP & API → API Keys** in Brevo.
   - Click **Generate a new API key**, copy the `xkeysib-...` key immediately.
4. **Configure `.env` (never commit `.env` to Git)**:
   ```ini
   MAIL_PROVIDER=brevo
   BREVO_API_KEY=xkeysib-your-actual-api-key
   MAIL_FROM_EMAIL=your-verified-sender@example.com
   MAIL_FROM_NAME=Calibration Management System
   OTP_HMAC_SECRET=<64-char-random-hex>
   ```
   Generate a secret if needed:
   ```bash
   /Applications/XAMPP/xamppfiles/bin/php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
   ```

---

## 5. Files Created & Modified

### Created
- `migrations/004_otp_authentication.sql`
- `migrations/004_otp_authentication_rollback.sql`
- `includes/EmailService.php`
- `includes/BrevoEmailProvider.php`
- `includes/otp_email_template.php`
- `includes/OtpService.php`
- `verify_otp.php`
- `OTP_SETUP.md`

### Modified
- `.env.example`
- `.env` (local only, gitignored)
- `database.sql`
- `includes/config.php`
- `includes/schema.php`
- `includes/header.php`
- `api/auth.php`
- `api/admin.php`
- `login.php`
- `admin.php`
- `verify.php`

---

## 6. Local Testing Instructions (XAMPP)

1. Ensure Apache and MySQL are running in XAMPP.
2. Confirm `migrations/004_otp_authentication.sql` has been applied to your local DB.
3. Ensure `.env` has `OTP_HMAC_SECRET`, `BREVO_API_KEY`, and `MAIL_FROM_EMAIL` set.
4. Ensure your test user account in `users` has a real email address and `email_verified = 1`.
5. Open `http://localhost/calibration(v3)/login.php`, enter phone + password, verify redirect to `verify_otp.php`, enter the 6-digit OTP from your email, and confirm role-based redirect (`admin.php` or `dashboard.php`).

---

## 7. Production Deployment Checklist

1. **Back up production database** via phpMyAdmin Export before running migrations.
2. **Run migration**: Import `migrations/004_otp_authentication.sql` in phpMyAdmin.
3. **Verify user emails**: Update every active `users` row (`Operator` and `Admin`) with real, monitored email addresses and set `email_verified = 1` ONLY for verified addresses.
4. **Upload updated PHP files** (`includes/`, `api/`, `login.php`, `verify_otp.php`, `admin.php`, `verify.php`) via FTP/File Manager. *(No Composer install required.)*
5. **Configure production `.env`** (ensure `.htaccess` blocks `.env` access, confirm `BREVO_API_KEY`, `MAIL_FROM_EMAIL`, and a unique production `OTP_HMAC_SECRET`).
6. **Verify live login** on HTTPS with a test/admin account and confirm `audit_logs` records OTP and login events without plaintext secrets.
