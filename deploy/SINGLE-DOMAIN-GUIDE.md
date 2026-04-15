# Rafly Helm - Single Domain Deployment Guide

## 🎯 Overview

Single domain deployment untuk **raflyhelm.rafuri.com**

| URL | Akses | Role |
|-----|-------|------|
| `/login` | Login page | Public |
| `/dashboard` | Redirect berdasarkan role | All |
| `/pos` | POS/Kasir | kasir, admin, owner |
| `/pos/riwayat` | Riwayat transaksi | kasir, admin, owner |
| `/admin` | Admin dashboard | admin, owner |
| `/admin/produk` | Manajemen produk | admin, owner |
| `/admin/kategori` | Manajemen kategori | admin, owner |
| `/admin/stok-masuk` | Input stok | admin, owner |
| `/admin/pergerakan-stok` | Log stok | admin, owner |
| `/admin/pengguna` | Manajemen user | admin, owner |
| `/admin/pengaturan` | Pengaturan sistem | admin, owner |

---

## 🚀 Quick Deployment

### 1. DNS Setup (1 domain saja!)

| Type | Name | Value | TTL |
|------|------|-------|-----|
| A | @ atau raflyhelm | YOUR_SERVER_IP | 3600 |

**Atau jika pakai subdomain:**
| Type | Name | Value | TTL |
|------|------|-------|-----|
| A | raflyhelm | YOUR_SERVER_IP | 3600 |

### 2. SSL Certificate

```bash
# Single domain SSL (gratis)
certbot --nginx -d raflyhelm.rafuri.com
```

### 3. Deploy

```bash
# Copy project
cd /var/www
git clone [your-repo] raflyhelm
cd raflyhelm

# Setup
chmod +x deploy/deploy.sh
sudo ./deploy/deploy.sh
```

---

## 💻 Local Development (Works Out of the Box!)

**Tidak perlu ubah apa-apa!** Single domain configuration **otomatis bekerja di localhost**.

### Cara Run di Local:

```bash
# 1. Clone project
cd c:\herd\ralfyhelm

# 2. Install dependencies (sudah ada)
composer install
npm install

# 3. Setup environment
cp .env.example .env
php artisan key:generate

# 4. Database (SQLite default)
php artisan migrate

# 5. Run server
php artisan serve
# atau
npm run dev
```

### Akses di Browser:

```
http://localhost:8000/login          → Login page
http://localhost:8000/dashboard      → Auto-redirect by role
http://localhost:8000/pos            → POS (kasir)
http://localhost:8000/admin          → Admin (admin/owner)
```

---

## 🔧 Environment Configuration

### Local Development (.env)
```env
APP_NAME="Rafly Helm POS"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost

# Database (SQLite untuk simple)
DB_CONNECTION=sqlite
# DB_DATABASE=database/database.sqlite

# Session (default = works on any domain)
SESSION_DRIVER=database
SESSION_DOMAIN=null

# Fortify
FORTIFY_HOME=/dashboard
```

### Production (.env)
```env
APP_NAME="Rafly Helm POS"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://raflyhelm.rafuri.com

# Database (MySQL untuk production)
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=raflyhelm
DB_USERNAME=raflyhelm
DB_PASSWORD=your_strong_password

# Session
SESSION_DRIVER=database
SESSION_DOMAIN=null  # null = auto-detect

# Fortify
FORTIFY_HOME=/dashboard
```

---

## 🎨 Role-Based Navigation

### Kasir View:
```
┌─────────────────────────────┐
│  RAFLY HELM POS             │
├─────────────────────────────┤
│  🏠 POS                     │  ← Active
│  📜 Riwayat                 │
│  ⚙️  Pengaturan              │
├─────────────────────────────┤
│  🚪 Logout                  │
└─────────────────────────────┘
```

### Admin/Owner View:
```
┌─────────────────────────────┐
│  RAFLY HELM POS             │
├─────────────────────────────┤
│  📊 Dashboard               │  ← Active
│  📦 Produk                  │
│  📂 Kategori                │
│  📥 Stok Masuk              │
│  📈 Pergerakan Stok         │
│  👥 Pengguna                │
│  ⚙️  Pengaturan              │
├─────────────────────────────┤
│  🏠 POS (Akses Kasir)       │
│  📜 Riwayat Transaksi       │
├─────────────────────────────┤
│  🚪 Logout                  │
└─────────────────────────────┘
```

---

## 🔄 Redirect Flow

```
User Login
    ↓
Check Role
    ↓
┌─────────────────┐    ┌─────────────────┐
│ Admin/Owner     │    │ Kasir           │
│                 │    │                 │
│ Redirect to     │    │ Redirect to     │
│ /admin          │    │ /pos            │
│ (Dashboard)     │    │ (POS Page)      │
└─────────────────┘    └─────────────────┘
```

---

## 📝 Access Control

| Route | Kasir | Admin | Owner |
|-------|-------|-------|-------|
| `/pos` | ✅ | ✅ | ✅ |
| `/pos/riwayat` | ✅ | ✅ | ✅ |
| `/admin` | ❌ | ✅ | ✅ |
| `/admin/produk` | ❌ | ✅ | ✅ |
| `/admin/pengguna` | ❌ | ✅ | ✅ |

**Kasir mencoba akses `/admin`:**
→ Redirect ke `/pos` dengan pesan error

---

## 🛠️ Troubleshooting

### "This route requires authentication"
```bash
# Pastikan sudah login
check: http://localhost:8000/login
```

### "403 Unauthorized"
```bash
# User role tidak sesuai
# Cek di database: users → role
```

### "Page not found"
```bash
# Clear route cache
php artisan route:clear
php artisan route:cache
```

---

## 📊 Perbandingan dengan Multi-Subdomain

| Aspek | Single Domain ✅ | Multi-Subdomain |
|-------|------------------|-----------------|
| **Setup DNS** | 1 record | 3 records |
| **SSL** | 1 cert | Multi-domain |
| **Nginx Config** | 1 server block | 3 server blocks |
| **Local Development** | Works instantly | Needs hosts file |
| **Maintenance** | Simple | Complex |
| **Scale** | 1 server | Multi-server ready |

---

## 🎉 Deployment Checklist

- [ ] DNS A record pointing to server
- [ ] SSL certificate installed
- [ ] Nginx config deployed
- [ ] `.env` configured (APP_URL, DB, etc)
- [ ] `composer install --no-dev`
- [ ] `npm ci && npm run build`
- [ ] `php artisan migrate --force`
- [ ] `php artisan optimize`
- [ ] Test login with different roles
- [ ] Test access control (kasir vs admin)

---

## 💡 Tips

1. **Untuk development:** Gunakan `php artisan serve` atau Laragon/Herd
2. **Untuk production:** Pastikan `APP_DEBUG=false`
3. **Database:** SQLite untuk dev, MySQL untuk production
4. **Queue:** Jalankan `php artisan queue:work` untuk fitur async

**Sudah siap deploy!** 🚀
