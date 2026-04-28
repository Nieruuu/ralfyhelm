<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class StockResetAll extends Command
{
    protected $signature = 'stock:reset-all
                            {--force : Langsung eksekusi tanpa konfirmasi}';

    protected $description = 'Hard reset total: hapus SEMUA log pergerakan stok (in, out, adjustment, transfer) dan set stok semua produk ke 0.';

    public function handle(): int
    {
        $productCount = Product::count();
        $movementCounts = DB::table('stock_movements')
            ->select('type', DB::raw('COUNT(*) as count'))
            ->groupBy('type')
            ->orderBy('type')
            ->get();

        $totalMovements = $movementCounts->sum('count');

        if ($productCount === 0 && $totalMovements === 0) {
            $this->warn('Tidak ada produk maupun log pergerakan stok.');
            return self::SUCCESS;
        }

        $this->newLine();
        $this->warn('PERHATIAN: Hard reset total akan menghapus SEMUA riwayat pergerakan stok.');
        $this->newLine();
        $this->info('Ringkasan yang akan dihapus:');
        foreach ($movementCounts as $row) {
            $label = match ($row->type) {
                'in' => 'Masuk',
                'out' => 'Keluar',
                'adjustment' => 'Penyesuaian',
                'transfer' => 'Transfer',
                default => $row->type,
            };
            $this->line("  • {$label}: {$row->count} log");
        }
        if ($totalMovements === 0) {
            $this->line('  • (tidak ada log pergerakan stok)');
        }

        $this->newLine();
        $this->info("Stok {$productCount} produk akan di-set ke 0.");
        $this->newLine();
        $this->warn('Data yang DIPErtahankan:');
        $this->line('  • Produk (nama, SKU, harga, foto)');
        $this->line('  • Kategori');
        $this->line('  • Transaksi penjualan (jika ada)');
        $this->newLine();
        $this->warn('⚠️  Jika ada transaksi penjualan yang sudah terjadi, stok produk tidak akan sinkron dengan riwayat.');
        $this->warn('    Gunakan history:clear terlebih dahulu jika ingin konsisten.');
        $this->newLine();

        if (! $this->option('force')) {
            if (! $this->confirm('Yakin ingin melakukan hard reset total stok?', false)) {
                $this->warn('Operasi dibatalkan.');
                return self::SUCCESS;
            }
        }

        DB::transaction(function () use ($totalMovements) {
            Product::query()->update(['stock_quantity' => 0]);
            $deleted = DB::table('stock_movements')->delete();
            $this->info("Berhasil mengosongkan stok semua produk dan menghapus {$deleted} log pergerakan stok.");
        });

        return self::SUCCESS;
    }
}
