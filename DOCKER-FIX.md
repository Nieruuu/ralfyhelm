# Docker Setup - Troubleshooting & Quick Fixes

## 🚀 Solusi Cepat (Tanpa Build Lama)

### Opsi 1: Gunakan Pre-built Image (Recommended)

```bash
# Gunakan docker-compose yang sudah dioptimasi
docker-compose -f docker-compose.quick.yml up -d

# Ini akan download image siap pakai, tidak perlu build!
```

**Keuntungan:**
- ⏱️ Start dalam **30 detik**
- Tidak perlu build image
- Pre-configured Laravel image

---

### Opsi 2: Build Terpisah (Jika Perlu Custom)

```bash
# Step 1: Build dulu (saja)
docker-compose build --no-cache

# Step 2: Jalankan setelah build selesai
docker-compose up -d
```

---

### Opsi 3: Manual Step-by-Step

```bash
# 1. Start MySQL dulu (paling cepat)
docker run -d \
  --name raflyhelm-mysql \
  -e MYSQL_ROOT_PASSWORD=root_secret_password \
  -e MYSQL_DATABASE=raflyhelm \
  -e MYSQL_USER=raflyhelm \
  -e MYSQL_PASSWORD=raflyhelm_secret \
  -p 3307:3306 \
  mysql:8.0

# 2. Tunggu MySQL ready (10 detik)
sleep 10

# 3. Jalankan Laravel dengan PHP built-in server
cd c:\herd\ralfyhelm
php artisan serve --host=0.0.0.0 --port=8080

# 4. Jalankan n8n terpisah
docker run -d \
  --name raflyhelm-n8n \
  -p 5678:5678 \
  -e N8N_BASIC_AUTH_USER=admin \
  -e N8N_BASIC_AUTH_PASSWORD=raflyhelm_n8n \
  n8nio/n8n
```

---

## 🔧 Fix Dockerfile (Build Lebih Cepat)

Jika tetap ingin build sendiri, gunakan `.dockerignore` yang benar:

```bash
# Pastikan .dockerignore sudah ada
cat .dockerignore
```

**Isi .dockerignore harus exclude:**
- `node_modules/`
- `vendor/`
- `.git/`
- `storage/logs/*`

---

## 🐌 Kenapa Build Lama?

| Penyebab | Solusi |
|----------|--------|
| Download base image besar | Gunakan `docker-compose.quick.yml` |
| `npm install` lama | Exclude dari build, mount sebagai volume |
| `composer install` lama | Gunakan volume cache |
| Tidak ada `.dockerignore` | File besar ikut di-copy |

---

## ✅ Quick Start (Rekomendasi)

```bash
# 1. Copy env
cp .env.example .env

# Edit .env:
# DB_CONNECTION=mysql
# DB_HOST=localhost
# DB_PORT=3307
# DB_DATABASE=raflyhelm
# DB_USERNAME=raflyhelm
# DB_PASSWORD=raflyhelm_secret

# 2. Jalankan MySQL + n8n saja
docker-compose -f docker-compose.quick.yml up -d mysql n8n

# 3. Jalankan Laravel di host (Windows/Laragon)
php artisan serve --port=8080

# 4. Akses:
# - Laravel: http://localhost:8080
# - n8n: http://localhost:5678
# - MySQL: localhost:3307
```

---

## 🛑 Cancel Stuck Build

```bash
# Ctrl+C untuk cancel
# Hapus container yang stuck
docker-compose down -v

# Hapus image yang corrupt
docker rmi raflyhelm_app --force

# Clear build cache
docker builder prune -f
```

---

## 💡 Tips Windows

Di Windows, Docker bisa lambat karena:
1. **File sharing** antara Windows ↔ Docker
2. **Windows Defender** scan file
3. **WSL2** performance

**Solusi:**
```powershell
# Gunakan WSL2 backend
# Settings → Resources → WSL Integration → Enable

# Atau jalankan MySQL di Docker, Laravel di Laragon/XAMPP
```

---

## 🎯 Rekomendasi Final

**Untuk Development Cepat:**
```bash
# MySQL + n8n di Docker
docker-compose -f docker-compose.quick.yml up -d mysql n8n

# Laravel di Laragon (sudah ada!)
# Akses: http://raflyhelm.test (Laragon)
# MySQL: localhost:3307 (Docker)
# n8n: http://localhost:5678 (Docker)
```

**Untuk Production:**
```bash
# Build sekali, deploy banyak
docker-compose build
docker-compose up -d
```

---

**Pilih solusi yang paling cepat untuk kebutuhanmu!** 🚀
