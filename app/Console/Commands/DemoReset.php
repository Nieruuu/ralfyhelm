<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoReset extends Command
{
    protected $signature = 'demo:reset
                            {--force : Langsung eksekusi tanpa konfirmasi}
                            {--keep-categories : Pertahankan data kategori}
                            {--keep-products : Pertahankan data produk & stok}';

    protected $description = 'Reset database ke kondisi awal (kosong) untuk keperluan demo/ajarkan. Menghapus transaksi, produk, kategori, stok, dan user kasir. Mempertahankan owner, stores, dan settings.';

    public function handle(): int
    {
        // Hitung data yang akan terdampak
        $counts = [
            'transaksi'        => DB::table('transactions')->count(),
            'item transaksi'   => DB::table('transaction_items')->count(),
            'pergerakan stok'  => DB::table('stock_movements')->count(),
            'stok produk'      => DB::table('product_stock')->count(),
            'produk'           => $this->option('keep-products') ? 0 : DB::table('products')->count(),
            'kategori'         => $this->option('keep-categories') ? 0 : DB::table('categories')->count(),
            'user kasir'       => User::role('kasir')->count(),
        ];

        $totalHapus = array_sum($counts);

        if ($totalHapus === 0) {
            $this->warn('Database sudah dalam kondisi kosong. Tidak ada yang perlu dihapus.');
            return self::SUCCESS;
        }

        $this->warn('PERHATIAN: Command ini akan menghapus data demo secara PERMANEN.');
        $this->newLine();
        $this->info('Data yang akan dihapus:');
        foreach ($counts as $label => $count) {
            if ($count > 0) {
                $this->line("  • {$label}: {$count}");
            }
        }

        $this->newLine();
        $this->info('Data yang DIPErtahankan:');
        $this->line('  • User Owner/Admin');
        $this->line('  • Stores (cabang)');
        $this->line('  • Settings aplikasi');
        $this->line('  • Roles & Permissions');
        if ($this->option('keep-categories')) {
            $this->line('  • Kategori (via --keep-categories)');
        }
        if ($this->option('keep-products')) {
            $this->line('  • Produk & Stok (via --keep-products)');
        }

        if (! $this->option('force')) {
            $this->newLine();
            if (! $this->confirm('Lanjutkan reset demo?', false)) {
                $this->info('Dibatalkan.');
                return self::SUCCESS;
            }
        }

        // PERHATIAN: TRUNCATE di MySQL merupakan DDL yang menyebabkan implicit commit.
        // Jangan dibungkus DB::transaction() karena akan error "There is no active transaction"
        // dan data tetap terhapus meski error.

        // 1. Hapus transaksi & itemnya
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        DB::table('transaction_items')->truncate();
        DB::table('transactions')->truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS = 1');

        // 2. Hapus pergerakan stok (semua tipe: in, out, adjustment, transfer)
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        DB::table('stock_movements')->truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS = 1');

        if (! $this->option('keep-products')) {
            // 3. Hapus stok & produk
            DB::statement('SET FOREIGN_KEY_CHECKS = 0');
            DB::table('product_stock')->truncate();
            DB::table('products')->truncate();
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }

        if (! $this->option('keep-categories')) {
            // 4. Hapus kategori
            DB::statement('SET FOREIGN_KEY_CHECKS = 0');
            DB::table('categories')->truncate();
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }

        // 5. Hapus user kasir (beserta trusted_devices & role-nya via cascade/Spatie)
        // User kasir dihapus via delete biasa (bukan truncate) karena ada relasi
        $kasirUsers = User::role('kasir')->get();
        foreach ($kasirUsers as $user) {
            $user->delete();
        }

        $this->newLine();
        $this->info('✅ Reset demo selesai! Database kembali ke kondisi awal.');
        $this->newLine();
        $this->info('Langkah selanjutnya yang disarankan:');
        $this->line('  1. Verifikasi login dengan user owner masih berfungsi.');
        $this->line('  2. Siapkan data produk/kategori baru untuk demo berikutnya.');

        return self::SUCCESS;
    }
}
