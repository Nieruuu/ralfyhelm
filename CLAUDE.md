# Proyek: Sistem Informasi POS & Inventory Rafly Helm

## Deskripsi

Sistem POS (Point of Sale) dan Inventory Management untuk toko helm "Rafly Helm" Jakarta
yang memiliki 2 cabang. Satu codebase Laravel dengan routing terpisah untuk kasir dan inventory.

## Environment

- OS: Windows
- Laravel 13 (dirilis 17 Maret 2026, starter kit Livewire sudah terinstall)
- PHP 8.5 (via Laravel Herd)
- Node.js 25 (via Laravel Herd)
- MySQL 8 (via Laragon — HARUS MENYALA saat develop)
- Development server: Laravel Herd, URL lokal: http://ralfyhelm.test
- Path project: C:\herd\ralfyhelm

## Tech Stack

- Laravel 13 + Livewire 3 (starter kit sudah terinstall, auth sudah ada)
- Tailwind CSS 4 + Flux UI (bawaan starter kit)
- Volt (single-file Livewire components, bawaan starter kit)
- MySQL 8 (database: rafly_helm, host: 127.0.0.1, user: root, password: kosong)
- Spatie Laravel Permission (untuk role management)

## Arsitektur Routing (LOKAL — pakai prefix, BUKAN subdomain)

- SATU codebase Laravel
- Routing dipisah berdasarkan prefix URL:
    - /kasir/\* = halaman kasir (transaksi penjualan)
    - /inventory/\* = halaman inventory (kelola produk, stok, dashboard)
- Nanti saat deploy ke server, prefix diganti subdomain routing:
    - kasirraflyhelm.rafuri.com
    - invraflyhelm.rafuri.com

## Role & Akses

- Admin/Owner: akses SEMUA (inventory + kasir + dashboard + laporan profit + kelola user + settings)
- Kasir: HANYA login, transaksi penjualan, dan riwayat transaksi sendiri.
  TIDAK BOLEH akses: stok masuk, harga modal (cost_price), laporan profit, kelola user, settings.

## Database (10 tabel inti — MySQL, bukan SQLite)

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
- CRUD produk (termasuk cost_price)
- CRUD kategori
- Stok masuk dari supplier (catat di stock_movements type=in)
- Log pergerakan stok (audit trail semua in/out/adjustment)
- CRUD user (kelola akun kasir)
- Pengaturan toko (nama, alamat, telepon, logo, footer struk)

## Keamanan (WAJIB diterapkan di semua fitur)

- CSRF: Livewire otomatis handle CSRF. Untuk form non-Livewire, pakai @csrf
- XSS: selalu pakai {{ }} untuk output, JANGAN {!! !!} kecuali memang perlu render HTML trusted
- SQL Injection: selalu pakai Eloquent/Query Builder, JANGAN raw query
- Mass Assignment: definisikan $fillable di setiap model
- Authorization: Spatie Permission middleware di route + Policy jika perlu
- Validasi: setiap input harus divalidasi (gunakan $rules di Livewire atau Form Request)
- Password: selalu Hash::make(), jangan plaintext
- Rate limiting: gunakan bawaan Laravel pada login
- File upload: validasi tipe dan ukuran file untuk gambar produk

## Catatan Laravel 13

- Laravel 13 mendukung PHP Attributes (#[Fillable], #[Table], dll) tapi kita TIDAK pakai.
  Gunakan cara konvensional ($fillable, $table) supaya konsisten dan familiar.
- CSRF di Laravel 13 menggunakan PreventRequestForgery — sudah otomatis aktif.
- Livewire 3, Spatie Permission, dan Flux UI sudah kompatibel dengan Laravel 13.
