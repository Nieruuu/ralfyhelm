<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class HistoryClear extends Command
{
    protected $signature = 'history:clear
                            {--force : Langsung eksekusi tanpa konfirmasi}';

    protected $description = 'Hapus semua riwayat transaksi & pergerakan stok, lalu kembalikan stok terjual ke products.stock_quantity.';

    public function handle(): int
    {
        // Hitung stok yang akan dikembalikan (hanya dari transaksi completed)
        $restoreTotals = DB::table('transaction_items', 'ti')
            ->select('ti.product_id', DB::raw('SUM(ti.quantity) as total_sold'))
            ->join('transactions as t', 't.id', '=', 'ti.transaction_id')
            ->where('t.status', 'completed')
            ->whereNotNull('ti.product_id')
            ->groupBy('ti.product_id')
            ->orderBy('ti.product_id')
            ->get();

        $txCount     = DB::table('transactions')->count();
        $txItemCount = DB::table('transaction_items')->count();
        $smCount     = DB::table('stock_movements')->count();

        if ($txCount === 0 && $smCount === 0) {
            $this->warn('Tidak ada riwayat transaksi maupun pergerakan stok yang perlu dihapus.');
            return self::SUCCESS;
        }

        $this->newLine();
        $this->warn('PERHATIAN: Command ini akan menghapus SEMUA riwayat secara PERMANEN.');
        $this->newLine();
        $this->info('Ringkasan data yang akan dihapus:');
        $this->line("  • Transaksi: {$txCount}");
        $this->line("  • Item transaksi: {$txItemCount}");
        $this->line("  • Pergerakan stok: {$smCount}");

        if ($restoreTotals->isNotEmpty()) {
            $this->newLine();
            $this->info('Stok yang akan dikembalikan ke produk:');
            $rows = [];
            foreach ($restoreTotals as $row) {
                $product = Product::find($row->product_id);
                $name = $product?->name ?? "Produk #{$row->product_id}";
                $current = $product?->stock_quantity ?? 0;
                $after = $current + $row->total_sold;
                $rows[] = [
                    'ID' => $row->product_id,
                    'Nama' => $name,
                    'Terjual' => $row->total_sold,
                    'Stok Sekarang' => $current,
                    'Stok Setelah' => $after,
                ];
            }
            $this->table(['ID', 'Nama', 'Terjual', 'Stok Sekarang', 'Stok Setelah'], $rows);
        }

        if (! $this->option('force')) {
            $this->newLine();
            if (! $this->confirm('Yakin ingin menghapus semua riwayat dan mengembalikan stok?', false)) {
                $this->warn('Operasi dibatalkan.');
                return self::SUCCESS;
            }
        }

        $bar = $this->output->createProgressBar($restoreTotals->count());
        $bar->start();

        DB::transaction(function () use ($restoreTotals, $bar) {
            // 1. Kembalikan stok terjual ke products
            foreach ($restoreTotals as $row) {
                $product = Product::find($row->product_id);
                if ($product) {
                    $product->increment('stock_quantity', $row->total_sold);
                }
                $bar->advance();
            }
            $bar->finish();
            $this->newLine();

            // 2. Hapus transaction_items
            $deletedItems = DB::table('transaction_items')->delete();
            $this->info("  ✓ {$deletedItems} item transaksi dihapus.");

            // 3. Hapus transactions
            $deletedTx = DB::table('transactions')->delete();
            $this->info("  ✓ {$deletedTx} transaksi dihapus.");

            // 4. Hapus stock_movements
            $deletedSm = DB::table('stock_movements')->delete();
            $this->info("  ✓ {$deletedSm} pergerakan stok dihapus.");
        });

        $this->newLine();
        $this->info('✅ Riwayat berhasil dihapus dan stok telah dikembalikan.');

        return self::SUCCESS;
    }
}
