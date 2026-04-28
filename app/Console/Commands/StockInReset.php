<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class StockInReset extends Command
{
    protected $signature = 'stock:reset-in
                            {--force : Langsung eksekusi tanpa konfirmasi}
                            {--zero : Set stok SEMUA produk ke 0 lalu hapus log stok masuk}';

    protected $description = 'Hapus semua data stok masuk (stock_movements type=in). Default: kurangi stok produk sesuai total masuk. Gunakan --zero untuk hard reset stok ke 0.';

    public function handle(): int
    {
        if ($this->option('zero')) {
            return $this->handleZero();
        }

        return $this->handleReverse();
    }

    private function handleReverse(): int
    {
        $totals = DB::table('stock_movements')
            ->select('product_id', DB::raw('SUM(quantity) as total_in'))
            ->where('type', 'in')
            ->groupBy('product_id')
            ->orderBy('product_id')
            ->get();

        if ($totals->isEmpty()) {
            $this->warn('Tidak ada data stok masuk (type=in) yang ditemukan.');
            return self::SUCCESS;
        }

        $products = Product::whereIn('id', $totals->pluck('product_id'))
            ->get(['id', 'name', 'stock_quantity'])
            ->keyBy('id');

        $rows = [];
        $grandTotalIn = 0;
        foreach ($totals as $row) {
            $product = $products->get($row->product_id);
            $name = $product?->name ?? "Produk #{$row->product_id}";
            $current = $product?->stock_quantity ?? 0;
            $after = max(0, $current - $row->total_in);
            $willBeNegative = ($current - $row->total_in) < 0;

            $rows[] = [
                'ID' => $row->product_id,
                'Nama Produk' => $name,
                'Stok Masuk' => $row->total_in,
                'Stok Saat Ini' => $current,
                'Stok Setelah' => $after . ($willBeNegative ? ' (!)' : ''),
            ];

            $grandTotalIn += $row->total_in;
        }

        $this->newLine();
        $this->info("Ditemukan {$totals->count()} produk dengan log stok masuk.");
        $this->info("Total unit stok masuk yang akan dihapus: {$grandTotalIn}");
        $this->newLine();
        $this->table(['ID', 'Nama Produk', 'Stok Masuk', 'Stok Saat Ini', 'Stok Setelah'], $rows);
        $this->newLine();

        if (! $this->option('force')) {
            if (! $this->confirm('Yakin ingin menghapus semua log stok masuk dan mengurangi stok produk sesuai tabel di atas?', false)) {
                $this->warn('Operasi dibatalkan.');
                return self::SUCCESS;
            }
        }

        $bar = $this->output->createProgressBar($totals->count());
        $bar->start();

        DB::transaction(function () use ($totals, $products, $bar) {
            foreach ($totals as $row) {
                $product = $products->get($row->product_id);
                if ($product) {
                    $newQty = max(0, $product->stock_quantity - $row->total_in);
                    $product->update(['stock_quantity' => $newQty]);
                }
                $bar->advance();
            }

            $deleted = DB::table('stock_movements')->where('type', 'in')->delete();
            $bar->finish();
            $this->newLine(2);
            $this->info("Berhasil menghapus {$deleted} log stok masuk dan mengupdate {$totals->count()} produk.");
        });

        return self::SUCCESS;
    }

    private function handleZero(): int
    {
        $productCount = Product::count();
        $inCount = DB::table('stock_movements')->where('type', 'in')->count();

        if ($productCount === 0 && $inCount === 0) {
            $this->warn('Tidak ada produk maupun log stok masuk.');
            return self::SUCCESS;
        }

        $this->newLine();
        $this->warn('PERHATIAN: Mode --zero akan mengosongkan stok SEMUA produk ke 0.');
        $this->newLine();
        $this->info('Ringkasan:');
        $this->line("  • Produk yang akan di-reset ke stok 0: {$productCount}");
        $this->line("  • Log stok masuk yang akan dihapus: {$inCount}");
        $this->newLine();
        $this->warn('Ini TIDAK akan mengembalikan stok dari transaksi penjualan yang sudah terjadi.');
        $this->warn('Gunakan history:clear jika ingin menghapus transaksi + kembalikan stok terjual.');
        $this->newLine();

        if (! $this->option('force')) {
            if (! $this->confirm('Yakin ingin mengosongkan stok semua produk ke 0?', false)) {
                $this->warn('Operasi dibatalkan.');
                return self::SUCCESS;
            }
        }

        DB::transaction(function () {
            Product::query()->update(['stock_quantity' => 0]);
            $deleted = DB::table('stock_movements')->where('type', 'in')->delete();
            $this->info("Berhasil mengosongkan stok semua produk dan menghapus {$deleted} log stok masuk.");
        });

        return self::SUCCESS;
    }
}
