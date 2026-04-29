<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoResetSales extends Command
{
    protected $signature = 'demo:reset-sales
                            {--force : Langsung eksekusi tanpa konfirmasi}';

    protected $description = 'Hapus semua transaksi, stock_movements, dan set stok semua produk ke 0. Pertahankan produk & kategori.';

    public function handle(): int
    {
        $txCount = DB::table('transactions')->count();
        $smCount = DB::table('stock_movements')->count();
        $productCount = DB::table('products')->count();

        if ($txCount === 0 && $smCount === 0) {
            $this->warn('Tidak ada transaksi maupun pergerakan stok yang perlu dihapus.');
            return self::SUCCESS;
        }

        $this->newLine();
        $this->warn('PERHATIAN: Command ini akan menghapus SEMUA data penjualan dan stok.');
        $this->newLine();
        $this->info('Data yang akan dihapus:');
        $this->line("  • Transaksi: {$txCount}");
        $this->line("  • Item transaksi: " . DB::table('transaction_items')->count());
        $this->line("  • Pergerakan stok: {$smCount}");
        $this->newLine();
        $this->info("Stok {$productCount} produk akan di-set ke 0.");
        $this->newLine();
        $this->warn('Data yang DIPErtahankan:');
        $this->line('  • Produk & Kategori');
        $this->line('  • Users (owner, admin, kasir)');
        $this->line('  • Stores & Settings');

        if (! $this->option('force')) {
            $this->newLine();
            if (! $this->confirm('Yakin ingin melanjutkan?', false)) {
                $this->warn('Operasi dibatalkan.');
                return self::SUCCESS;
            }
        }

        DB::transaction(function () use ($txCount, $smCount, $productCount) {
            DB::table('transaction_items')->delete();
            $this->info("  ✓ Item transaksi dihapus.");

            DB::table('transactions')->delete();
            $this->info("  ✓ {$txCount} transaksi dihapus.");

            DB::table('stock_movements')->delete();
            $this->info("  ✓ {$smCount} pergerakan stok dihapus.");

            DB::table('products')->update(['stock_quantity' => 0]);
            $this->info("  ✓ Stok {$productCount} produk di-set ke 0.");
        });

        $this->newLine();
        $this->info('✅ Reset penjualan selesai!');

        return self::SUCCESS;
    }
}
