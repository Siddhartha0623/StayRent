# StayRent — Phase 24: Security Audit Report

**Date:** July 23, 2026
**Scope:** Full backend API, admin dashboard, Flutter mobile apps
**Methodology:** Manual code review of all PHP endpoints, helpers, middleware, config, admin pages, and Flutter constants
**Total files reviewed:** 40+ PHP files, 3 Flutter apps, admin panel

---

## Summary

| Severity | Count | Status |
|----------|-------|--------|
| CRITICAL | 4 | Must fix before production |
| HIGH | 6 | Should fix before production |
| MEDIUM | 5 | Fix before public launch |
| LOW | 3 | Best practice improvements |
| **TOTAL** | **18** | |

---

## CRITICAL Findings

### C1. Hardcoded JWT Secret
**File:** `api/config/app.php:25`
**Issue:** JWT signing key is hardcoded in source code:
```php
define('JWT_SECRET', 'stayrent_jwt_secret_k3y_2024_pr0duction_r3ady');
```
**Risk:** Anyone with repo access can forge JWT tokens for any user, including admins.
**Fix:** Read from environment variable: `define('JWT_SECRET', getenv('JWT_SECRET'));`

---

### C2. Government Documents Publicly Accessible
**File:** `api/owner/verify.php:59-60`
**Issue:** Owner verification documents (Aadhaar, ownership proof, police verification) are saved to `uploads/verification/` and accessible via public URL `/api/uploads/verification/{user_id}_gov_id_{timestamp}.jpg`. No access control on the uploads directory.
**Risk:** Attackers can enumerate and download sensitive government ID documents for all verified owners by guessing `{user_id}` and `{timestamp}`.
**Fix:**
1. Store documents outside web root
2. Add `.htaccess` / nginx rule to deny direct access to `uploads/verification/`
3. Serve documents via a PHP proxy that checks authentication + ownership

---

### C3. No Rate Limiting (Brute Force)
**File:** All API endpoints — no rate limiting middleware exists
**Issue:** No throttling on login, registration, password change, or any other endpoint.
**Risk:** Automated brute force attacks on login (`auth/login.php`), account enumeration via registration, credential stuffing.
**Fix:** Add rate limiting middleware (e.g., max 5 login attempts per minute per IP, 3 password changes per hour per user).

---

### C4. Database Uses Root With No Password
**File:** `api/config/database.php:24-25`
**Issue:**
```php
private string $username = 'root';
private string $password = '';
```
**Risk:** If the server is compromised, attacker has full database admin access. SQL injection in any one endpoint would give full DB control.
**Fix:** Create a dedicated `stayrent_app` user with only `SELECT, INSERT, UPDATE, DELETE` on `stayrent` database. Read credentials from environment.

---

## HIGH Findings

### H1. Profile Photo Upload — Client-Controlled MIME Type
**File:** `api/users/profile-photo.php:39`
**Issue:** Validates MIME type using `$file['type']` (from `$_FILES`, client-controlled) instead of server-side `finfo()`:
```php
if (!in_array($file['type'], $allowedTypes)) { // VULNERABLE
```
Compare with `helpers/upload.php:48-50` which correctly uses:
```php
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mimeType = $finfo->file($file['tmp_name']);
```
**Risk:** Attacker can upload a PHP webshell by setting `Content-Type: image/jpeg` in the upload request.
**Fix:** Replace `$file['type']` check with `finfo(FILEINFO_MIME_TYPE)` server-side check. Or use `handleFileUpload()` instead of custom upload logic.

---

### H2. No CSRF Protection on Admin Panel
**File:** `admin/api/actions.php`, all `admin/pages/*.php` forms
**Issue:** Admin panel uses session-based auth but no CSRF tokens on any form or AJAX action. `actions.php` accepts POST from any origin.
**Risk:** An attacker can craft a malicious page that auto-submits requests (e.g., delete users, approve properties) when an admin visits it.
**Fix:**
1. Generate CSRF token on session start: `$_SESSION['csrf_token'] = bin2hex(random_bytes(32));`
2. Include token in all forms as hidden field
3. Validate token in `actions.php` before processing

---

### H3. Wildcard CORS with Credentials
**File:** `api/config/app.php:52` + `api/middleware/cors.php:21,29`
**Issue:** `app.php` unconditionally sets `Access-Control-Allow-Origin: *`, then `cors.php` sets `Access-Control-Allow-Credentials: true`. Browsers reject `*` with credentials, but in development mode `cors.php:21` echoes back any origin. Additionally, both files set CORS headers causing double-header conflicts.
**Risk:** In development mode, any website can make credentialed API requests.
**Fix:**
1. Remove duplicate CORS headers from `app.php` (let `cors.php` handle it)
2. In production, only allow specific origins
3. Never combine `Access-Control-Allow-Origin: *` with `Access-Control-Allow-Credentials: true`

---

### H4. Admin Session Not Hardened
**File:** `admin/auth/login.php:29`, `admin/auth/check_auth.php`
**Issue:**
- No `session_regenerate_id(true)` after login (session fixation risk)
- No `session.cookie_httponly`, `session.cookie_secure`, `session.cookie_samesite` set
- No session timeout / idle timeout
**Risk:** Session fixation attack; session cookie accessible via JavaScript (XSS in any admin page would steal session).
**Fix:**
```php
// At top of login.php, before session_start():
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 1);   // enable in production (HTTPS)
ini_set('session.cookie_samesite', 'Strict');
session_start();
// After successful login:
session_regenerate_id(true);
```

---

### H5. Health Endpoint Leaks Server Information
**File:** `api/health.php`
**Issue:** Unauthenticated endpoint exposes: PHP version, MariaDB version, table count, server software (`$_SERVER['SERVER_SOFTWARE']`), `APP_ENV`, timezone, upload directory writability.
**Risk:** Attackers use this information to identify known vulnerabilities for specific PHP/MariaDB versions.
**Fix:** Either require admin auth, or in production return only `{"status": "healthy"}`.

---

### H6. APP_DEBUG and APP_ENV Hardcoded to Development
**File:** `api/config/app.php:16-17`
**Issue:**
```php
define('APP_ENV', 'development');
define('APP_DEBUG', true);
```
**Risk:** When deployed, full error messages (including SQL errors, file paths, stack traces) are exposed to clients. `config/database.php:47` echoes full PDO exception message when `APP_DEBUG` is true.
**Fix:** Read from environment: `define('APP_DEBUG', getenv('APP_DEBUG') === 'true');`

---

## MEDIUM Findings

### M1. Inconsistent Password Validation
**Files:** `api/helpers/validation.php:52-58` vs `api/auth/register.php:163-173` vs `api/users/change-password.php:29`
**Issue:**
- `validatePassword()` function: Broken — uses `preg_update()` (line 56) which doesn't exist in PHP. Would cause fatal error if called.
- Registration: Requires 8+ chars, uppercase, lowercase, number (no special char required)
- Password change: Requires 8+ chars, uppercase, number, AND special character
- `validateRegistration()` does inline checks instead of calling `validatePassword()`, so registration works despite the broken function.
**Risk:** Inconsistent password strength policy; broken `validatePassword()` function would crash if used by any other code.
**Fix:** Fix `preg_update()` to `preg_match()`, unify password requirements across registration and password change.

---

### M2. Health Endpoint Database Connection Leak
**File:** `api/health.php:36`
**Issue:** Opens a second `mysqli_connect()` connection with hardcoded credentials to get server version:
```php
'mariaDB' => 'MariaDB ' . mysqli_get_server_info(mysqli_connect('localhost', 'root', '', 'stayrent'))
```
**Risk:** Additional DB credentials in source; creates unnecessary DB connection; leaks exact version string.
**Fix:** Use the existing PDO connection: `$pdo->getAttribute(PDO::ATTR_SERVER_VERSION)`.

---

### M3. No Security Headers
**File:** `api/config/app.php` — no security headers set
**Issue:** Missing: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `X-XSS-Protection`, `Strict-Transport-Security`, `Content-Security-Policy`, `Referrer-Policy`.
**Risk:** Clickjacking, MIME sniffing, reflected XSS in older browsers, protocol downgrade attacks.
**Fix:** Add security headers in `config/app.php` or middleware.

---

### M4. Account Enumeration via Registration
**Files:** `api/auth/register.php:67-76`
**Issue:** Registration returns different errors for duplicate email vs duplicate phone:
```
"An account with this email already exists" (409)
"An account with this phone number already exists" (409)
```
**Risk:** Attacker can enumerate which emails and phone numbers are registered.
**Fix:** Return a generic message: "An account with these details already exists."

---

### M5. Admin Panel `admin_logs` Schema Mismatch
**File:** `admin/api/actions.php:18` vs `admin/auth/login.php:34`
**Issue:** `login.php` inserts with columns `(admin_id, action, target_type, target_id, details, ip_address)`, but `actions.php:18` uses `(admin_id, action, target, details, ip_address)` — different column names. One of these will fail with a SQL error.
**Fix:** Align column names to match actual DB schema.

---

## LOW Findings

### L1. UUID Generation Uses `mt_rand()`
**File:** `api/auth/register.php:198-203`
**Issue:** `generateUuid()` uses `mt_rand()` which is not cryptographically secure.
**Fix:** Use `random_int()` instead of `mt_rand()`.

---

### L2. No String Length Validation
**Files:** All `create.php` / `update.php` endpoints
**Issue:** No maximum length validation on text inputs (title, description, address, etc.). An attacker could send megabytes of text in a single field.
**Fix:** Add `validateLength($value, 0, 2000)` or appropriate max for each text field.

---

### L3. `getJsonInput()` Returns Empty Array on Invalid JSON
**File:** `api/helpers/validation.php:124-134`
**Issue:** If JSON decoding fails, returns empty array `[]` instead of `null`. Many endpoints check `$input === null` which would never trigger.
**Fix:** Return `null` when `json_decode` fails and input is not empty.

---

## What's Done Well

| Area | Status |
|------|--------|
| SQL Injection | All queries use PDO prepared statements with native prepares |
| Password Hashing | `password_hash(PASSWORD_BCRYPT, cost=12)` — strong |
| JWT Signature | `hash_equals()` for timing-safe comparison |
| JWT Revocation | Tokens tracked in `jwt_tokens` table, revocable on logout/password change |
| File Upload (`handleFileUpload`) | Server-side MIME check via `finfo()`, extension whitelist, random filenames |
| Admin Panel XSS | All output escaped with `htmlspecialchars()`, JS uses `escapeHtml()` |
| Ownership Checks | Property update/delete verify `owner_id` matches authenticated user |
| Auth Middleware | Proper role-based access control, checks `is_active` flag |
| Login Error Messages | Generic "Invalid email or password" — no account enumeration |
| CORS (middleware) | More restrictive than `app.php` — allows specific origins in production |
| Audit Logging | Admin actions logged to `admin_logs` with IP address |
| Soft Delete | Properties soft-deleted, preserving referential integrity |

---

## Recommended Priority Fix Order

1. **C4** — Change DB credentials (5 min)
2. **C1** — Move JWT_SECRET to env var (5 min)
3. **H1** — Fix profile-photo MIME validation (10 min)
4. **H6** — Move APP_DEBUG/APP_ENV to env vars (5 min)
5. **H5** — Restrict health.php in production (10 min)
6. **H3** — Fix CORS double-header + development bypass (15 min)
7. **H4** — Harden admin sessions (15 min)
8. **C3** — Add rate limiting (30 min)
9. **C2** — Protect upload directory (20 min)
10. **H2** — Add CSRF tokens to admin panel (30 min)
11. **M1** — Fix broken `validatePassword()` (5 min)
12. **M3** — Add security headers (15 min)
13. **M4** — Fix account enumeration (5 min)
14. **M5** — Fix admin_logs schema mismatch (5 min)
15. **M2** — Fix health.php DB connection (5 min)
16. **L1-L3** — Low-priority improvements (15 min total)
