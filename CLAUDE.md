# Proyek: Sistem Informasi POS & Inventory Rafly Helm

## Deskripsi

Sistem POS (Point of Sale) dan Inventory Management untuk toko helm "Rafly Helm" Jakarta
yang memiliki 2 cabang. Satu codebase Laravel dengan routing terpisah untuk kasir dan inventory.

## Tech Stack

- Laravel 13 (fresh install dengan starter kit Livewire, auth sudah ada)
- Livewire 3 + Volt (single-file component) + Flux UI (bawaan starter kit)
- Tailwind CSS 4
- PHP 8.5 (via Laravel Herd)
- MySQL 8 (via Laragon, HARUS menyala saat development)
- Spatie Laravel Permission (untuk role management)
- Development lokal: Laravel Herd di Windows, project path: C:\herd\ralfyhelm
- URL lokal: http://ralfyhelm.test

## Arsitektur Routing (LOKAL — prefix-based)

- SATU codebase Laravel
- Routing dipisah berdasarkan prefix URL (BUKAN subdomain, karena masih lokal):
    - /kasir/\* = halaman kasir (transaksi penjualan)
    - /inventory/\* = halaman inventory (kelola produk, stok, dashboard)
- Nanti saat deploy ke server, prefix diganti subdomain routing:
    - kasirraflyhelm.rafuri.com
    - invraflyhelm.rafuri.com

## Database

- Koneksi: MySQL via Laragon (DB_CONNECTION=mysql, DB_HOST=127.0.0.1, DB_PORT=3306)
- Database name: rafly_helm
- User: root, Password: (kosong atau sesuai konfigurasi Laragon)
- JANGAN pakai SQLite

## Role & Akses

- Admin/Owner: akses SEMUA (inventory + kasir + dashboard + laporan profit + kelola user + settings)
- Kasir: HANYA login, transaksi penjualan, riwayat transaksi sendiri.
  TIDAK BOLEH akses: stok masuk, harga modal (cost_price), laporan profit, kelola user, settings.

## Database (10 tabel inti)

1. users — id, name, email, password, store_id (FK nullable), timestamps
2. roles — Dikelola Spatie Permission (roles + permissions + model_has_roles)
3. stores — id, name, address, phone, timestamps
4. categories — id, name, description, timestamps
5. products — id, category_id (FK), name, sku (unique), price, cost_price, image (nullable), timestamps
6. product_stock — id, product_id (FK), store_id (FK), quantity, UNIQUE(product_id, store_id)
7. transactions — id, user_id (FK), store_id (FK), invoice_number (unique), payment_method (enum: cash,transfer,qris), subtotal, discount_total, service_fee_total, grand_total, paid_amount (nullable), change_amount (nullable), timestamps
8. transaction_items — id, transaction_id (FK), product_id (FK), quantity, unit_price, discount_amount (default 0), service_fee (default 0), subtotal
9. stock_movements — id, product_id (FK), store_id (FK), user_id (FK), type (enum: in,out,adjustment), quantity, reference (nullable), note (nullable), timestamps
10. settings — id, key (unique), value (text nullable)

## Fitur Kasir (Subsistem POS)

- Cari produk (nama/SKU)
- Tambah produk ke keranjang belanja
- Diskon per item (opsional, jika pembeli menawar)
- Ubah harga per item (opsional, override harga)
- Service fee per item (opsional, biaya jasa pemasangan aksesoris)
- Pilih metode pembayaran: cash, transfer, QRIS
- Jika cash: input jumlah uang diterima, sistem hitung kembalian
- Cetak/print struk (format PDF atau thermal print)
- Lihat riwayat transaksi sendiri

## Fitur Inventory (Admin Only)

- Dashboard: total penjualan hari ini, stok rendah, produk terlaris
- CRUD produk (termasuk cost_price untuk hitung profit)
- CRUD kategori
- Stok masuk dari supplier (catat di stock_movements type=in)
- Log pergerakan stok (audit trail semua in/out/adjustment)
- CRUD user (kelola akun kasir)
- Pengaturan toko (nama, alamat, telepon, logo, footer struk)

## Keamanan (WAJIB diterapkan di semua fitur)

- CSRF: Livewire otomatis handle CSRF, pastikan form non-Livewire pakai @csrf
- XSS: selalu pakai {{ }} untuk output, JANGAN {!! !!} kecuali memang render trusted HTML
- SQL Injection: selalu pakai Eloquent/Query Builder, JANGAN raw query
- Mass Assignment: definisikan $fillable di setiap model
- Authorization: Spatie Permission middleware + Policy jika perlu
- Validasi: setiap input wajib divalidasi (di Livewire component atau Form Request)
- Password: selalu Hash::make(), jangan plaintext
- Rate limiting: bawaan Laravel pada login
- File upload: validasi tipe dan ukuran file untuk gambar produk
