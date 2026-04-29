<?php

use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public string $period = 'daily';
    public ?string $dateFrom = null;
    public ?string $dateTo = null;

    public function updatedPeriod(): void
    {
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->dateFrom = null;
        $this->dateTo = null;
        $this->resetPage();
    }

    #[Computed]
    public function summary()
    {
        $query = DB::table('transactions')
            ->where('status', 'completed');

        if ($this->dateFrom) {
            $query->whereDate('created_at', '>=', $this->dateFrom);
        }
        if ($this->dateTo) {
            $query->whereDate('created_at', '<=', $this->dateTo);
        }

        $totalOmset = (clone $query)->sum('grand_total') ?? 0;

        $totalLaba = DB::table('transaction_items')
            ->join('transactions', 'transaction_items.transaction_id', '=', 'transactions.id')
            ->where('transactions.status', 'completed')
            ->when($this->dateFrom, fn ($q) => $q->whereDate('transactions.created_at', '>=', $this->dateFrom))
            ->when($this->dateTo, fn ($q) => $q->whereDate('transactions.created_at', '<=', $this->dateTo))
            ->selectRaw('SUM(transaction_items.subtotal - (transaction_items.cost_at_sale * transaction_items.quantity)) as laba')
            ->value('laba') ?? 0;

        return [
            'omset' => $totalOmset,
            'laba' => $totalLaba,
            'margin' => $totalOmset > 0 ? round(($totalLaba / $totalOmset) * 100, 1) : 0,
        ];
    }

    #[Computed]
    public function periods()
    {
        $periodExpr = $this->period === 'daily'
            ? "DATE(transactions.created_at)"
            : "DATE_FORMAT(transactions.created_at, '%Y-%m')";

        $periodsQuery = DB::table('transactions')
            ->selectRaw("{$periodExpr} as periode")
            ->where('status', 'completed')
            ->when($this->dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $this->dateFrom))
            ->when($this->dateTo, fn ($q) => $q->whereDate('created_at', '<=', $this->dateTo))
            ->distinct()
            ->orderByDesc('periode');

        $allPeriods = $periodsQuery->pluck('periode');
        $total = $allPeriods->count();
        $page = $this->getPage();
        $perPage = 20;

        $items = $allPeriods->forPage($page, $perPage)->map(function ($periode) {
            if ($this->period === 'daily') {
                $start = $periode . ' 00:00:00';
                $end = $periode . ' 23:59:59';
                $label = date('d M Y', strtotime($periode));
            } else {
                $start = $periode . '-01 00:00:00';
                $end = date('Y-m-t 23:59:59', strtotime($periode . '-01'));
                $label = date('F Y', strtotime($periode . '-01'));
            }

            $omset = DB::table('transactions')
                ->where('status', 'completed')
                ->whereBetween('created_at', [$start, $end])
                ->sum('grand_total') ?? 0;

            $laba = DB::table('transaction_items')
                ->join('transactions', 'transaction_items.transaction_id', '=', 'transactions.id')
                ->where('transactions.status', 'completed')
                ->whereBetween('transactions.created_at', [$start, $end])
                ->selectRaw('SUM(transaction_items.subtotal - (transaction_items.cost_at_sale * transaction_items.quantity)) as laba')
                ->value('laba') ?? 0;

            return (object) [
                'periode' => $periode,
                'label' => $label,
                'omset' => $omset,
                'laba' => $laba,
                'margin' => $omset > 0 ? round(($laba / $omset) * 100, 1) : 0,
            ];
        });

        return new \Illuminate\Pagination\LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }
}; ?>

<div class="space-y-6">
    {{-- Summary Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rh-card rh-animate-in p-5" style="animation-delay:0ms">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Total Omset</p>
                    <p class="mt-2 truncate text-2xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">
                        Rp {{ number_format($this->summary['omset'], 0, ',', '.') }}
                    </p>
                </div>
                <div class="flex size-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 ring-1 ring-brand-100 dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/20">
                    <flux:icon.banknotes class="size-5" />
                </div>
            </div>
        </div>

        <div class="rh-card rh-animate-in p-5" style="animation-delay:30ms">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Total Laba</p>
                    <p class="mt-2 truncate text-2xl font-semibold tracking-tight text-emerald-600 dark:text-emerald-400">
                        Rp {{ number_format($this->summary['laba'], 0, ',', '.') }}
                    </p>
                </div>
                <div class="flex size-10 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 ring-1 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20">
                    <flux:icon.arrow-trending-up class="size-5" />
                </div>
            </div>
        </div>

        <div class="rh-card rh-animate-in p-5" style="animation-delay:60ms">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Margin Rata-rata</p>
                    <p class="mt-2 truncate text-2xl font-semibold tracking-tight text-sky-600 dark:text-sky-400">
                        {{ $this->summary['margin'] }}%
                    </p>
                </div>
                <div class="flex size-10 items-center justify-center rounded-xl bg-sky-50 text-sky-600 ring-1 ring-sky-100 dark:bg-sky-500/10 dark:text-sky-300 dark:ring-sky-500/20">
                    <flux:icon.chart-pie class="size-5" />
                </div>
            </div>
        </div>
    </div>

    {{-- Filters --}}
    <flux:card class="p-4">
        <div class="flex flex-col sm:flex-row gap-4">
            <div class="w-full sm:w-40">
                <flux:select wire:model.live="period">
                    <option value="daily">Per Hari</option>
                    <option value="monthly">Per Bulan</option>
                </flux:select>
            </div>

            <div class="relative w-full sm:w-44">
                <flux:input
                    type="text"
                    icon="calendar-days"
                    placeholder="Dari tanggal"
                    value="{{ $dateFrom ? date('d/m/Y', strtotime($dateFrom)) : '' }}"
                    readonly
                    tabindex="-1"
                    aria-hidden="true"
                />
                <input
                    type="date"
                    wire:model.live="dateFrom"
                    aria-label="Dari tanggal"
                    class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                    style="z-index:10"
                    x-on:click="$el.showPicker()"
                />
            </div>

            <div class="relative w-full sm:w-44">
                <flux:input
                    type="text"
                    icon="calendar-days"
                    placeholder="Sampai tanggal"
                    value="{{ $dateTo ? date('d/m/Y', strtotime($dateTo)) : '' }}"
                    readonly
                    tabindex="-1"
                    aria-hidden="true"
                />
                <input
                    type="date"
                    wire:model.live="dateTo"
                    aria-label="Sampai tanggal"
                    class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                    style="z-index:10"
                    x-on:click="$el.showPicker()"
                />
            </div>

            @if ($dateFrom || $dateTo)
                <div>
                    <flux:button type="button" variant="outline" wire:click="clearFilters" class="text-rose-600 border-rose-200 hover:bg-rose-50 hover:border-rose-300 dark:border-rose-500/30 dark:text-rose-400 dark:hover:bg-rose-500/10">
                        <div class="flex items-center gap-1.5">
                            <flux:icon.x-mark class="size-4" />
                            <span>Hapus filter</span>
                        </div>
                    </flux:button>
                </div>
            @endif
        </div>
    </flux:card>

    {{-- Desktop Table --}}
    <div class="hidden lg:block">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 dark:border-zinc-700">
                        <th class="py-3 pr-4 text-left font-medium text-zinc-500 dark:text-zinc-400">Periode</th>
                        <th class="py-3 px-4 text-right font-medium text-zinc-500 dark:text-zinc-400">Omset</th>
                        <th class="py-3 px-4 text-right font-medium text-zinc-500 dark:text-zinc-400">Laba</th>
                        <th class="py-3 pl-4 text-right font-medium text-zinc-500 dark:text-zinc-400">Margin</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @forelse ($this->periods as $row)
                        <tr wire:key="{{ $row->periode }}">
                            <td class="py-3 pr-4">
                                <span class="font-medium">{{ $row->label }}</span>
                            </td>
                            <td class="py-3 px-4 text-right">
                                <span class="font-mono font-medium text-zinc-900 dark:text-zinc-100">
                                    Rp {{ number_format($row->omset, 0, ',', '.') }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-right">
                                <span class="font-mono font-medium {{ $row->laba >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                    Rp {{ number_format($row->laba, 0, ',', '.') }}
                                </span>
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold
                                    {{ $row->margin >= 20
                                        ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30'
                                        : ($row->margin >= 10
                                            ? 'bg-sky-50 text-sky-700 ring-1 ring-sky-200 dark:bg-sky-500/10 dark:text-sky-300 dark:ring-sky-500/30'
                                            : ($row->margin > 0
                                                ? 'bg-amber-50 text-amber-700 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30'
                                                : 'bg-rose-50 text-rose-700 ring-1 ring-rose-200 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-500/30')) }}">
                                    <span class="size-1.5 rounded-full {{ $row->margin >= 20 ? 'bg-emerald-500' : ($row->margin >= 10 ? 'bg-sky-500' : ($row->margin > 0 ? 'bg-amber-500' : 'bg-rose-500')) }}"></span>
                                    {{ $row->margin }}%
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-8 text-center text-zinc-500">
                                @if ($dateFrom || $dateTo)
                                    Tidak ada data pada rentang tanggal yang dipilih
                                @else
                                    Belum ada transaksi. Data akan muncul setelah ada penjualan.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Mobile Cards --}}
    <div class="lg:hidden space-y-3">
        @forelse ($this->periods as $row)
            <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700 p-4 shadow-sm">
                <div class="flex items-center justify-between mb-3">
                    <span class="font-medium text-sm">{{ $row->label }}</span>
                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold
                        {{ $row->margin >= 20
                            ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30'
                            : ($row->margin >= 10
                                ? 'bg-sky-50 text-sky-700 ring-1 ring-sky-200 dark:bg-sky-500/10 dark:text-sky-300 dark:ring-sky-500/30'
                                : ($row->margin > 0
                                    ? 'bg-amber-50 text-amber-700 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30'
                                    : 'bg-rose-50 text-rose-700 ring-1 ring-rose-200 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-500/30')) }}">
                        {{ $row->margin }}%
                    </span>
                </div>
                <div class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <div class="text-xs text-zinc-400">Omset</div>
                        <div class="font-mono font-medium text-zinc-900 dark:text-zinc-100">
                            Rp {{ number_format($row->omset, 0, ',', '.') }}
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-zinc-400">Laba</div>
                        <div class="font-mono font-medium {{ $row->laba >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                            Rp {{ number_format($row->laba, 0, ',', '.') }}
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="text-center py-8 text-zinc-500">
                @if ($dateFrom || $dateTo)
                    Tidak ada data pada rentang tanggal yang dipilih
                @else
                    Belum ada transaksi. Data akan muncul setelah ada penjualan.
                @endif
            </div>
        @endforelse
    </div>

    <div class="mt-4">
        {{ $this->periods->links() }}
    </div>
</div>
