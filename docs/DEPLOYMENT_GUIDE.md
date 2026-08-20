# StayRent — Deployment Guide

## System Requirements

### Backend (API)
- **PHP**: 8.3+ (tested with 8.3.21)
- **Database**: MariaDB 11.4+ (MySQL 8.0+ compatible)
- **Extensions Required**: PDO, PDO_mysql, json, mbstring, openssl, fileinfo, gd (for image processing)

### Frontend
- **Flutter**: 3.10+ (tested with 3.32.6)
- **Dart**: 3.0+

### Admin Dashboard
- PHP 8.3+ (same server as API)

---

## Quick Start (Local Development)

### 1. Prerequisites

```bash
# Verify PHP
php -v  # Should show 8.3+

# Verify MySQL/MariaDB
mysql --version  # Should show 10.x+ or 11.x+

# Verify Flutter
flutter --version
```

### 2. Database Setup

```bash
# Login to MySQL/MariaDB
mysql -u root -p

# Create database and import schema
mysql -u root -p < database/schema.sql
```

Or manually:
```sql
CREATE DATABASE stayrent CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE stayrent;
SOURCE database/schema.sql;
```

### 3. Configure Database Connection

Edit `api/config/database.php`:

```php
private static $host = 'localhost';
private static $port = 3306;
private static $dbName = 'stayrent';
private static $username = 'root';
private static $password = '';
```

### 4. Create Uploads Directory

```bash
mkdir -p api/uploads/profiles
mkdir -p api/uploads/properties
mkdir -p api/uploads/documents
chmod -R 755 api/uploads/
```

### 5. Start PHP Built-in Server

```bash
cd D:\StayRent
php -S localhost:8000 -t .
```

Or with explicit PHP path:
```bash
C:\php83\php.exe -S localhost:8000 -t D:\StayRent
```

### 6. Verify

```bash
# Health check
curl http://localhost:8000/api/health.php

# Expected response:
# {"success":true,"message":"StayRent API is running","data":{...}}
```

---

## Production Deployment

### Option A: VPS/Dedicated Server (Ubuntu 22.04)

#### Step 1: Install PHP 8.3

```bash
sudo apt update
sudo apt install -y software-properties-common
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y php8.3 php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-gd php8.3-intl php8.3-zip
```

#### Step 2: Install MariaDB

```bash
sudo apt install -y mariadb-server mariadb-client
sudo mysql_secure_installation
```

#### Step 3: Install Nginx

```bash
sudo apt install -y nginx
```

#### Step 4: Configure Nginx

Create `/etc/nginx/sites-available/stayrent`:

```nginx
server {
    listen 80;
    server_name api.stayrent.com;

    root /var/www/stayrent;
    index index.php index.html;

    # API routes
    location /api/ {
        try_files $uri $uri/ =404;
    }

    # Admin dashboard
    location /admin/ {
        try_files $uri $uri/ =404;
    }

    # Website
    location /website/ {
        try_files $uri $uri/ =404;
    }

    # Static uploads
    location /uploads/ {
        expires 30d;
        add_header Cache-Control "public, immutable";
    }

    # PHP processing
    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_read_timeout 300;
    }

    # Security headers
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-XSS-Protection "1; mode=block" always;

    # Deny access to sensitive files
    location ~ /\.ht {
        deny all;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/stayrent /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl reload nginx
```

#### Step 5: Deploy Code

```bash
# Clone repository
cd /var/www
sudo git clone <repo-url> stayrent
sudo chown -R www-data:www-data stayrent

# Set permissions
sudo chmod -R 755 stayrent/api/uploads/
sudo chmod -R 775 stayrent/api/uploads/
```

#### Step 6: SSL (Let's Encrypt)

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d api.stayrent.com -d stayrent.com
```

#### Step 7: Database Setup (Production)

```bash
mysql -u root -p -e "CREATE DATABASE stayrent CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p stayrent < database/schema.sql

# Create application user (recommended)
mysql -u root -p -e "CREATE USER 'stayrent_app'@'localhost' IDENTIFIED BY 'StrongPassword123!';"
mysql -u root -p -e "GRANT ALL PRIVILEGES ON stayrent.* TO 'stayrent_app'@'localhost';"
mysql -u root -p -e "FLUSH PRIVILEGES;"
```

Update `api/config/database.php` with production credentials.

#### Step 8: Apply Incremental Migrations

**Fresh installs** — importing `database/schema.sql` gives you the complete
schema (including all changes from migrations 001–016). No additional migration
step is needed.

```bash
mysql -u root -p stayrent < database/schema.sql
```

**Existing deployments** built from an older `database/schema.sql` must apply
the migration files in `api/database/migrations/` in order:

```bash
for m in api/database/migrations/*.sql; do mysql -u root -p stayrent < "$m"; done
```

> **Note:** Migration 009 uses MariaDB-specific DDL (`ADD COLUMN IF NOT EXISTS`).
> If running MySQL 8.0, skip 009 — `database/schema.sql` already includes the
> required columns. Migrations 001 and 008 are idempotent and can be skipped
> on fresh installs.

Update `api/config/database.php` with production credentials.

#### Step 9: Configure Payments (Razorpay)

StayRent verifies payments server-side. A client-submitted "payment complete"
request is **never** treated as proof of payment in production.

1. Create an account at <https://dashboard.razorpay.com/app/keys> and copy the
   **Key ID** and **Key Secret**.
2. Create a webhook secret and register the endpoint in the Razorpay dashboard
   (**Settings → Webhooks**):

   - URL: `https://<your-api-host>/api/payments/webhook.php`
   - Events: `payment.captured`, `order.paid`, `payment.failed`, `payment.refunded`

3. Set the following in the production `.env` (never commit):

   ```ini
   PAYMENT_DRIVER=razorpay
   RAZORPAY_KEY_ID=rzp_live_xxxxxxxx
   RAZORPAY_KEY_SECRET=<server-side secret>
   RAZORPAY_WEBHOOK_SECRET=<random string used for signature verification>
   RAZORPAY_CURRENCY=INR
   ```

   If `PAYMENT_DRIVER` is not `razorpay` (or a key is missing) the API refuses
   to boot (`api/config/app.php` guard), so a misconfigured deployment fails
   loudly instead of accepting unverified payments.

4. Payment lifecycle: the client calls `POST /api/payments/create-order.php`,
   completes the Razorpay checkout, and the signed `payment.captured` webhook
   verifies order id, amount, currency, user and entity before the order is
   marked paid and the ledger is applied. Replays are idempotent.

---

### Option B: Shared Hosting

1. Upload all files via FTP/SFTP
2. Import `database/schema.sql` via phpMyAdmin
3. Update `api/config/database.php` with hosting credentials
4. Ensure `api/uploads/` directory is writable
5. Point domain to project root

**Note**: PHP's built-in server is NOT available on shared hosting. You'll need to use `.htaccess` rules or host-level configuration.

---

### Option C: Docker

Create `docker-compose.yml`:

```yaml
version: '3.8'

services:
  db:
    image: mariadb:11.4
    environment:
      MYSQL_ROOT_PASSWORD: root_password
      MYSQL_DATABASE: stayrent
      MYSQL_USER: stayrent_user
      MYSQL_PASSWORD: stayrent_password
    volumes:
      - db_data:/var/lib/mysql
      - ./database/schema.sql:/docker-entrypoint-initdb.d/schema.sql
      - ./database/seeds/dev_baseline.sql:/docker-entrypoint-initdb.d/dev_baseline.sql
    ports:
      - "3306:3306"

  php:
    build:
      context: .
      dockerfile: Dockerfile
    ports:
      - "8000:8000"
    depends_on:
      - db
    volumes:
      - .:/var/www/html
    environment:
      DB_HOST: db
      DB_NAME: stayrent
      DB_USER: stayrent_user
      DB_PASS: stayrent_password

volumes:
  db_data:
```

Create `Dockerfile`:

```dockerfile
FROM php:8.3-cli

RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo pdo_mysql gd mbstring

WORKDIR /var/www/html

EXPOSE 8000

CMD ["php", "-S", "0.0.0.0:8000", "-t", "."]
```

```bash
docker-compose up -d
```

---

## Flutter App Deployment

### Build APK (Android)

```bash
# Student App
cd mobile/student_app
flutter build apk --release

# Owner App
cd mobile/owner_app
flutter build apk --release

# Service Provider App
cd mobile/service_provider_app
flutter build apk --release
```

### Build iOS

```bash
flutter build ios --release
```

### Update API Base URL

Before building for production, update `constants.dart` in each app:

```dart
// development
static const String baseUrl = 'http://localhost:8000/api';

// production
static const String baseUrl = 'https://api.stayrent.com/api';
```

---

## Environment Configuration

### Key Configuration Values

| File | Constant | Default | Description |
|------|----------|---------|-------------|
| `api/config/app.php` | JWT_SECRET | `stayrent_jwt_secret_k3y_2024_pr0duction_r3ady` | **Change for production** |
| `api/config/app.php` | JWT_EXPIRY | 86400 | Token lifetime (seconds) |
| `api/config/app.php` | JWT_ISSUER | `stayrent-api` | Token issuer |
| `api/config/app.php` | UPLOAD_PATH | `D:\StayRent\api\uploads` | File storage path |
| `api/config/app.php` | MAX_FILE_SIZE | 5242880 | Max upload size (5MB) |
| `api/config/app.php` | ALLOWED_MIME_TYPES | jpeg,png,gif,webp | Allowed file types |
| `api/config/app.php` | DEFAULT_PER_PAGE | 20 | Default pagination |
| `api/config/app.php` | MAX_PER_PAGE | 100 | Max pagination |
| `api/config/app.php` | SERVICE_COMMISSION_RATE | 5.00 | General service commission (%) |
| `api/config/app.php` | FOOD_COMMISSION_RATE | 10.00 | Food (Home Cook / Home Kitchen) commission (%) |
| `api/config/app.php` | DEFAULT_COMMISSION_RATE | 5.00 | Backwards-compatible alias for SERVICE_COMMISSION_RATE |

### Security Checklist for Production

- [ ] Change `JWT_SECRET` to a strong random string
- [ ] Change database password
- [ ] Enable HTTPS/SSL
- [ ] Remove `api/health.php` (exposes server info)
- [ ] Set proper file permissions on `uploads/`
- [ ] Configure CORS for your domain
- [ ] Set `display_errors = Off` in php.ini
- [ ] Set `expose_php = Off` in php.ini
- [ ] Enable PHP OPcache
- [ ] Set up database backups
- [ ] Configure logging

---

## Default Credentials

> Note: `database/schema.sql` no longer seeds a default admin. Dev/test
> environments that need the well-known account load it via
> `database/seeds/dev_baseline.sql`. In production you must create your own
> admin with a strong password — do not use the documented demo credentials.

### Admin Panel

| Field | Value |
|-------|-------|
| URL | `http://localhost:8000/admin/auth/login.php` |
| Email | `admin@stayrent.com` (dev/test seed only) |
| Password | `Admin@123` (dev/test seed only) |

### Test Users (created via registration)

| Name | Email | Password | Role |
|------|-------|----------|------|
| Rahul Sharma | rahul@gmail.com | Secret@123 | student |
| Priya Patel | priya@gmail.com | Owner@123 | owner |
| Vikram Singh | vikram@gmail.com | Provider@123 | service_provider |

---

## Troubleshooting

### PHP Server Won't Start

```bash
# Check port 8000 is not in use
netstat -ano | findstr :8000

# Kill existing process
taskkill /PID <process_id> /F
```

### MariaDB Won't Start

```bash
# Check if service is running
services.msc  # Search for MariaDB

# Start manually
C:\mariadb\bin\mysqld.exe --defaults-file=C:\mariadb\data\my.ini
```

### "Access Denied" Database Error

1. Verify username/password in `api/config/database.php`
2. Verify MariaDB is running on correct port
3. Verify `stayrent` database exists

### "Column Not Found" Errors

This usually means the schema hasn't been applied. Re-run:
```bash
mysql -u root -p stayrent < database/schema.sql
```

### File Upload Fails

1. Check `api/uploads/` directory exists and is writable
2. Check PHP `upload_max_filesize` setting (default 2MB, needs 5MB)
3. Check `post_max_size` setting (needs > 5MB)
4. Check MIME type is allowed (JPEG, PNG, GIF, WebP only)

---

## Database Backup

```bash
# Backup
mysqldump -u root -p stayrent > backup_$(date +%Y%m%d).sql

# Restore
mysql -u root -p stayrent < backup_20240115.sql
```

---

## API Health Check

```bash
curl http://localhost:8000/api/health.php

# Expected:
# {
#   "success": true,
#   "message": "StayRent API is running",
#   "data": {
#     "version": "1.0.0",
#     "database": "connected",
#     "timestamp": "2024-01-15 10:30:00"
#   }
# }
```
