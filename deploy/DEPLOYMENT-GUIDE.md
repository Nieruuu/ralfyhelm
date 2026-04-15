# Rafly Helm - Multi-Subdomain Deployment Guide

## 📋 Overview

Deploy Rafly Helm POS dengan 3 subdomain:
- `loginraflyhelm.rafuri.com` - Halaman login & autentikasi
- `kasir.rafuri.com` - Interface POS untuk kasir
- `admin.rafuri.com` - Dashboard admin & inventory

## 🎯 Prerequisites

- Server VPS dengan Ubuntu 22.04/24.04
- Domain `rafuri.com` (sudah dimiliki)
- Akses root/SSH ke server
- PHP 8.3+ dengan extensions Laravel
- MySQL/MariaDB
- Nginx
- Composer & Node.js

---

## 🚀 Step-by-Step Deployment

### Step 1: DNS Configuration

Login ke domain provider (rafuri.com) dan tambahkan A records:

| Type | Name | Value | TTL |
|------|------|-------|-----|
| A | loginraflyhelm | YOUR_SERVER_IP | 3600 |
| A | kasir | YOUR_SERVER_IP | 3600 |
| A | admin | YOUR_SERVER_IP | 3600 |

**Contoh di Cloudflare/Namecheap:**
```
loginraflyhelm.rafuri.com → 192.168.1.100
kasir.rafuri.com          → 192.168.1.100
admin.rafuri.com          → 192.168.1.100
```

> ⏳ **Tunggu propagasi DNS** (5-60 menit)

---

### Step 2: Server Setup

SSH ke server:
```bash
ssh root@YOUR_SERVER_IP
```

#### 2.1 Update System
```bash
apt update && apt upgrade -y
```

#### 2.2 Install Dependencies
```bash
# Nginx
apt install -y nginx

# PHP 8.3 dan extensions
apt install -y php8.3 php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-xml php8.3-bcmath php8.3-curl php8.3-zip php8.3-gd

# MySQL
apt install -y mysql-server

# Composer
curl -sS https://getcomposer.org/installer | php
mv composer.phar /usr/local/bin/composer

# Node.js
curl -fsSL https://deb.nodesource.com/setup_20.x | bash -
apt install -y nodejs

# Certbot (SSL)
apt install -y certbot python3-certbot-nginx
```

#### 2.3 Setup Database
```bash
mysql_secure_installation

# Login ke MySQL
mysql -u root -p

# Buat database
CREATE DATABASE raflyhelm CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'raflyhelm'@'localhost' IDENTIFIED BY 'STRONG_PASSWORD_HERE';
GRANT ALL PRIVILEGES ON raflyhelm.* TO 'raflyhelm'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

---

### Step 3: Deploy Application

#### 3.1 Clone Repository
```bash
cd /var/www
git clone https://github.com/yourusername/raflyhelm.git
# atau upload via SFTP
```

#### 3.2 Setup Permissions
```bash
cd /var/www/raflyhelm
chown -R www-data:www-data /var/www/raflyhelm
chmod -R 755 /var/www/raflyhelm
chmod -R 775 storage bootstrap/cache
```

#### 3.3 Install Dependencies
```bash
# PHP dependencies
composer install --no-dev --optimize-autoloader

# Node.js dependencies
npm ci
npm run build
```

#### 3.4 Environment Configuration
```bash
cp .env.example .env

# Edit .env
nano .env
```

**Isi konfigurasi penting:**
```env
APP_NAME="Rafly Helm POS"
APP_ENV=production
APP_KEY=  # Generate dengan: php artisan key:generate
APP_DEBUG=false
APP_URL=https://loginraflyhelm.rafuri.com

# Database
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=raflyhelm
DB_USERNAME=raflyhelm
DB_PASSWORD=STRONG_PASSWORD_HERE

# Subdomain Configuration (PENTING!)
APP_DOMAIN=rafuri.com
LOGIN_SUBDOMAIN=loginraflyhelm
KASIR_SUBDOMAIN=kasir
ADMIN_SUBDOMAIN=admin

# Cross-Subdomain Session
SESSION_DOMAIN=.rafuri.com
SANCTUM_STATEFUL_DOMAINS=loginraflyhelm.rafuri.com,kasir.rafuri.com,admin.rafuri.com

# Fortify
FORTIFY_DOMAIN=loginraflyhelm.rafuri.com
FORTIFY_HOME=/dashboard

# CORS
CORS_ALLOWED_ORIGINS=https://loginraflyhelm.rafuri.com,https://kasir.rafuri.com,https://admin.rafuri.com

# Queue (untuk production)
QUEUE_CONNECTION=database

# Cache
CACHE_STORE=file
```

#### 3.5 Generate Application Key
```bash
php artisan key:generate
```

#### 3.6 Run Migrations & Seeders
```bash
php artisan migrate --force

# Jika ada seeder
php artisan db:seed --force
```

#### 3.7 Optimize for Production
```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

---

### Step 4: SSL Certificates (HTTPS)

#### 4.1 Using Let's Encrypt (Recommended)
```bash
# Request SSL untuk semua subdomain
certbot --nginx -d loginraflyhelm.rafuri.com -d kasir.rafuri.com -d admin.rafuri.com

# Auto-renewal sudah otomatis terinstall
```

#### 4.2 Using Wildcard SSL (Alternative)
Jika punya wildcard certificate (`*.rafuri.com`):
```bash
# Upload certificate ke server
# Edit nginx config untuk menggunakan wildcard cert
```

---

### Step 5: Nginx Configuration

#### 5.1 Copy Nginx Config
```bash
# Copy config file
cp deploy/nginx-subdomain.conf /etc/nginx/sites-available/raflyhelm

# Create symlink
ln -s /etc/nginx/sites-available/raflyhelm /etc/nginx/sites-enabled/

# Remove default config (optional)
rm /etc/nginx/sites-enabled/default
```

#### 5.2 Update PHP-FPM Path
Edit config sesuai versi PHP:
```bash
nano /etc/nginx/sites-available/raflyhelm

# Cari baris: server unix:/var/run/php/php8.3-fpm.sock;
# Sesuaikan dengan versi PHP yang terinstall
```

#### 5.3 Test & Reload Nginx
```bash
# Test configuration
nginx -t

# Reload nginx
systemctl reload nginx

# Enable nginx on boot
systemctl enable nginx
```

---

### Step 6: Queue Worker (Optional but Recommended)

Untuk fitur async (email, notifications, dll):

```bash
# Install Supervisor
apt install -y supervisor

# Create config
nano /etc/supervisor/conf.d/raflyhelm-worker.conf
```

**Isi config:**
```ini
[program:raflyhelm-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/raflyhelm/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/raflyhelm/storage/logs/worker.log
stopwaitsecs=3600
```

```bash
# Start supervisor
supervisorctl reread
supervisorctl update
supervisorctl start raflyhelm-worker:*
```

---

### Step 7: Testing

#### 7.1 Test Subdomains
```bash
# Test DNS resolution
nslookup loginraflyhelm.rafuri.com
nslookup kasir.rafuri.com
nslookup admin.rafuri.com
```

#### 7.2 Test Flow
1. Buka `https://loginraflyhelm.rafuri.com`
2. Login dengan akun kasir → Harus redirect ke `kasir.rafuri.com`
3. Login dengan akun admin → Harus redirect ke `admin.rafuri.com`
4. Coba akses `admin.rafuri.com` dengan user kasir → Harus redirect ke kasir

#### 7.3 Check Logs
```bash
# Nginx logs
tail -f /var/log/nginx/raflyhelm-*-error.log

# Laravel logs
tail -f /var/www/raflyhelm/storage/logs/laravel.log

# Queue logs
tail -f /var/www/raflyhelm/storage/logs/worker.log
```

---

## 🔧 Troubleshooting

### Issue: Session tidak terbagi antar subdomain
**Solusi:**
```bash
# Cek .env
SESSION_DOMAIN=.rafuri.com  # Harus ada dot di depan

# Clear cache
php artisan config:clear
php artisan config:cache
```

### Issue: Redirect loop setelah login
**Solusi:**
```bash
# Cek FORTIFY_HOME di .env
FORTIFY_HOME=/dashboard

# Cek APP_URL
APP_URL=https://loginraflyhelm.rafuri.com
```

### Issue: CORS error di browser
**Solusi:**
```bash
# Cek CORS_ALLOWED_ORIGINS
cat .env | grep CORS

# Pastikan HTTPS (bukan HTTP)
```

### Issue: Permission denied saat upload/write
```bash
# Fix permissions
chown -R www-data:www-data /var/www/raflyhelm
chmod -R 775 storage bootstrap/cache
```

---

## 📊 Maintenance Commands

```bash
# Clear all caches
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear

# Re-optimize
php artisan optimize

# Restart queue workers
supervisorctl restart raflyhelm-worker:*

# Database backup
mysqldump -u raflyhelm -p raflyhelm > backup-$(date +%Y%m%d).sql

# Update deployment
cd /var/www/raflyhelm
git pull origin main
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
supervisorctl restart raflyhelm-worker:*
```

---

## 🎉 Deployment Complete!

Silakan test dengan:
- `https://loginraflyhelm.rafuri.com` - Login page
- `https://kasir.rafuri.com` - Kasir POS
- `https://admin.rafuri.com` - Admin Dashboard

Jika ada masalah, cek logs atau hubungi developer! 🚀
