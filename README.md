# Rafly Helm POS - Sistem Informasi POS & Inventory

> Sistem Point of Sale (POS) dan Inventory Management untuk toko helm "Rafly Helm" Jakarta dengan 2 cabang.

---

## ✨ Fitur Utama

### 🏪 Inventory Module (Admin)
- 📊 **Dashboard** - Statistik penjualan, stok menipis, produk terlaris
- 🏷️ **Kategori** - CRUD kategori produk
- 📦 **Produk** - CRUD produk dengan upload gambar & auto-resize
- 📥 **Stok Masuk** - Pencatatan barang masuk dengan auto-update HPP
- 📋 **Log Stok** - Riwayat pergerakan stok (in/out/adjustment)
- ⚙️ **Pengaturan** - Konfigurasi toko & footer struk

### 💰 Kasir Module (Kasir/Admin)
- 🛒 **POS** - Transaksi penjualan dengan:
  - Product search (nama/SKU/barcode)
  - Editable qty, harga, diskon, service fee per item
  - Multiple payment methods (Cash, Transfer, QRIS)
  - Auto-calculate kembalian
- 🧾 **Struk** - Print-ready thermal format (80mm)
- 📜 **Riwayat** - History transaksi dengan filter

### 👥 User Management
- **Admin** - Full access (inventory + kasir)
- **Kasir** - Limited access (hanya kasir module, hanya transaksi sendiri)

---

## 🚀 Tech Stack

- **Framework:** Laravel 13 + Livewire 4 (Volt)
- **UI:** Tailwind CSS 4 + Flux UI 2
- **Database:** MySQL 8
- **Auth:** Laravel Breeze + Spatie Permission
- **Image Processing:** PHP GD (built-in)

---

## 📋 Installation

### Requirements
- PHP 8.2+
- MySQL 8.0+
- Node.js 20+
- Composer 2+

### Steps

```bash
# Clone repository
git clone https://github.com/username/raflyhelm.git
cd raflyhelm

# Install PHP dependencies
composer install --no-dev --optimize-autoloader

# Install Node.js dependencies
npm install

# Build assets
npm run build

# Copy environment file
cp .env.example .env

# Generate app key
php artisan key:generate

# Configure database in .env
# DB_DATABASE=raflyhelm
# DB_USERNAME=root
# DB_PASSWORD=

# Run migrations & seeders
php artisan migrate --seed

# Create storage link
php artisan storage:link

# Optimize
php artisan optimize
```

---

## 🧪 Testing

Lihat [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) untuk black box testing lengkap.

---

## 🚀 Deployment

Lihat [DEPLOY_CHECKLIST.md](DEPLOY_CHECKLIST.md) untuk panduan deployment lengkap.

**Quick Deploy:**
```bash
# Production mode
APP_ENV=production
APP_DEBUG=false

# Optimize
php artisan optimize
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

---

## 📁 Project Structure

```
├── app/
│   ├── Models/           # Eloquent models
│   ├── Traits/           # Reusable traits
│   └── ...
├── resources/
│   └── views/
│       ├── layouts/      # App layouts
│       ├── livewire/     # Livewire components
│       │   ├── inventory/# Inventory module
│       │   └── kasir/    # Kasir module
│       └── pages/        # Page wrappers
├── routes/
│   └── web.php           # Route definitions
├── storage/
│   └── app/public/       # Uploaded files
└── DEPLOY_CHECKLIST.md   # Deployment guide
```

---

## 🔒 Security Features

- ✅ CSRF Protection (Laravel default)
- ✅ XSS Protection ({{ }} escaping)
- ✅ SQL Injection Prevention (Eloquent/Query Builder)
- ✅ Role-based Access Control (Spatie Permission)
- ✅ File Upload Validation (MIME type, size, extension)
- ✅ Database Transactions (atomic operations)

---

## 📄 License

Proprietary - Rafly Helm

---

**Developed with ❤️ using Laravel 13 + Livewire 4**
