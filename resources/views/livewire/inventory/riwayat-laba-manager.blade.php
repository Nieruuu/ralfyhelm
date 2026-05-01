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
    public ?string $monthFrom = null;
    public ?string $monthTo = null;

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

    public function updatedMonthFrom(): void
    {
        $this->resetPage();
    }

    public function updatedMonthTo(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->dateFrom = null;
        $this->dateTo = null;
        $this->monthFrom = null;
        $this->monthTo = null;
        $this->resetPage();
    }

    private function activeRange(): array
    {
        if ($this->period === 'monthly') {
            return [
                $this->monthFrom ? $this->monthFrom . '-01 00:00:00' : null,
                $this->monthTo ? date('Y-m-t 23:59:59', strtotime($this->monthTo . '-01')) : null,
            ];
        }

        return [
            $this->dateFrom ? $this->dateFrom . ' 00:00:00' : null,
            $this->dateTo ? $this->dateTo . ' 23:59:59' : null,
        ];
    }

    public function hasActiveFilter(): bool
    {
        return $this->period === 'monthly'
            ? filled($this->monthFrom) || filled($this->monthTo)
            : filled($this->dateFrom) || filled($this->dateTo);
    }

    private function formatDateLabel(?string $date): ?string
    {
        return $date ? date('d M Y', strtotime($date)) : null;
    }

    private function formatMonthLabel(?string $month): ?string
    {
        return $month ? date('F Y', strtotime($month . '-01')) : null;
    }

    #[Computed]
    public function filterLabel(): string
    {
        if (! $this->hasActiveFilter()) {
            return $this->period === 'monthly' ? 'Semua bulan' : 'Semua tanggal';
        }

        if ($this->period === 'monthly') {
            $from = $this->formatMonthLabel($this->monthFrom) ?? 'Awal';
            $to = $this->formatMonthLabel($this->monthTo) ?? 'Sekarang';

            return "{$from} - {$to}";
        }

        $from = $this->formatDateLabel($this->dateFrom) ?? 'Awal';
        $to = $this->formatDateLabel($this->dateTo) ?? 'Sekarang';

        return "{$from} - {$to}";
    }

    #[Computed]
    public function storeInfo(): array
    {
        return [
            'name' => \App\Models\Setting::get('store_name', 'Rafly Helm'),
            'address' => \App\Models\Setting::get('store_address', ''),
            'phone' => \App\Models\Setting::get('store_phone', ''),
        ];
    }

    #[Computed]
    public function summary()
    {
        [$startDate, $endDate] = $this->activeRange();

        $query = DB::table('transactions')
            ->where('status', 'completed');

        if ($startDate) {
            $query->where('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $query->where('created_at', '<=', $endDate);
        }

        $totalOmset = (clone $query)->sum('grand_total') ?? 0;

        $totalLaba = DB::table('transaction_items')
            ->join('transactions', 'transaction_items.transaction_id', '=', 'transactions.id')
            ->where('transactions.status', 'completed')
            ->when($startDate, fn ($q) => $q->where('transactions.created_at', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->where('transactions.created_at', '<=', $endDate))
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
        $allPeriods = $this->periodKeys();
        $total = $allPeriods->count();
        $page = $this->getPage();
        $perPage = 20;

        $items = $allPeriods->forPage($page, $perPage)->map(fn ($periode) => $this->makePeriodRow($periode));

        return new \Illuminate\Pagination\LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    #[Computed]
    public function printRows()
    {
        return $this->periodKeys()->map(fn ($periode) => $this->makePeriodRow($periode));
    }

    private function periodKeys()
    {
        $periodExpr = $this->period === 'daily'
            ? "DATE(transactions.created_at)"
            : "DATE_FORMAT(transactions.created_at, '%Y-%m')";

        [$startDate, $endDate] = $this->activeRange();

        $periodsQuery = DB::table('transactions')
            ->selectRaw("{$periodExpr} as periode")
            ->where('status', 'completed')
            ->when($startDate, fn ($q) => $q->where('created_at', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->where('created_at', '<=', $endDate))
            ->distinct()
            ->orderByDesc('periode');

        return $periodsQuery->pluck('periode');
    }

    private function makePeriodRow(string $periode): object
    {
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
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-col sm:flex-row gap-4">
                <div class="w-full sm:w-40">
                    <flux:select wire:model.live="period">
                        <option value="daily">Per Hari</option>
                        <option value="monthly">Per Bulan</option>
                    </flux:select>
                </div>

            @if ($period === 'monthly')
                <div class="relative w-full sm:w-48">
                    <flux:input
                        type="text"
                        placeholder="Dari bulan"
                        value="{{ $monthFrom ? date('F Y', strtotime($monthFrom . '-01')) : '' }}"
                        readonly
                        tabindex="-1"
                        aria-hidden="true"
                    >
                        <x-slot name="leading">
                            <flux:icon.calendar-days class="size-4 text-zinc-400" />
                        </x-slot>
                    </flux:input>
                    <input
                        type="month"
                        wire:model.live="monthFrom"
                        aria-label="Dari bulan"
                        class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                        style="z-index:10"
                        x-on:click="$el.showPicker()"
                    />
                </div>

                <div class="relative w-full sm:w-48">
                    <flux:input
                        type="text"
                        placeholder="Sampai bulan"
                        value="{{ $monthTo ? date('F Y', strtotime($monthTo . '-01')) : '' }}"
                        readonly
                        tabindex="-1"
                        aria-hidden="true"
                    >
                        <x-slot name="leading">
                            <flux:icon.calendar-days class="size-4 text-zinc-400" />
                        </x-slot>
                    </flux:input>
                    <input
                        type="month"
                        wire:model.live="monthTo"
                        aria-label="Sampai bulan"
                        class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                        style="z-index:10"
                        x-on:click="$el.showPicker()"
                    />
                </div>
            @else
                <div class="relative w-full sm:w-44">
                    <flux:input
                        type="text"
                        placeholder="Dari tanggal"
                        value="{{ $dateFrom ? date('d/m/Y', strtotime($dateFrom)) : '' }}"
                        readonly
                        tabindex="-1"
                        aria-hidden="true"
                    >
                        <x-slot name="leading">
                            <flux:icon.calendar-days class="size-4 text-zinc-400" />
                        </x-slot>
                    </flux:input>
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
                        placeholder="Sampai tanggal"
                        value="{{ $dateTo ? date('d/m/Y', strtotime($dateTo)) : '' }}"
                        readonly
                        tabindex="-1"
                        aria-hidden="true"
                    >
                        <x-slot name="leading">
                            <flux:icon.calendar-days class="size-4 text-zinc-400" />
                        </x-slot>
                    </flux:input>
                    <input
                        type="date"
                        wire:model.live="dateTo"
                        aria-label="Sampai tanggal"
                        class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                        style="z-index:10"
                        x-on:click="$el.showPicker()"
                    />
                </div>
            @endif

            @if ($this->hasActiveFilter())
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

            <div class="flex justify-end">
                <flux:button
                    type="button"
                    variant="primary"
                    x-on:click="$dispatch('modal-show', { name: 'profit-print-modal' })"
                >
                    <div class="flex items-center gap-2">
                        <flux:icon.printer class="size-4" />
                        <span>Cetak Laporan</span>
                    </div>
                </flux:button>
            </div>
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
                                @if ($this->hasActiveFilter())
                                    Tidak ada data pada rentang yang dipilih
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
                @if ($this->hasActiveFilter())
                    Tidak ada data pada rentang yang dipilih
                @else
                    Belum ada transaksi. Data akan muncul setelah ada penjualan.
                @endif
            </div>
        @endforelse
    </div>

    <div class="mt-4">
        {{ $this->periods->links() }}
    </div>

    {{-- Print Preview Modal --}}
    <flux:modal name="profit-print-modal" class="max-w-4xl w-[calc(100%-2rem)] mx-4">
        <div class="mb-4 flex items-center gap-2">
            <div class="flex size-9 items-center justify-center rounded-lg bg-brand-50 text-brand-600 ring-1 ring-inset ring-brand-100 dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/20">
                <flux:icon.printer class="size-4" />
            </div>
            <div>
                <div class="text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">Preview Cetak Laporan</div>
                <div class="text-[11px] text-zinc-500">Laporan mengikuti filter yang sedang dipilih</div>
            </div>
        </div>

        <div id="profit-report-content" class="max-h-[65vh] overflow-auto rounded-lg bg-white p-6 text-black ring-1 ring-zinc-200 shadow-inner">
            <div class="text-center">
                <div class="text-xl font-bold uppercase">{{ $this->storeInfo['name'] }}</div>
                @if ($this->storeInfo['address'])
                    <div class="mt-1 text-sm">{{ $this->storeInfo['address'] }}</div>
                @endif
                @if ($this->storeInfo['phone'])
                    <div class="text-sm">Telp: {{ $this->storeInfo['phone'] }}</div>
                @endif
                <div class="mt-4 border-y border-black py-2 text-sm font-semibold uppercase">
                    Laporan Laba & Omset {{ $period === 'monthly' ? 'Bulanan' : 'Harian' }}
                </div>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-3 text-sm">
                <div>
                    <div class="text-zinc-500">Filter</div>
                    <div class="font-semibold">{{ $this->filterLabel }}</div>
                </div>
                <div class="text-right">
                    <div class="text-zinc-500">Dicetak</div>
                    <div class="font-semibold">{{ now()->format('d M Y H:i') }}</div>
                </div>
            </div>

            <div class="mt-5 grid grid-cols-3 gap-3 text-sm">
                <div class="rounded border border-zinc-300 p-3">
                    <div class="text-xs uppercase text-zinc-500">Total Omset</div>
                    <div class="mt-1 font-mono font-bold">Rp {{ number_format($this->summary['omset'], 0, ',', '.') }}</div>
                </div>
                <div class="rounded border border-zinc-300 p-3">
                    <div class="text-xs uppercase text-zinc-500">Total Laba</div>
                    <div class="mt-1 font-mono font-bold">Rp {{ number_format($this->summary['laba'], 0, ',', '.') }}</div>
                </div>
                <div class="rounded border border-zinc-300 p-3">
                    <div class="text-xs uppercase text-zinc-500">Margin</div>
                    <div class="mt-1 font-mono font-bold">{{ $this->summary['margin'] }}%</div>
                </div>
            </div>

            <table class="mt-5 w-full border-collapse text-sm">
                <thead>
                    <tr>
                        <th class="border border-zinc-400 bg-zinc-100 px-3 py-2 text-left">Periode</th>
                        <th class="border border-zinc-400 bg-zinc-100 px-3 py-2 text-right">Omset</th>
                        <th class="border border-zinc-400 bg-zinc-100 px-3 py-2 text-right">Laba</th>
                        <th class="border border-zinc-400 bg-zinc-100 px-3 py-2 text-right">Margin</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->printRows as $row)
                        <tr>
                            <td class="border border-zinc-300 px-3 py-2">{{ $row->label }}</td>
                            <td class="border border-zinc-300 px-3 py-2 text-right font-mono">Rp {{ number_format($row->omset, 0, ',', '.') }}</td>
                            <td class="border border-zinc-300 px-3 py-2 text-right font-mono">Rp {{ number_format($row->laba, 0, ',', '.') }}</td>
                            <td class="border border-zinc-300 px-3 py-2 text-right font-mono">{{ $row->margin }}%</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="border border-zinc-300 px-3 py-8 text-center text-zinc-500">
                                Tidak ada data untuk dicetak.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4 flex justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
            <flux:modal.close>
                <flux:button variant="ghost" type="button">Tutup</flux:button>
            </flux:modal.close>
            <button
                type="button"
                x-on:click="window.raflyPrintProfitReport()"
                class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm shadow-brand-600/20 transition-all hover:bg-brand-700 hover:shadow-md hover:shadow-brand-600/30 active:scale-[0.98] dark:bg-brand-500 dark:shadow-brand-500/20 dark:hover:bg-brand-400"
            >
                <flux:icon.printer class="size-4" />
                Cetak Laporan
            </button>
        </div>
    </flux:modal>

    {{-- Print via hidden iframe --}}
    @script
    <script>
        window.raflyPrintProfitReport = function () {
            const content = document.getElementById('profit-report-content');
            if (!content) {
                console.error('[raflyPrintProfitReport] #profit-report-content not found in DOM');
                alert('Laporan belum siap. Silakan tutup dan buka kembali preview.');
                return;
            }

            const existing = document.getElementById('rafly-profit-print-frame');
            if (existing) existing.remove();

            const iframe = document.createElement('iframe');
            iframe.id = 'rafly-profit-print-frame';
            iframe.setAttribute('aria-hidden', 'true');
            iframe.style.cssText = 'position:fixed;right:-9999px;bottom:-9999px;width:900px;height:700px;border:0;';

            iframe.onload = function () {
                setTimeout(function () {
                    try {
                        iframe.contentWindow.focus();
                        iframe.contentWindow.print();
                    } catch (e) {
                        console.error('[raflyPrintProfitReport] Print failed:', e);
                        alert('Gagal membuka dialog print: ' + e.message);
                    }
                }, 150);
            };

            const styleTags = Array.from(
                document.querySelectorAll('link[rel="stylesheet"], style')
            ).map(function (el) { return el.outerHTML; }).join('');

            const html =
                '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Laporan Laba Omset</title>' +
                styleTags +
                '<style>' +
                '@page { margin: 12mm; size: A4 portrait; }' +
                'html, body { margin: 0; padding: 0; background: #fff !important; color: #000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }' +
                'body { font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; font-size: 12px; line-height: 1.45; }' +
                '#profit-report-content { max-height: none !important; overflow: visible !important; padding: 0 !important; background: #fff !important; color: #000 !important; box-shadow: none !important; border: none !important; width: 100% !important; }' +
                '#profit-report-content * { color: #000 !important; visibility: visible !important; }' +
                'table { page-break-inside: auto; } tr { page-break-inside: avoid; page-break-after: auto; } thead { display: table-header-group; }' +
                '</style></head><body>' +
                content.outerHTML +
                '</body></html>';

            iframe.srcdoc = html;
            document.body.appendChild(iframe);
        };
    </script>
    @endscript
</div>
