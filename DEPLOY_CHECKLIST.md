# 🚀 Deployment Checklist - Rafly Helm POS

> Checklist lengkap untuk deployment aplikasi ke production

---

## ✅ Pre-Deployment Configuration

### 1. Environment Variables (.env)

```bash
# Production Mode
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com

# Database (update dengan credentials production)
DB_HOST=localhost
DB_DATABASE=raflyhelm_prod
DB_USERNAME=your_db_user
DB_PASSWORD=your_strong_password

# Cache & Session (gunakan file atau redis untuk production)
CACHE_DRIVER=file
SESSION_DRIVER=file
QUEUE_CONNECTION=sync

# Mail (konfigurasi SMTP)
MAIL_MAILER=smtp
MAIL_HOST=smtp.your-provider.com
MAIL_PORT=587
MAIL_USERNAME=your-email
MAIL_PASSWORD=your-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@your-domain.com
MAIL_FROM_NAME="Rafly Helm POS"
```

### 2. Security Checklist

- [ ] `APP_DEBUG=false` (WAJIB!)
- [ ] `APP_KEY` sudah di-generate (`php artisan key:generate`)
- [ ] Database password strong
- [ ] Remove `.env` dari git (sudah di .gitignore)
- [ ] File permissions sudah benar (755 untuk folder, 644 untuk file)

---

## 📦 Deployment Steps

### Step 1: Upload Files

```bash
# Compress project (exclude development files)
zip -r raflyhelm.zip . -x \
    "node_modules/*" \
    "vendor/*" \
    ".git/*" \
    ".env" \
    "storage/logs/*" \
    "storage/framework/cache/*" \
    "storage/framework/sessions/*" \
    "storage/framework/views/*"

# Upload via FTP/File Manager ke hosting
```

### Step 2: Install Dependencies

```bash
cd ~/public_html
composer install --no-dev --optimize-autoloader --no-interaction
```

### Step 3: Storage Setup

```bash
# Buat symlink (jika hosting mengizinkan)
php artisan storage:link

# Atau jika shared hosting tidak support symlink:
# Copy storage/app/public/* ke public/storage/ secara manual
```

### Step 4: Database Setup

```bash
# Run migrations
php artisan migrate --force

# Run seeders (jika perlu data awal)
php artisan db:seed --force
```

### Step 5: Cache & Optimize

```bash
# Clear all caches first
php artisan optimize:clear

# Cache configuration, routes, views
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Optimize autoloader
composer dump-autoload --optimize
```

### Step 6: Set Permissions

```bash
# Laravel directories
chmod -R 755 storage/
chmod -R 755 bootstrap/cache/
chmod -R 644 storage/logs/*.log 2>/dev/null || true

# Uploads directory
chmod -R 755 storage/app/public/products/

# Jika menggunakan public uploads (shared hosting)
chmod -R 755 public/uploads/
```

---

## 🔧 Post-Deployment Testing

### 1. Basic Functionality Test

| Fitur | Test Case | Expected Result |
|-------|-----------|-----------------|
| Login | Login dengan user valid | Redirect ke dashboard |
| Login | Login dengan password salah | Error message |
| Dashboard | Buka dashboard | Stats muncul |
| Produk | CRUD produk | Berhasil |
| Kategori | CRUD kategori | Berhasil |
| Stok Masuk | Tambah stok | Stok bertambah |
| POS | Transaksi penjualan | Stok berkurang, transaksi tersimpan |
| Struk | Print struk | Format sesuai |

### 2. Security Test

- [ ] Akses `/storage/.env` → Harus 403/404
- [ ] Akses `/vendor/` → Harus 403/404
- [ ] XSS test: Input `<script>alert(1)</script>` di form → Harus di-escape
- [ ] SQL Injection test: Input `' OR 1=1 --` → Harus ditolak

### 3. Performance Test

- [ ] Page load time < 3 detik
- [ ] Image upload max 2MB
- [ ] Database query optimized

---

## 🔄 Subdomain Routing (Production)

### Jika ingin ganti dari prefix ke subdomain:

**Sebelum (Development):**
```
http://domain.com/inventory/dashboard
http://domain.com/kasir/pos
```

**Sesudah (Production):**
```
https://inv.raflyhelm.com/dashboard
https://kasir.raflyhelm.com/pos
```

### Konfigurasi:

1. **DNS:** Buat subdomain A record ke server IP
2. **Web Server:** Setup virtual host
3. **Laravel:** Update routes/web.php jika perlu

---

## 🛡️ Security Hardening

### Nginx Config (VPS)

```nginx
# Deny access to sensitive files
location ~ /\.(?!well-known).* {
    deny all;
}

location ~ ^/(\.env|\.git|composer\.(json|lock)|artisan|phpunit) {
    deny all;
    return 404;
}

# Protect storage direct access
location ~ ^/storage/(?!app/public) {
    deny all;
}

# Security headers
add_header X-Frame-Options "SAMEORIGIN";
add_header X-Content-Type-Options "nosniff";
add_header X-XSS-Protection "1; mode=block";
add_header Referrer-Policy "strict-origin-when-cross-origin";

# Limit upload size
client_max_body_size 10M;
```

---

## 📋 Rollback Plan

Jika terjadi masalah:

1. **Backup database** sebelum deploy
2. **Simpan versi lama** file
3. **Revert command:**
```bash
php artisan migrate:rollback
# Restore file dari backup
# Restore database dari backup
```

---

## 📝 Catatan Penting

### Shared Hosting Limitations:
- Symlink mungkin tidak tersedia → Gunakan direct upload ke public/
- PHP version harus 8.2+
- Extension wajib: gd, pdo_mysql, mbstring, openssl, json, fileinfo

### VPS Recommendations:
- Enable OPcache untuk PHP
- Setup Redis untuk cache/session (opsional)
- Enable HTTP/2
- Setup SSL/HTTPS (Let's Encrypt)

---

## ✅ Final Checklist

- [ ] APP_DEBUG=false
- [ ] APP_ENV=production
- [ ] Database migrated
- [ ] Storage linked
- [ ] Cache optimized
- [ ] Permissions set
- [ ] SSL enabled (HTTPS)
- [ ] Backup system configured
- [ ] Error monitoring (Sentry/Flare)

---

**Last Updated:** 2026-04-10
