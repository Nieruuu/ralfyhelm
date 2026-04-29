<?php

use App\Models\Category;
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
            'sales_today' => Transaction::completed()->whereDate('created_at', $today)->sum('grand_total'),
            'sales_month' => Transaction::completed()->whereDate('created_at', '>=', $thisMonth)->sum('grand_total'),
            'profit_today' => \DB::table('transaction_items')->join('transactions', 'transaction_items.transaction_id', '=', 'transactions.id')->where('transactions.status', 'completed')->whereDate('transactions.created_at', $today)->selectRaw('SUM(transaction_items.subtotal - (transaction_items.cost_at_sale * transaction_items.quantity)) as profit')->value('profit') ?? 0,
            'profit_month' => \DB::table('transaction_items')->join('transactions', 'transaction_items.transaction_id', '=', 'transactions.id')->where('transactions.status', 'completed')->whereDate('transactions.created_at', '>=', $thisMonth)->selectRaw('SUM(transaction_items.subtotal - (transaction_items.cost_at_sale * transaction_items.quantity)) as profit')->value('profit') ?? 0,
            'transactions_today' => Transaction::completed()->whereDate('created_at', $today)->count(),
            'low_stock_products' => Product::where('stock_quantity', '<=', 3)->count(),
        ];
    }

    #[Computed]
    public function lowStockProducts()
    {
        return Product::with('category')
            ->where('stock_quantity', '<=', 3)
            ->orderBy('stock_quantity')
            ->limit(10)
            ->get();
    }

    #[Computed]
    public function totalLowStockCount(): int
    {
        return Product::where('stock_quantity', '<=', 3)->count();
    }

    #[Computed]
    public function topProducts()
    {
        return Product::select('products.*')
            ->join('transaction_items', 'products.id', '=', 'transaction_items.product_id')
            ->join('transactions', 'transaction_items.transaction_id', '=', 'transactions.id')
            ->where('transactions.status', 'completed')
            ->selectRaw('SUM(transaction_items.quantity) as total_sold')
            ->whereDate('transactions.created_at', '>=', now()->subDays(30))
            ->with('category')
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

    public function getStatusStyles(string $status): string
    {
        return match ($status) {
            'voided' => 'bg-rose-50 text-rose-700 ring-rose-200 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-500/30',
            default  => 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30',
        };
    }

    public function getStatusLabel(string $status): string
    {
        return match ($status) {
            'voided' => 'BATAL',
            default  => 'SUKSES',
        };
    }

    #[Computed]
    public function recentStockMovements()
    {
        return StockMovement::with(['product', 'store', 'toStore', 'user'])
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
            'transfer' => 'Transfer',
            default => $type,
        };
    }

    public function getTypeColor(string $type): string
    {
        return match ($type) {
            'in' => 'green',
            'out' => 'red',
            'adjustment' => 'yellow',
            'transfer' => 'blue',
            default => 'zinc',
        };
    }

    #[Computed]
    public function salesTrend()
    {
        $days = collect(range(6, 0))->map(function ($i) {
            $date = now()->subDays($i)->startOfDay();
            $label = $date->format('d M');
            $omset = Transaction::completed()->whereDate('created_at', $date)->sum('grand_total');
            return ['label' => $label, 'omset' => (float) $omset];
        });
        return $days;
    }

    #[Computed]
    public function topCategories()
    {
        $categorySales = \DB::table('transaction_items')
            ->select('products.category_id', \DB::raw('SUM(transaction_items.quantity) as total_sold'))
            ->join('products', 'transaction_items.product_id', '=', 'products.id')
            ->join('transactions', 'transaction_items.transaction_id', '=', 'transactions.id')
            ->where('transactions.status', 'completed')
            ->whereDate('transactions.created_at', '>=', now()->subDays(30))
            ->groupBy('products.category_id')
            ->orderByDesc('total_sold')
            ->limit(5)
            ->get();

        return $categorySales->map(function ($row) {
            $category = \App\Models\Category::find($row->category_id);
            return [
                'id' => $row->category_id,
                'name' => $category?->name ?? 'Tanpa Kategori',
                'total_sold' => (int) $row->total_sold,
            ];
        });
    }
}; ?>

<div class="space-y-8">
    {{-- Stats Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {{-- Omset Hari Ini --}}
        <div class="rh-stat-card rh-animate-in" style="animation-delay:0ms">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Omset Hari
                        Ini</p>
                    <p class="mt-2 truncate text-2xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">
                        Rp {{ number_format($this->stats['sales_today'], 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-500">{{ now()->translatedFormat('l, d M Y') }}
                    </p>
                </div>
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 ring-1 ring-inset ring-brand-100 dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/20">
                    <flux:icon.banknotes class="size-5" />
                </div>
            </div>
        </div>

        {{-- Profit Hari Ini --}}
        <div class="rh-stat-card rh-animate-in" style="animation-delay:30ms">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Laba Hari
                        Ini</p>
                    <p
                        class="mt-2 truncate text-2xl font-semibold tracking-tight text-emerald-600 dark:text-emerald-400">
                        Rp {{ number_format($this->stats['profit_today'], 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-500">
                        Margin
                        {{ $this->stats['sales_today'] > 0 ? round(($this->stats['profit_today'] / $this->stats['sales_today']) * 100, 1) : 0 }}%
                    </p>
                </div>
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 ring-1 ring-inset ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20">
                    <flux:icon.arrow-trending-up class="size-5" />
                </div>
            </div>
        </div>

        {{-- Omset Bulan Ini --}}
        <div class="rh-stat-card rh-animate-in" style="animation-delay:90ms">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Omset Bulan
                        Ini</p>
                    <p class="mt-2 truncate text-2xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">
                        Rp {{ number_format($this->stats['sales_month'], 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-500">{{ now()->translatedFormat('F Y') }}</p>
                </div>
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 ring-1 ring-inset ring-indigo-100 dark:bg-indigo-500/10 dark:text-indigo-300 dark:ring-indigo-500/20">
                    <flux:icon.banknotes class="size-5" />
                </div>
            </div>
        </div>

        {{-- Laba Bulan Ini --}}
        <div class="rh-stat-card rh-animate-in" style="animation-delay:120ms">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Laba Bulan
                        Ini</p>
                    <p
                        class="mt-2 truncate text-2xl font-semibold tracking-tight text-emerald-600 dark:text-emerald-400">
                        Rp {{ number_format($this->stats['profit_month'], 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-500">
                        Margin
                        {{ $this->stats['sales_month'] > 0 ? round(($this->stats['profit_month'] / $this->stats['sales_month']) * 100, 1) : 0 }}%
                    </p>
                </div>
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 ring-1 ring-inset ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20">
                    <flux:icon.arrow-trending-up class="size-5" />
                </div>
            </div>
        </div>

        {{-- Transaksi Hari Ini --}}
        <div class="rh-stat-card rh-animate-in" style="animation-delay:60ms">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Transaksi
                        Hari Ini</p>
                    <p class="mt-2 text-2xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">
                        {{ $this->stats['transactions_today'] }}
                        <span class="ml-1 text-sm font-normal text-zinc-400">transaksi</span>
                    </p>
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-500">Total hari ini</p>
                </div>
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-600 ring-1 ring-inset ring-sky-100 dark:bg-sky-500/10 dark:text-sky-300 dark:ring-sky-500/20">
                    <flux:icon.shopping-cart class="size-5" />
                </div>
            </div>
        </div>

        {{-- Stok Menipis --}}
        <div class="rh-stat-card rh-animate-in" style="animation-delay:150ms">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Stok Menipis
                    </p>
                    <p class="mt-2 text-2xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">
                        {{ $this->stats['low_stock_products'] }}
                        <span class="ml-1 text-sm font-normal text-zinc-400">produk</span>
                    </p>
                    <p
                        class="mt-1 text-xs {{ $this->stats['low_stock_products'] > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-zinc-500' }}">
                        {{ $this->stats['low_stock_products'] > 0 ? 'Perlu perhatian' : 'Semua aman' }}
                    </p>
                </div>
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600 ring-1 ring-inset ring-amber-100 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/20">
                    <flux:icon.exclamation-triangle class="size-5" />
                </div>
            </div>
        </div>
    </div>

    {{-- Charts --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Sales Trend (Area Chart) --}}
        <section class="rh-card rh-animate-in p-5 lg:col-span-2" style="animation-delay:180ms">
            <header class="mb-4 flex items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">Tren Omset</h3>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">7 hari terakhir</p>
                </div>
            </header>
            @php
                $trendData = $this->salesTrend;
                $trendLabels = $trendData->pluck('label')->values();
                $trendSeries = $trendData->pluck('omset')->values();
            @endphp
            <div
                x-data="{ init() {
                    const chart = new ApexCharts(this.$el, {
                        chart: { type: 'area', height: 260, fontFamily: 'Inter, ui-sans-serif, system-ui, sans-serif', toolbar: { show: false }, animations: { enabled: true } },
                        series: [{ name: 'Omset', data: {{ $trendSeries->toJson() }} }],
                        xaxis: { categories: {{ $trendLabels->toJson() }}, labels: { style: { colors: '#a1a1aa', fontSize: '11px' } }, axisBorder: { show: false }, axisTicks: { show: false } },
                        yaxis: { labels: { style: { colors: '#a1a1aa', fontSize: '11px' }, formatter: (val) => val >= 1000000 ? (val/1000000).toFixed(1)+'jt' : val >= 1000 ? (val/1000).toFixed(0)+'rb' : val } },
                        grid: { borderColor: document.documentElement.classList.contains('dark') ? '#3f3f46' : '#e4e4e7', strokeDashArray: 4 },
                        tooltip: { theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light', y: { formatter: (val) => 'Rp ' + String(val).replace(/\B(?=(\d{3})+(?!\d))/g, '.') } },
                        dataLabels: { enabled: false },
                        stroke: { curve: 'smooth', width: 3 },
                        fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.35, opacityTo: 0.05, stops: [0, 100] } },
                        colors: ['#2563eb'],
                        legend: { show: false },
                    });
                    chart.render();
                }}"
                class="w-full"
            ></div>
        </section>

        {{-- Top Categories (Donut Chart) --}}
        <section class="rh-card rh-animate-in p-5" style="animation-delay:210ms">
            <header class="mb-4 flex items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">Kategori Terlaris</h3>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">30 hari terakhir (qty terjual)</p>
                </div>
            </header>
            @php
                $catData = $this->topCategories;
            @endphp
            @if ($catData->count() > 0)
                @php
                    $catLabels = $catData->pluck('name')->values();
                    $catSeries = $catData->pluck('total_sold')->values();
                @endphp
                <div
                    x-data="{ init() {
                        const chart = new ApexCharts(this.$el, {
                            chart: { type: 'donut', height: 260, fontFamily: 'Inter, ui-sans-serif, system-ui, sans-serif', toolbar: { show: false } },
                            series: {{ $catSeries->toJson() }},
                            labels: {{ $catLabels->toJson() }},
                            plotOptions: { pie: { donut: { size: '65%' } } },
                            dataLabels: { enabled: true, formatter: function(val) { return val.toFixed(0) + '%' } },
                            legend: { position: 'bottom', fontSize: '11px', markers: { size: 6 } },
                            tooltip: { theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light', y: { formatter: (val) => val + ' unit' } },
                            grid: { borderColor: document.documentElement.classList.contains('dark') ? '#3f3f46' : '#e4e4e7' },
                            colors: ['#2563eb', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6'],
                        });
                        chart.render();
                    }}"
                    class="w-full"
                ></div>
            @else
                <div class="flex flex-col items-center justify-center py-10 text-center">
                    <div class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-500 dark:ring-zinc-700">
                        <flux:icon.chart-pie class="size-6" />
                    </div>
                    <p class="mt-3 text-sm font-medium text-zinc-700 dark:text-zinc-300">Belum ada data</p>
                </div>
            @endif
        </section>
    </div>

    {{-- Main Content Grid --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- Low Stock Products --}}
        <section class="rh-card rh-animate-in p-6" style="animation-delay:240ms">
            <header class="mb-5 flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-base font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">Stok Menipis</h3>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">Produk dengan stok ≤ 3 unit</p>
                </div>
                @if ($this->totalLowStockCount > 0)
                    <div class="flex items-center gap-2">
                        <span
                            class="rh-chip bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30">
                            <span class="size-1.5 rounded-full bg-amber-500"></span>
                            {{ $this->totalLowStockCount }} produk
                        </span>
                        <a href="{{ route('inventory.produk') }}" wire:navigate
                            class="text-xs font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400 dark:hover:text-brand-300">
                            Lihat semua →
                        </a>
                    </div>
                @endif
            </header>

            @if ($this->lowStockProducts->count() > 0)
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($this->lowStockProducts as $product)
                        <li
                            class="group flex items-center justify-between gap-3 py-3 transition-colors first:pt-0 last:pb-0">
                            <div class="min-w-0">
                                <div class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">
                                    {{ $product->name }}</div>
                                <div
                                    class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                                    <span class="truncate">{{ $product->category?->name ?? 'Tanpa Kategori' }}</span>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <div class="h-1.5 w-16 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                                    <div class="h-full rounded-full bg-amber-500 transition-all duration-500"
                                        style="width: {{ min(100, ($product->stock_quantity / 3) * 100) }}%"></div>
                                </div>
                                <span
                                    class="rh-chip bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30">
                                    {{ $product->stock_quantity }} unit
                                </span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="flex flex-col items-center justify-center py-10 text-center">
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 ring-1 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20">
                        <flux:icon.check-circle class="size-6" />
                    </div>
                    <p class="mt-3 text-sm font-medium text-zinc-700 dark:text-zinc-300">Semua stok aman</p>
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-500">Tidak ada produk yang perlu restock</p>
                </div>
            @endif
        </section>

        {{-- Top Selling Products --}}
        <section class="rh-card rh-animate-in p-6" style="animation-delay:300ms">
            <header class="mb-5 flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-base font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">Produk Terlaris
                    </h3>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">Top 5 dalam 30 hari terakhir</p>
                </div>
                <span
                    class="rh-chip bg-brand-50 text-brand-700 ring-brand-200 dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/30">
                    <flux:icon.fire class="size-3" />
                    30 hari
                </span>
            </header>

            @if ($this->topProducts->count() > 0)
                @php $maxSold = $this->topProducts->max('total_sold') ?: 1; @endphp
                <ol class="space-y-3">
                    @foreach ($this->topProducts as $index => $product)
                        <li class="group relative">
                            <div class="flex items-center gap-3">
                                <div
                                    class="flex size-8 shrink-0 items-center justify-center rounded-lg text-xs font-bold
                                    {{ $index === 0 ? 'bg-amber-50 text-amber-600 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30' : 'bg-zinc-100 text-zinc-600 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:ring-zinc-700' }}">
                                    {{ $index + 1 }}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">
                                        {{ $product->name }}</div>
                                    <div class="mt-0.5 truncate text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ $product->category->name ?? 'Umum' }}</div>
                                </div>
                                <div class="shrink-0 text-right">
                                    <div class="text-sm font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">
                                        {{ $product->total_sold }}</div>
                                    <div class="text-[11px] text-zinc-500">terjual</div>
                                </div>
                            </div>
                            <div class="mt-2 ml-11 h-1 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                                <div class="h-full rounded-full bg-gradient-to-r from-brand-500 to-brand-400 transition-all duration-700"
                                    style="width: {{ ($product->total_sold / $maxSold) * 100 }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ol>
            @else
                <div class="flex flex-col items-center justify-center py-10 text-center">
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-500 dark:ring-zinc-700">
                        <flux:icon.chart-bar class="size-6" />
                    </div>
                    <p class="mt-3 text-sm font-medium text-zinc-700 dark:text-zinc-300">Belum ada data penjualan</p>
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-500">Data akan muncul setelah transaksi pertama
                    </p>
                </div>
            @endif
        </section>

        {{-- Recent Transactions --}}
        <section class="rh-card rh-animate-in p-6" style="animation-delay:360ms">
            <header class="mb-5 flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-base font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">Transaksi
                        Terbaru</h3>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">5 transaksi paling baru dari semua
                        cabang</p>
                </div>
                <a href="{{ route('kasir.riwayat') }}" wire:navigate
                    class="text-xs font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400 dark:hover:text-brand-300">
                    Lihat semua →
                </a>
            </header>

            @if ($this->recentTransactions->count() > 0)
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($this->recentTransactions as $transaction)
                        @php
                            $methodStyles = match ($transaction->payment_method) {
                                'cash'
                                    => 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30',
                                'qris'
                                    => 'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-500/10 dark:text-violet-300 dark:ring-violet-500/30',
                                'edc'
                                    => 'bg-blue-50 text-blue-700 ring-blue-200 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/30',
                                default
                                    => 'bg-zinc-100 text-zinc-700 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:ring-zinc-700',
                            };
                            $methodLabel = match ($transaction->payment_method) {
                                'cash'  => 'Tunai',
                                'qris'  => 'QRIS',
                                'edc'   => 'Kartu',
                                default => strtoupper($transaction->payment_method),
                            };
                            $statusStyles = $this->getStatusStyles($transaction->status);
                            $statusLabel = $this->getStatusLabel($transaction->status);
                        @endphp
                        <li class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <div class="truncate font-mono text-xs font-semibold text-zinc-900 dark:text-zinc-100">
                                        {{ $transaction->invoice_number }}</div>
                                    <span class="rh-chip {{ $statusStyles }}">{{ $statusLabel }}</span>
                                </div>
                                <div
                                    class="mt-0.5 flex items-center gap-1.5 truncate text-xs text-zinc-500 dark:text-zinc-400">
                                    <flux:icon.building-storefront class="size-3" />
                                    <span class="truncate">{{ $transaction->store->name }}</span>
                                    <span>·</span>
                                    <span class="truncate">{{ $transaction->user->name }}</span>
                                </div>
                                <div class="mt-0.5 text-[11px] text-zinc-400 dark:text-zinc-500">
                                    {{ $transaction->created_at->diffForHumans() }}</div>
                            </div>
                            <div class="shrink-0 text-right">
                                <div class="text-sm font-semibold tabular-nums {{ $transaction->isVoided() ? 'text-rose-600 line-through decoration-2 dark:text-rose-400' : 'text-zinc-900 dark:text-zinc-100' }}">
                                    Rp {{ number_format($transaction->grand_total, 0, ',', '.') }}
                                </div>
                                <span
                                    class="rh-chip mt-1 {{ $methodStyles }}">{{ $methodLabel }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="flex flex-col items-center justify-center py-10 text-center">
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-500 dark:ring-zinc-700">
                        <flux:icon.receipt-refund class="size-6" />
                    </div>
                    <p class="mt-3 text-sm font-medium text-zinc-700 dark:text-zinc-300">Belum ada transaksi</p>
                </div>
            @endif
        </section>

        {{-- Recent Stock Movements --}}
        <section class="rh-card rh-animate-in p-6" style="animation-delay:420ms">
            <header class="mb-5 flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-base font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">Pergerakan Stok
                        Terbaru</h3>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">Audit trail masuk, keluar, dan
                        penyesuaian</p>
                </div>
                <a href="{{ route('inventory.pergerakan-stok') }}" wire:navigate
                    class="text-xs font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400 dark:hover:text-brand-300">
                    Lihat semua →
                </a>
            </header>

            @if ($this->recentStockMovements->count() > 0)
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($this->recentStockMovements as $movement)
                        @php
                            $typeStyles = match ($movement->type) {
                                'in'
                                    => 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30',
                                'out'
                                    => 'bg-rose-50 text-rose-700 ring-rose-200 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-500/30',
                                'adjustment'
                                    => 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30',
                                'transfer'
                                    => 'bg-blue-50 text-blue-700 ring-blue-200 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/30',
                                default
                                    => 'bg-zinc-100 text-zinc-700 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:ring-zinc-700',
                            };
                            $numberColor = match ($movement->type) {
                                'out' => 'text-rose-600 dark:text-rose-400',
                                'transfer' => 'text-blue-600 dark:text-blue-400',
                                default => 'text-emerald-600 dark:text-emerald-400',
                            };
                            $storeInfo =
                                $movement->type === 'transfer' && $movement->toStore
                                    ? "{$movement->store->name} → {$movement->toStore->name}"
                                    : $movement->store->name;
                        @endphp
                        <li class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="flex min-w-0 items-center gap-3">
                                <span
                                    class="rh-chip shrink-0 {{ $typeStyles }}">{{ $this->getTypeLabel($movement->type) }}</span>
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">
                                        {{ $movement->product->name }}</div>
                                    <div class="mt-0.5 truncate text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ $storeInfo }} · {{ $movement->user->name }}
                                    </div>
                                </div>
                            </div>
                            <div class="shrink-0 text-right">
                                <div class="text-sm font-semibold tabular-nums {{ $numberColor }}">
                                    {{ $movement->type === 'out' ? '−' : ($movement->type === 'transfer' ? '⇄' : '+') }}{{ $movement->quantity }}
                                </div>
                                <div class="text-[11px] text-zinc-400 dark:text-zinc-500">
                                    {{ $movement->created_at->diffForHumans() }}</div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="flex flex-col items-center justify-center py-10 text-center">
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-500 dark:ring-zinc-700">
                        <flux:icon.arrows-right-left class="size-6" />
                    </div>
                    <p class="mt-3 text-sm font-medium text-zinc-700 dark:text-zinc-300">Belum ada pergerakan stok</p>
                </div>
            @endif
        </section>
    </div>
</div>
