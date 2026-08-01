# Phase 26 — Production Deployment Plan

**Date:** 2026-07-23
**Status:** PLANNING — Awaiting user confirmation before execution

---

## Audit Summary — Issues Found

| # | Category | Issue | Severity | File |
|---|----------|-------|----------|------|
| 1 | Security | **No `.gitignore` file** — `.env`, `uploads/`, build artifacts could be committed to Git | CRITICAL | (missing) |
| 2 | Security | **Admin DB hardcoded credentials** — `admin/config/database.php` hardcodes `root`/empty password | CRITICAL | `admin/config/database.php:10-11` |
| 3 | Security | **Wildcard CORS in `api/config/cors.php`** — old file still has `Access-Control-Allow-Origin: *` | HIGH | `api/config/cors.php:3` |
| 4 | Security | **Admin `cookie_secure` disabled** — HTTPS session cookie not enforced | HIGH | `admin/auth/login.php:14` |
| 5 | Security | **Admin `actions.php` uses wrong table** — queries `settings` table instead of `platform_settings` | HIGH | `admin/api/actions.php:131` |
| 6 | Flutter | **11 debug `print()` statements** in production code across all 3 apps | MEDIUM | `mobile/*/lib/services/api_service.dart` |
| 7 | Flutter | **No `android/` or `ios/` directories** — need `flutter create` for platform configs | HIGH | `mobile/*/` |
| 8 | Config | **`api/config/app.php` hardcodes `UPLOAD_PATH`** — ignores env `UPLOAD_PATH` | MEDIUM | `api/config/app.php:30` |
| 9 | Config | **No production server config** — no Nginx/Apache virtual host configs | MEDIUM | (missing) |
| 10 | Config | **No error logging config** — no `php.ini` production overrides or log rotation | MEDIUM | (missing) |
| 11 | Config | **No backup scripts** — no automated database backup strategy | MEDIUM | (missing) |
| 12 | Cleanup | **Old `api/index.php`** — monolithic router still on disk | LOW | `api/index.php` |

---

## Deployment Plan — Step by Step

### STEP 1: Security Fixes (Must do first)

#### 1A. Create `.gitignore`
```
# Environment
.env

# Uploads (user data, never commit)
api/uploads/properties/*
api/uploads/profiles/*
api/uploads/certificates/*
api/uploads/emergency/*
!api/uploads/.htaccess
!api/uploads/verification/.htaccess
!api/uploads/verification/.htaccess

# PHP
api/vendor/
composer.lock

# Flutter
mobile/*/build/
mobile/*/.dart_tool/
mobile/*/.flutter-plugins*
mobile/*/android/
mobile/*/ios/
mobile/*/macos/
mobile/*/linux/
mobile/*/web/
mobile/*/windows/

# IDE
.vscode/
.idea/
*.swp
*.swo

# OS
.DS_Store
Thumbs.db

# Rate limit files
/tmp/
```

#### 1B. Fix admin DB credentials → use env
- Edit `admin/config/database.php` to load `.env` values like the API does
- Remove hardcoded `root`/empty password
- Use `env('DB_HOST')`, `env('DB_USERNAME')`, `env('DB_PASSWORD')`

#### 1C. Fix `api/config/cors.php` (old file)
- Remove or redirect `api/config/cors.php` — the actual CORS logic is in `api/middleware/cors.php` which is already correct
- Delete the old `api/config/cors.php` or make it `require_once` the middleware

#### 1D. Enable HTTPS session cookie for admin
- Uncomment `ini_set('session.cookie_secure', 1);` in both `admin/auth/login.php` and `admin/auth/check_auth.php`
- Only enable when HTTPS is confirmed

#### 1E. Fix `admin/api/actions.php` wrong table name
- Line 131: Change `settings` to `platform_settings`

#### 1F. Fix `api/config/app.php` upload path
- Change `UPLOAD_PATH` to use `env('UPLOAD_PATH', ...)` instead of hardcoded path

---

### STEP 2: Server Configuration

#### 2A. Production `php.ini` overrides
Create `api/php-production.ini`:
```ini
expose_php = Off
display_errors = Off
log_errors = On
error_log = /var/log/stayrent/php-error.log
max_execution_time = 30
memory_limit = 256M
upload_max_filesize = 10M
post_max_size = 12M
session.cookie_httponly = 1
session.cookie_secure = 1
session.cookie_samesite = Strict
session.use_strict_mode = 1
```

#### 2B. Apache virtual host config
Create `deploy/apache/stayrent-api.conf`:
```apache
<VirtualHost *:443>
    ServerName api.stayrent.com
    DocumentRoot /var/www/stayrent

    SSLEngine on
    SSLCertificateFile /etc/letsencrypt/live/api.stayrent.com/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/api.stayrent.com/privkey.pem

    # API endpoints
    <Directory /var/www/stayrent/api>
        AllowOverride All
        Require all granted

        # Block direct access to sensitive files
        <FilesMatch "\.(env|ini|md)$">
            Require all denied
        </FilesMatch>
    </Directory>

    # Block uploads .htaccess enforcement
    <Directory /var/www/stayrent/api/uploads>
        AllowOverride All
        Require all granted
    </Directory>

    # Admin panel — restrict by IP in production
    <Directory /var/www/stayrent/admin>
        AllowOverride All
        Require ip 127.0.0.1
        # Add your office/VPN IPs here:
        # Require ip 103.x.x.x
    </Directory>

    # Website
    <Directory /var/www/stayrent/website>
        AllowOverride All
        Require all granted
    </Directory>

    # Redirect HTTP to HTTPS
    ErrorLog /var/log/stayrent/error.log
    CustomLog /var/log/stayrent/access.log combined
</VirtualHost>

<VirtualHost *:80>
    ServerName api.stayrent.com
    Redirect permanent / https://api.stayrent.com/
</VirtualHost>
```

#### 2C. Nginx alternative config
Create `deploy/nginx/stayrent.conf` (for users preferring Nginx).

#### 2D. SSL with Let's Encrypt
```bash
sudo certbot --nginx -d api.stayrent.com -d stayrent.com -d admin.stayrent.com
```

---

### STEP 3: Production Environment

#### 3A. Create production `.env`
```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.stayrent.com

DB_HOST=localhost
DB_PORT=3306
DB_NAME=stayrent_prod
DB_USERNAME=stayrent_app
DB_PASSWORD=<generate-strong-password>
DB_CHARSET=utf8mb4

JWT_SECRET=<php -r "echo bin2hex(random_bytes(32));">
JWT_EXPIRY=86400
JWT_ISSUER=stayrent-api

UPLOAD_PATH=/var/www/stayrent/api/uploads
MAX_UPLOAD_SIZE=10485760
```

#### 3B. Create production database user
```sql
CREATE USER 'stayrent_app'@'localhost' IDENTIFIED BY '<strong-password>';
GRANT SELECT, INSERT, UPDATE, DELETE ON stayrent_prod.* TO 'stayrent_app'@'localhost';
FLUSH PRIVILEGES;
```

#### 3C. Set file permissions
```bash
# Upload directories — writable by web server
chown -R www-data:www-data /var/www/stayrent/api/uploads
chmod -R 775 /var/www/stayrent/api/uploads

# .env file — read-only by web server
chmod 400 /var/www/stayrent/.env
chown www-data:www-data /var/www/stayrent/.env

# Source code — read-only
find /var/www/stayrent -type f -exec chmod 644 {} \;
find /var/www/stayrent -type d -exec chmod 755 {} \;
```

---

### STEP 4: Database Deployment

#### 4A. Export production schema
```bash
mysqldump -u root stayrent --no-data --routines --triggers > schema_only.sql
mysqldump -u root stayrent --no-create-info --ignore-table=stayrent.jwt_tokens --ignore-table=stayrent.password_resets > seed_data.sql
```

#### 4B. Import to production
```bash
mysql -u root stayrent_prod < schema_only.sql
mysql -u root stayrent_prod < seed_data.sql
```

#### 4C. Verify indexes
```sql
SHOW INDEX FROM properties;
SHOW INDEX FROM reviews;
SHOW INDEX FROM conversations;
-- Verify FULLTEXT index exists on (title, address, city)
```

---

### STEP 5: Deploy Backend API

#### 5A. Copy files to server
```bash
# Exclude .env (create fresh on server)
rsync -avz --exclude='.env' --exclude='uploads/*' \
  /local/stayrent/ user@server:/var/www/stayrent/
```

#### 5B. Create production `.env` on server
```bash
ssh user@server
cd /var/www/stayrent
cp .env.example .env
nano .env  # Fill in production values
```

#### 5C. Enable PHP extensions
```bash
sudo apt install php8.3-mysql php8.3-mbstring php8.3-json php8.3-curl php8.3-gd php8.3-intl
```

#### 5D. Test API
```bash
curl https://api.stayrent.com/api/health.php
curl https://api.stayrent.com/api/properties/featured.php
curl https://api.stayrent.com/api/services/categories.php
```

---

### STEP 6: Deploy Admin Dashboard

#### 6A. Deploy files
Same rsync as API — admin panel lives in same document root.

#### 6B. Restrict admin access by IP
Edit Apache config to add office/VPN IPs to the `Require ip` directive.

#### 6C. Change admin password
```sql
UPDATE users SET password_hash = '$2y$12$<new-hash>' WHERE email = 'admin@stayrent.com';
```

#### 6D. Test admin login
Navigate to `https://admin.stayrent.com/admin/auth/login.php`

---

### STEP 7: Deploy Website

#### 7A. Deploy files
Same rsync — website lives in `website/` directory.

#### 7B. Add `.htaccess` for website
```apache
RewriteEngine On
RewriteCond %{HTTPS} off
RewriteRule ^(.*)$ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
```

---

### STEP 8: Flutter Release Builds

#### 8A. Generate platform projects
```bash
cd mobile/student_app
flutter create . --org com.stayrent --project-name student_app
# Repeat for owner_app and service_provider_app
```

#### 8B. Remove debug prints
Replace all `print()` calls in `api_service.dart` (all 3 apps) with `debugPrint()` wrapped in kDebugMode check, or remove entirely.

#### 8C. Set production API environment
Build with `--dart-define=API_ENV=prod` flag:
```bash
flutter build apk --release --dart-define=API_ENV=prod
```

#### 8D. Android signing
1. Generate keystore: `keytool -genkey -v -keystore stayrent-release.jks -keyalg RSA -keysize 2048 -validity 10000 -alias stayrent`
2. Create `android/key.properties`
3. Configure `android/app/build.gradle` with release signing config

#### 8E. iOS signing
1. Open `ios/Runner.xcworkspace` in Xcode
2. Set team and bundle identifier
3. Configure provisioning profiles

#### 8F. App icons and splash screen
1. Replace placeholder icons in `android/app/src/main/res/` and `ios/Runner/Assets.xcassets/`
2. Use `flutter_launcher_icons` package for consistent icons

---

### STEP 9: Monitoring & Backups

#### 9A. Database backup cron
```bash
# /etc/cron.d/stayrent-backup
0 2 * * * root mysqldump -u stayrent_backup stayrent_prod | gzip > /var/backups/stayrent/stayrent_$(date +\%Y\%m\%d).sql.gz
# Keep 30 days
7 2 * * * root find /var/backups/stayrent -name "*.sql.gz" -mtime +30 -delete
```

#### 9B. PHP error log rotation
```
# /etc/logrotate.d/stayrent
/var/log/stayrent/*.log {
    daily
    missingok
    rotate 30
    compress
    delaycompress
    notifempty
}
```

#### 9C. Health check monitoring
Set up external monitoring (UptimeRobot, etc.) to poll:
```
GET https://api.stayrent.com/api/health.php
Expected: {"success":true,"data":{"status":"healthy"}}
```

---

### STEP 10: Cleanup

#### 10A. Delete old monolithic router
- Remove `api/index.php` (the old single-router file)

#### 10B. Delete old `api/config/cors.php`
- The actual CORS logic is in `api/middleware/cors.php`

#### 10C. Verify no secrets in Git history
```bash
git log --all --oneline -- "*.env"  # Should return nothing
git log --all -p | grep -i "password" | head -20  # Check for leaked passwords
```

---

## File Changes Summary

| File | Action | Description |
|------|--------|-------------|
| `.gitignore` | CREATE | Ignore .env, uploads, Flutter build dirs |
| `admin/config/database.php` | MODIFY | Use env() for DB credentials |
| `api/config/cors.php` | DELETE | Duplicate of middleware/cors.php |
| `api/config/app.php` | MODIFY | Use env() for UPLOAD_PATH |
| `admin/auth/login.php` | MODIFY | Uncomment cookie_secure |
| `admin/auth/check_auth.php` | MODIFY | Add cookie_secure |
| `admin/api/actions.php` | MODIFY | Fix `settings` → `platform_settings` |
| `mobile/*/lib/services/api_service.dart` | MODIFY | Remove debug print() statements |
| `deploy/apache/stayrent-api.conf` | CREATE | Apache virtual host |
| `deploy/nginx/stayrent.conf` | CREATE | Nginx server block |
| `api/php-production.ini` | CREATE | Production PHP settings |
| `deploy/backup.sh` | CREATE | Database backup script |
| `deploy/restore.sh` | CREATE | Database restore script |
| `api/index.php` | DELETE | Old monolithic router |

---

## Execution Order

1. **Security fixes** (Steps 1A–1F) — code changes, no deployment
2. **Flutter cleanup** (Step 8B) — remove debug prints
3. **Create deployment configs** (Steps 2A–2C, 9A–9C)
4. **Export schema** (Step 4A)
5. **Server setup** (Steps 3A–3C, 5A–5C)
6. **Deploy & verify** (Steps 5D, 6C–6D, 7B)
7. **Flutter builds** (Steps 8A–8F)

---

## Waiting For

**Please confirm which steps you'd like me to execute.** I will:
- Only make code-level changes (security fixes, cleanup) unless you specify server details
- Create all deployment config files locally
- NOT deploy to any remote server (no SSH, no rsync)
- Wait for your server details before any deployment steps

Which steps should I execute now?
