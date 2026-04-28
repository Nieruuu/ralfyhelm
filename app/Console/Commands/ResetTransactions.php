<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ResetTransactions extends Command
{
    protected $signature = 'transactions:reset
                            {--restore-stock : Kembalikan stok ke product (default true)}
                            {--force : Langsung eksekusi tanpa konfirmasi}';

    protected $description = 'Hapus seluruh record transaksi penjualan (POS) tanpa menghapus data master lainnya.';

    public function handle(): int
    {
        $transactionCount = Transaction::count();
        $itemCount = TransactionItem::count();

        if ($transactionCount === 0) {
            $this->warn('Tidak ada transaksi yang perlu dihapus.');
            return self::SUCCESS;
        }

        $this->info("Transaksi yang akan dihapus: {$transactionCount}");
        $this->info("Item transaksi yang akan dihapus: {$itemCount}");

        if ($this->option('restore-stock') !== false) {
            $this->info('Stok produk akan dikembalikan ke inventory.');
        } else {
            $this->warn('Stok produk TIDAK akan dikembalikan (stok tetap berkurang).');
        }

        if (! $this->option('force')) {
            if (! $this->confirm('Lanjutkan reset? Data yang dihapus tidak bisa dikembalikan.', false)) {
                $this->info('Dibatalkan.');
                return self::SUCCESS;
            }
        }

        $restoredStockCount = 0;
        $deletedMovements = 0;

        DB::transaction(function () use (&$restoredStockCount, &$deletedMovements) {
            // 1. Ambil semua invoice number untuk hapus stock_movements terkait
            $invoiceNumbers = Transaction::pluck('invoice_number')->toArray();

            // 2. Kembalikan stok jika diminta
            if ($this->option('restore-stock') !== false) {
                $items = TransactionItem::select('product_id', DB::raw('SUM(quantity) as total_qty'))
                    ->whereNotNull('product_id')
                    ->groupBy('product_id')
                    ->get();

                foreach ($items as $item) {
                    $product = Product::find($item->product_id);
                    if ($product) {
                        $product->stock_quantity += $item->total_qty;
                        $product->save();
                        $restoredStockCount++;
                    }
                }
            }

            // 3. Hapus stock_movements type=out yang reference-nya adalah invoice_number transaksi
            if (! empty($invoiceNumbers)) {
                $deletedMovements = StockMovement::where('type', 'out')
                    ->whereIn('reference', $invoiceNumbers)
                    ->delete();
            }

            // 4. Hapus transaction_items
            TransactionItem::query()->delete();

            // 5. Hapus transactions
            Transaction::query()->delete();
        });

        $this->newLine();
        $this->info('✅ Reset transaksi selesai!');
        $this->table(
            ['Metrik', 'Nilai'],
            [
                ['Transaksi dihapus', $transactionCount],
                ['Item transaksi dihapus', $itemCount],
                ['Stock movements dihapus', $deletedMovements],
                ['Stok dikembalikan (produk)', $restoredStockCount],
            ]
        );

        return self::SUCCESS;
    }
}
