<?php

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Transaction;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    #[Computed]
    public function stats()
    {
        $today = now()->startOfDay();
        $thisMonth = now()->startOfMonth();

        return [
            'sales_today' => Transaction::whereDate('created_at', $today)->sum('grand_total'),
            'sales_month' => Transaction::whereDate('created_at', '>=', $thisMonth)->sum('grand_total'),
            'transactions_today' => Transaction::whereDate('created_at', $today)->count(),
            'low_stock_products' => Product::whereHas('productStocks', function ($q) {
                $q->where('quantity', '<=', 5);
            })->count(),
        ];
    }

    #[Computed]
    public function lowStockProducts()
    {
        return Product::with(['category', 'productStocks.store'])
            ->whereHas('productStocks', function ($q) {
                $q->where('quantity', '<=', 5);
            })
            ->withSum('productStocks as total_stock', 'quantity')
            ->orderBy('name')
            ->limit(10)
            ->get();
    }

    #[Computed]
    public function topProducts()
    {
        return Product::select('products.*')
            ->join('transaction_items', 'products.id', '=', 'transaction_items.product_id')
            ->join('transactions', 'transaction_items.transaction_id', '=', 'transactions.id')
            ->selectRaw('SUM(transaction_items.quantity) as total_sold')
            ->whereDate('transactions.created_at', '>=', now()->subDays(30))
            ->groupBy('products.id')
            ->orderByDesc('total_sold')
            ->limit(5)
            ->get();
    }

    #[Computed]
    public function recentTransactions()
    {
        return Transaction::with(['store', 'user'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();
    }

    #[Computed]
    public function recentStockMovements()
    {
        return StockMovement::with(['product', 'store', 'user'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();
    }

    public function getTypeLabel(string $type): string
    {
        return match ($type) {
            'in' => 'Masuk',
            'out' => 'Keluar',
            'adjustment' => 'Penyesuaian',
            default => $type,
        };
    }

    public function getTypeColor(string $type): string
    {
        return match ($type) {
            'in' => 'green',
            'out' => 'red',
            'adjustment' => 'yellow',
            default => 'zinc',
        };
    }
}; ?>

<div class="space-y-6">
    {{-- Stats Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        {{-- Sales Today --}}
        <flux:card class="bg-gradient-to-br from-blue-500 to-blue-600 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-blue-100 text-sm">Penjualan Hari Ini</p>
                    <p class="text-2xl font-bold">Rp {{ number_format($this->stats['sales_today'], 0, ',', '.') }}</p>
                </div>
                <flux:icon.banknotes class="size-10 text-blue-200" />
            </div>
        </flux:card>

        {{-- Sales This Month --}}
        <flux:card class="bg-gradient-to-br from-purple-500 to-purple-600 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-purple-100 text-sm">Penjualan Bulan Ini</p>
                    <p class="text-2xl font-bold">Rp {{ number_format($this->stats['sales_month'], 0, ',', '.') }}</p>
                </div>
                <flux:icon.chart-bar class="size-10 text-purple-200" />
            </div>
        </flux:card>

        {{-- Transactions Today --}}
        <flux:card class="bg-gradient-to-br from-green-500 to-green-600 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-green-100 text-sm">Transaksi Hari Ini</p>
                    <p class="text-2xl font-bold">{{ $this->stats['transactions_today'] }}</p>
                </div>
                <flux:icon.shopping-cart class="size-10 text-green-200" />
            </div>
        </flux:card>

        {{-- Low Stock Alert --}}
        <flux:card class="bg-gradient-to-br from-red-500 to-red-600 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-red-100 text-sm">Stok Menipis</p>
                    <p class="text-2xl font-bold">{{ $this->stats['low_stock_products'] }}</p>
                </div>
                <flux:icon.exclamation-triangle class="size-10 text-red-200" />
            </div>
        </flux:card>
    </div>

    {{-- Main Content Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Low Stock Products --}}
        <flux:card>
            <div class="flex items-center justify-between mb-4">
                <flux:heading size="lg">Stok Menipis (≤5)</flux:heading>
                <flux:badge color="red" size="sm">{{ $this->lowStockProducts->count() }} Produk</flux:badge>
            </div>

            @if ($this->lowStockProducts->count() > 0)
                <div class="space-y-3">
                    @foreach ($this->lowStockProducts as $product)
                        <div class="flex items-center justify-between p-3 bg-red-50 dark:bg-red-900/20 rounded-lg border border-red-200 dark:border-red-800">
                            <div>
                                <div class="font-medium">{{ $product->name }}</div>
                                <div class="text-sm text-zinc-500">{{ $product->category->name }}</div>
                            </div>
                            <flux:badge color="red" size="sm">
                                Stok: {{ $product->total_stock }}
                            </flux:badge>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="text-center text-zinc-500 py-8">
                    <flux:icon.check-circle class="size-12 mx-auto mb-2 text-green-500" />
                    <p>Semua stok aman</p>
                </div>
            @endif
        </flux:card>

        {{-- Top Selling Products --}}
        <flux:card>
            <flux:heading size="lg" class="mb-4">Produk Terlaris (30 Hari)</flux:heading>

            @if ($this->topProducts->count() > 0)
                <div class="space-y-3">
                    @foreach ($this->topProducts as $index => $product)
                        <div class="flex items-center gap-4">
                            <div class="w-8 h-8 rounded-full bg-zinc-100 dark:bg-zinc-800 flex items-center justify-center font-bold text-sm">
                                {{ $index + 1 }}
                            </div>
                            <div class="flex-1">
                                <div class="font-medium">{{ $product->name }}</div>
                                <div class="text-sm text-zinc-500">{{ $product->category->name ?? 'Umum' }}</div>
                            </div>
                            <div class="text-right">
                                <div class="font-medium">{{ $product->total_sold }} unit</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="text-center text-zinc-500 py-8">
                    <p>Belum ada data penjualan</p>
                </div>
            @endif
        </flux:card>

        {{-- Recent Transactions --}}
        <flux:card>
            <flux:heading size="lg" class="mb-4">Transaksi Terbaru</flux:heading>

            @if ($this->recentTransactions->count() > 0)
                <div class="space-y-3">
                    @foreach ($this->recentTransactions as $transaction)
                        <div class="flex items-center justify-between p-3 bg-zinc-50 dark:bg-zinc-800/50 rounded-lg">
                            <div>
                                <div class="font-medium">{{ $transaction->invoice_number }}</div>
                                <div class="text-sm text-zinc-500">
                                    {{ $transaction->store->name }} • {{ $transaction->user->name }}
                                </div>
                                <div class="text-xs text-zinc-400">
                                    {{ $transaction->created_at->diffForHumans() }}
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="font-medium">Rp {{ number_format($transaction->grand_total, 0, ',', '.') }}</div>
                                <flux:badge size="sm" color="zinc">{{ ucfirst($transaction->payment_method) }}</flux:badge>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="text-center text-zinc-500 py-8">
                    <p>Belum ada transaksi</p>
                </div>
            @endif
        </flux:card>

        {{-- Recent Stock Movements --}}
        <flux:card>
            <flux:heading size="lg" class="mb-4">Pergerakan Stok Terbaru</flux:heading>

            @if ($this->recentStockMovements->count() > 0)
                <div class="space-y-3">
                    @foreach ($this->recentStockMovements as $movement)
                        <div class="flex items-center justify-between p-3 bg-zinc-50 dark:bg-zinc-800/50 rounded-lg">
                            <div class="flex items-center gap-3">
                                <flux:badge size="sm" :color="$this->getTypeColor($movement->type)">
                                    {{ $this->getTypeLabel($movement->type) }}
                                </flux:badge>
                                <div>
                                    <div class="font-medium">{{ $movement->product->name }}</div>
                                    <div class="text-sm text-zinc-500">
                                        {{ $movement->store->name }} • {{ $movement->user->name }}
                                    </div>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="font-medium {{ $movement->type === 'out' ? 'text-red-500' : 'text-green-500' }}">
                                    {{ $movement->type === 'out' ? '-' : '+' }}{{ $movement->quantity }}
                                </div>
                                <div class="text-xs text-zinc-400">
                                    {{ $movement->created_at->diffForHumans() }}
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="text-center text-zinc-500 py-8">
                    <p>Belum ada pergerakan stok</p>
                </div>
            @endif
        </flux:card>
    </div>
</div>
