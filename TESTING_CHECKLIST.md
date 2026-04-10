# 🧪 Black Box Testing Checklist - Rafly Helm POS

> Checklist testing lengkap untuk semua fitur aplikasi

---

## 🔐 Authentication & Authorization

### Login
- [ ] Login dengan email/password valid → Berhasil masuk
- [ ] Login dengan email salah → Error message
- [ ] Login dengan password salah → Error message
- [ ] Login dengan field kosong → Validasi error
- [ ] Logout → Redirect ke login

### Role Access
- [ ] **Admin** bisa akses semua menu (inventory + kasir)
- [ ] **Kasir** hanya bisa akses menu Kasir (POS, Riwayat)
- [ ] **Kasir** tidak bisa akses menu Inventory (403 Forbidden)
- [ ] **Kasir** tidak bisa lihat cost_price produk
- [ ] **Kasir** hanya lihat struk sendiri (bukan kasir lain)

---

## 📊 Dashboard (Inventory)

### Stats Cards
- [ ] Penjualan hari ini sesuai transaksi hari ini
- [ ] Penjualan bulan ini sesuai transaksi bulan ini
- [ ] Jumlah transaksi hari ini akurat
- [ ] Alert stok menipis muncul jika ada stok ≤5

### Low Stock Products
- [ ] Muncul produk dengan stok ≤5
- [ ] Tidak muncul produk dengan stok >5
- [ ] Info cabang tampil dengan benar

### Top Selling Products
- [ ] Ranking berdasarkan qty terjual 30 hari terakhir
- [ ] Data akurat sesuai transaksi

### Recent Transactions
- [ ] 5 transaksi terakhir tampil
- [ ] Info cabang & kasir benar

### Recent Stock Movements
- [ ] 5 movement terakhir tampil
- [ ] Badge warna sesuai tipe (in/out/adjustment)

---

## 🏷️ Kategori Management

### Create
- [ ] Tambah kategori baru → Berhasil
- [ ] Nama kategori kosong → Validasi error
- [ ] Nama kategori duplicate → Validasi error

### Read
- [ ] Tabel muncul dengan pagination
- [ ] Search by nama berfungsi
- [ ] Jumlah produk per kategori akurat

### Update
- [ ] Edit nama kategori → Berhasil
- [ ] Edit deskripsi kategori → Berhasil
- [ ] Validasi nama unique (kecuali diri sendiri)

### Delete
- [ ] Hapus kategori tanpa produk → Berhasil
- [ ] Hapus kategori dengan produk → Error (tidak bisa)
- [ ] Konfirmasi delete muncul sebelum hapus

---

## 📦 Produk Management

### Create
- [ ] Tambah produk dengan data lengkap → Berhasil
- [ ] SKU auto-generate dengan format PRD-YYYYMMDD-XXXX
- [ ] Upload gambar (max 2MB) → Berhasil & auto-resize
- [ ] Upload gambar >2MB → Validasi error
- [ ] Upload file bukan gambar → Validasi error
- [ ] Harga modal opsional

### Read
- [ ] Tabel muncul dengan pagination 15
- [ ] Search by nama/SKU berfungsi
- [ ] Filter by kategori berfungsi
- [ ] Preview gambar tampil
- [ ] Stok total perhitungan benar
- [ ] Badge warna stok (merah≤5, kuning≤10, hijau>10)

### Update
- [ ] Edit data produk → Berhasil
- [ ] Ganti gambar → Gambar lama terhapus, baru tersimpan
- [ ] Hapus gambar → Gambar terhapus dari storage
- [ ] Harga jual editable

### Delete
- [ ] Hapus produk tanpa stok → Berhasil
- [ ] Hapus produk dengan stok >0 → Error (tidak bisa)
- [ ] Gambar ikut terhapus saat delete produk

---

## 📥 Stok Masuk

### Form Input
- [ ] Pilih produk dari dropdown → HPP auto-fill
- [ ] Pilih cabang → Berhasil
- [ ] Input qty → Validasi min 1
- [ ] Input HPP (opsional) → Update produk jika diisi
- [ ] Input referensi (opsional)
- [ ] Input catatan (opsional)

### Process
- [ ] Simpan stok masuk → Product_stock bertambah
- [ ] Stock_movements tipe='in' tercatat
- [ ] HPP produk update jika berbeda
- [ ] Toast success muncul

---

## 📋 Log Stok

### Filter
- [ ] Filter by tipe (in/out/adjustment)
- [ ] Filter by cabang
- [ ] Filter by produk
- [ ] Filter by tanggal range
- [ ] Clear filter berfungsi

### Table
- [ ] Pagination 20 per halaman
- [ ] Badge warna tipe sesuai
- [ ] Info produk, cabang, user lengkap

---

## 🛒 POS (Point of Sale)

### Product Search
- [ ] Search by nama → Dropdown muncul
- [ ] Search by SKU → Dropdown muncul
- [ ] Stok info muncul di dropdown
- [ ] Produk stok 0 tidak bisa diklik
- [ ] Pilih cabang → Stok menyesuaikan cabang

### Cart
- [ ] Tambah produk ke keranjang → Berhasil
- [ ] Tambah produk yang sama → Qty +1
- [ ] Qty editable (tidak boleh melebihi stok)
- [ ] Harga editable (override)
- [ ] Diskon per item berfungsi
- [ ] Service fee per item berfungsi
- [ ] Hapus item dari keranjang → Berhasil
- [ ] Kosongkan keranjang → Berhasil
- [ ] Subtotal realtime update

### Payment
- [ ] Pilih metode Cash/Transfer/QRIS
- [ ] Cash: input bayar → kembalian auto-calculate
- [ ] Cash: validasi bayar < total → Error
- [ ] Transfer/QRIS: auto-fill bayar = total

### Transaction Process
- [ ] Proses transaksi → Invoice generate
- [ ] Stok berkurang sesuai qty
- [ ] Stock_movements tipe='out' tercatat
- [ ] Transaction & transaction_items tersimpan
- [ ] DB::transaction() → Atomic (all or nothing)
- [ ] Re-validasi stok saat proses (prevent race condition)
- [ ] Toast success dengan invoice number
- [ ] Form reset setelah transaksi sukses

---

## 🧾 Struk & Riwayat

### Riwayat Transaksi
- [ ] Tabel transaksi muncul
- [ ] Search by invoice/produk berfungsi
- [ ] Filter by tanggal range
- [ ] Filter by metode pembayaran
- [ ] Pagination 20 per halaman
- [ ] **Kasir**: hanya lihat transaksi sendiri
- [ ] **Admin**: lihat semua transaksi

### Struk
- [ ] Tombol print struk berfungsi
- [ ] Info toko (nama, alamat, telp) dari settings
- [ ] Invoice number tampil
- [ ] Detail item lengkap (qty, harga, diskon, service fee)
- [ ] Subtotal, diskon total, service fee total, grand total
- [ ] Metode pembayaran
- [ ] Bayar & kembalian (jika cash)
- [ ] Format 80mm thermal ready
- [ ] CSS print hanya tampilkan struk

---

## ⚙️ Pengaturan

### Store Settings
- [ ] Update nama toko → Berhasil
- [ ] Update alamat → Berhasil
- [ ] Update telepon → Berhasil
- [ ] Update footer struk → Berhasil
- [ ] Preview struk realtime update
- [ ] Data tersimpan ke database

---

## 🔒 Security Tests

### XSS Prevention
- [ ] Input `<script>alert(1)</script>` di form → Di-escape/ditolak
- [ ] Input HTML tags lainnya → Di-escape

### SQL Injection Prevention
- [ ] Input `' OR 1=1 --` → Ditolak/tidak berpengaruh
- [ ] Input `'; DROP TABLE users; --` → Ditolak

### CSRF Protection
- [ ] Form POST tanpa CSRF token → 419 error
- [ ] Form dengan CSRF token → Berhasil

### Authorization
- [ ] Akses URL inventory sebagai kasir → 403 Forbidden
- [ ] Akses URL kasir sebagai admin → Berhasil
- [ ] Direct access storage files → 403/404

---

## 📱 UI/UX Tests

### Responsive Design
- [ ] Desktop (1920x1080) → Layout normal
- [ ] Tablet (768x1024) → Layout menyesuaikan
- [ ] Mobile (375x667) → Layout menyesuaikan

### Loading States
- [ ] wire:loading muncul saat submit form
- [ ] Button disabled saat loading
- [ ] Toast notification muncul dengan benar

### Empty States
- [ ] Tabel kosong → Empty state message
- [ ] Keranjang kosong → Empty state message
- [ ] Search no result → Message sesuai

### Dark Mode
- [ ] Semua halaman readable di dark mode
- [ ] Kontras cukup baik

---

## 🗄️ Database Integrity

### Constraints
- [ ] Email user unique
- [ ] SKU produk unique
- [ ] Invoice number unique
- [ ] Foreign key constraints berfungsi

### Data Consistency
- [ ] Hapus kategori dengan produk → Ditolak
- [ ] Hapus produk dengan stok → Ditolak
- [ ] Hapus cabang dengan transaksi → Ditolak (jika ada constraint)

---

## 🚀 Performance Tests

### Page Load Time
- [ ] Dashboard load < 3 detik
- [ ] Produk list load < 3 detik
- [ ] POS load < 2 detik

### Image Optimization
- [ ] Upload gambar besar → Auto-resize ke max 800px
- [ ] File size berkurang setelah resize

### Database Query
- [ ] N+1 query tidak terjadi (gunakan eager loading)
- [ ] Pagination berfungsi (tidak load semua data)

---

## ✅ Sign-off

| Tester | Date | Status |
|--------|------|--------|
| | | ⬜ Pass / ⬜ Fail |

**Notes:**

---

**Last Updated:** 2026-04-10
