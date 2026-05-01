<?php

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public string $search = '';
    public ?string $filterType = null;
    public ?int $filterStore = null;
    public ?int $filterProduct = null;
    public ?string $filterDateFrom = null;
    public ?string $filterDateTo = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterType(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStore(): void
    {
        $this->resetPage();
    }

    public function updatedFilterProduct(): void
    {
        $this->resetPage();
    }

    public function updatedFilterDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedFilterDateTo(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->filterType = null;
        $this->filterStore = null;
        $this->filterProduct = null;
        $this->filterDateFrom = null;
        $this->filterDateTo = null;
        $this->resetPage();
    }

    #[Computed]
    public function movements()
    {
        return $this->movementQuery()->paginate(20);
    }

    #[Computed]
    public function printMovements()
    {
        return $this->movementQuery()->get();
    }

    #[Computed]
    public function printSummary(): array
    {
        $movements = $this->printMovements;

        return [
            'total' => $movements->count(),
            'in' => $movements->where('type', 'in')->sum('quantity'),
            'out' => $movements->where('type', 'out')->sum('quantity'),
            'adjustment' => $movements->where('type', 'adjustment')->sum('quantity'),
            'transfer' => $movements->where('type', 'transfer')->sum('quantity'),
        ];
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
    public function filterLabel(): string
    {
        $parts = [];

        if ($this->search) {
            $parts[] = 'Pencarian: ' . $this->search;
        }

        if ($this->filterType) {
            $parts[] = 'Tipe: ' . $this->getTypeLabel($this->filterType);
        }

        if ($this->filterStore) {
            $store = $this->stores->firstWhere('id', $this->filterStore);
            $parts[] = 'Cabang: ' . ($store?->name ?? 'Dipilih');
        }

        if ($this->filterProduct) {
            $product = $this->products->firstWhere('id', $this->filterProduct);
            $parts[] = 'Produk: ' . ($product?->name ?? 'Dipilih');
        }

        if ($this->filterDateFrom || $this->filterDateTo) {
            $from = $this->filterDateFrom ? date('d M Y', strtotime($this->filterDateFrom)) : 'Awal';
            $to = $this->filterDateTo ? date('d M Y', strtotime($this->filterDateTo)) : 'Sekarang';
            $parts[] = 'Tanggal: ' . $from . ' - ' . $to;
        }

        return $parts ? implode(' | ', $parts) : 'Semua pergerakan stok';
    }

    public function hasActiveFilter(): bool
    {
        return filled($this->search)
            || filled($this->filterType)
            || filled($this->filterStore)
            || filled($this->filterProduct)
            || filled($this->filterDateFrom)
            || filled($this->filterDateTo);
    }

    private function movementQuery()
    {
        return StockMovement::query()
            ->with(['product', 'store', 'toStore', 'user'])
            ->when($this->search, fn ($q) => $q->whereHas('product', function ($query) {
                $query->where('name', 'like', "%{$this->search}%")
                    ->orWhere('sku', 'like', "%{$this->search}%");
            }))
            ->when($this->filterType, fn ($q) => $q->where('type', $this->filterType))
            ->when($this->filterStore, fn ($q) => $q->where('store_id', $this->filterStore))
            ->when($this->filterProduct, fn ($q) => $q->where('product_id', $this->filterProduct))
            ->when($this->filterDateFrom, fn ($q) => $q->whereDate('created_at', '>=', $this->filterDateFrom))
            ->when($this->filterDateTo, fn ($q) => $q->whereDate('created_at', '<=', $this->filterDateTo))
            ->orderBy('created_at', 'desc');
    }

    #[Computed]
    public function stores()
    {
        return Store::orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function products()
    {
        return Product::orderBy('name')->get(['id', 'name', 'sku']);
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

    public function getTypeIcon(string $type): string
    {
        return match ($type) {
            'in' => 'arrow-down',
            'out' => 'arrow-up',
            'adjustment' => 'arrows-up-down',
            'transfer' => 'arrow-right-circle',
            default => 'minus',
        };
    }
}; ?>

<div>
    {{-- Filters --}}
    <flux:card class="mb-6">
        <div class="space-y-4">
            <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                <div class="flex flex-1 flex-col gap-4">
                    <div class="flex flex-col sm:flex-row gap-4">
                        {{-- Search --}}
                        <div class="flex-1">
                            <flux:input wire:model.live.debounce.300ms="search" placeholder="Cari produk (nama/SKU)...">
                                <x-slot name="leading">
                                    <flux:icon.magnifying-glass class="size-4 text-zinc-400" />
                                </x-slot>
                            </flux:input>
                        </div>

                        {{-- Filter Type --}}
                        <div class="w-full sm:w-40">
                            <flux:select wire:model.live="filterType">
                                <option value="">Semua Tipe</option>
                                <option value="in">Masuk</option>
                                <option value="out">Keluar</option>
                                <option value="adjustment">Penyesuaian</option>
                                <option value="transfer">Transfer</option>
                            </flux:select>
                        </div>

                        {{-- Filter Store --}}
                        <div class="w-full sm:w-48">
                            <flux:select wire:model.live="filterStore">
                                <option value="">Semua Cabang</option>
                                @foreach ($this->stores as $store)
                                    <option value="{{ $store->id }}">{{ $store->name }}</option>
                                @endforeach
                            </flux:select>
                        </div>
                    </div>

                    <div class="flex flex-col sm:flex-row gap-4">
                        {{-- Filter Product --}}
                        <div class="w-full sm:w-64">
                            <flux:select wire:model.live="filterProduct">
                                <option value="">Semua Produk</option>
                                @foreach ($this->products as $product)
                                    <option value="{{ $product->id }}">{{ $product->name }}</option>
                                @endforeach
                            </flux:select>
                        </div>

                        {{-- Date From --}}
                        <div class="relative w-full sm:w-44">
                            <flux:input
                                type="text"
                                placeholder="Dari tanggal"
                                value="{{ $filterDateFrom ? date('d/m/Y', strtotime($filterDateFrom)) : '' }}"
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
                                wire:model.live="filterDateFrom"
                                aria-label="Dari tanggal"
                                class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                                style="z-index:10"
                                x-on:click="$el.showPicker()"
                            />
                        </div>

                        {{-- Date To --}}
                        <div class="relative w-full sm:w-44">
                            <flux:input
                                type="text"
                                placeholder="Sampai tanggal"
                                value="{{ $filterDateTo ? date('d/m/Y', strtotime($filterDateTo)) : '' }}"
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
                                wire:model.live="filterDateTo"
                                aria-label="Sampai tanggal"
                                class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                                style="z-index:10"
                                x-on:click="$el.showPicker()"
                            />
                        </div>

                        {{-- Clear Filters --}}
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
                </div>

                <div class="flex justify-end">
                    <flux:button
                        type="button"
                        variant="primary"
                        x-on:click="$dispatch('modal-show', { name: 'stock-print-modal' })"
                    >
                        <div class="flex items-center gap-2">
                            <flux:icon.printer class="size-4" />
                            <span>Cetak Laporan</span>
                        </div>
                    </flux:button>
                </div>
            </div>
        </div>
    </flux:card>

    {{-- Desktop Table (hidden on mobile) --}}
    <div class="hidden lg:block">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Tanggal</flux:table.column>
                <flux:table.column>Tipe</flux:table.column>
                <flux:table.column>Produk</flux:table.column>
                <flux:table.column>Cabang</flux:table.column>
                <flux:table.column>Qty</flux:table.column>
                <flux:table.column>Referensi</flux:table.column>
                <flux:table.column>Oleh</flux:table.column>
                <flux:table.column>Catatan</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->movements as $movement)
                    <flux:table.row :key="$movement->id">
                        {{-- Tanggal --}}
                        <flux:table.cell>
                            <div class="text-sm">{{ $movement->created_at->format('d M Y') }}</div>
                            <div class="text-xs text-zinc-500">{{ $movement->created_at->format('H:i') }}</div>
                        </flux:table.cell>
                        
                        {{-- Tipe --}}
                        <flux:table.cell>
                            <flux:badge 
                                size="sm" 
                                :color="$this->getTypeColor($movement->type)"
                                class="flex items-center gap-1"
                            >
                                <flux:icon :name="$this->getTypeIcon($movement->type)" class="size-3" />
                                {{ $this->getTypeLabel($movement->type) }}
                            </flux:badge>
                        </flux:table.cell>
                        
                        {{-- Produk --}}
                        <flux:table.cell>
                            <div class="font-medium">{{ $movement->product->name }}</div>
                            <div class="text-xs text-zinc-500">{{ $movement->product->sku }}</div>
                        </flux:table.cell>
                        
                        {{-- Cabang --}}
                        <flux:table.cell>
                            @if ($movement->type === 'transfer' && $movement->toStore)
                                <div class="flex items-center gap-1 text-sm">
                                    <span>{{ $movement->store->name }}</span>
                                    <flux:icon.arrow-right class="size-3 text-blue-500 shrink-0" />
                                    <span>{{ $movement->toStore->name }}</span>
                                </div>
                            @else
                                {{ $movement->store->name }}
                            @endif
                        </flux:table.cell>

                        {{-- Quantity --}}
                        <flux:table.cell>
                            <span class="font-mono font-medium {{ $movement->type === 'out' ? 'text-red-600' : ($movement->type === 'transfer' ? 'text-blue-600' : 'text-green-600') }}">
                                {{ $movement->type === 'out' ? '-' : ($movement->type === 'transfer' ? '⇄' : '+') }}{{ $movement->quantity }}
                            </span>
                        </flux:table.cell>
                        
                        {{-- Referensi --}}
                        <flux:table.cell>
                            @if ($movement->reference)
                                <code class="text-xs bg-zinc-100 dark:bg-zinc-800 px-2 py-1 rounded">{{ $movement->reference }}</code>
                            @else
                                <span class="text-zinc-400">-</span>
                            @endif
                        </flux:table.cell>
                        
                        {{-- Oleh --}}
                        <flux:table.cell>
                            <div class="text-sm">{{ $movement->user->name }}</div>
                        </flux:table.cell>
                        
                        {{-- Catatan --}}
                        <flux:table.cell>
                            <div class="text-sm truncate max-w-xs" title="{{ $movement->note }}">
                                {{ $movement->note ?: '-' }}
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="8" class="text-center text-zinc-500 py-8">
                            @if ($search || $filterType || $filterStore || $filterProduct || $filterDateFrom || $filterDateTo)
                                Tidak ada data yang cocok dengan filter
                            @else
                                Belum ada pergerakan stok. Silakan tambah stok masuk terlebih dahulu.
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    {{-- Mobile Card View (hidden on desktop) --}}
    <div class="lg:hidden space-y-3">
        @forelse ($this->movements as $movement)
            <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700 p-4 shadow-sm">
                {{-- Header: Tanggal & Tipe --}}
                <div class="flex items-center justify-between mb-3">
                    <div class="text-sm text-zinc-500">
                        {{ $movement->created_at->format('d M Y') }} · {{ $movement->created_at->format('H:i') }}
                    </div>
                    <flux:badge 
                        size="sm" 
                        :color="$this->getTypeColor($movement->type)"
                        class="flex items-center gap-1"
                    >
                        <flux:icon :name="$this->getTypeIcon($movement->type)" class="size-3" />
                        {{ $this->getTypeLabel($movement->type) }}
                    </flux:badge>
                </div>

                {{-- Produk --}}
                <div class="mb-3">
                    <div class="font-semibold text-zinc-900 dark:text-white">{{ $movement->product->name }}</div>
                    <div class="text-xs text-zinc-500">{{ $movement->product->sku }}</div>
                </div>

                {{-- Info Grid --}}
                <div class="grid grid-cols-2 gap-3 text-sm mb-3">
                    <div>
                        <div class="text-xs text-zinc-400">Cabang</div>
                        @if ($movement->type === 'transfer' && $movement->toStore)
                            <div class="font-medium text-sm">
                                {{ $movement->store->name }}
                                <flux:icon.arrow-right class="inline size-3 text-blue-500" />
                                {{ $movement->toStore->name }}
                            </div>
                        @else
                            <div class="font-medium">{{ $movement->store->name }}</div>
                        @endif
                    </div>
                    <div>
                        <div class="text-xs text-zinc-400">Jumlah</div>
                        <span class="font-mono font-semibold {{ $movement->type === 'out' ? 'text-red-600' : ($movement->type === 'transfer' ? 'text-blue-600' : 'text-green-600') }}">
                            {{ $movement->type === 'out' ? '-' : ($movement->type === 'transfer' ? '⇄' : '+') }}{{ $movement->quantity }}
                        </span>
                    </div>
                    <div>
                        <div class="text-xs text-zinc-400">Oleh</div>
                        <div class="font-medium truncate">{{ $movement->user->name }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-zinc-400">Referensi</div>
                        @if ($movement->reference)
                            <code class="text-xs bg-zinc-100 dark:bg-zinc-800 px-1.5 py-0.5 rounded">{{ $movement->reference }}</code>
                        @else
                            <span class="text-zinc-400">-</span>
                        @endif
                    </div>
                </div>

                {{-- Catatan --}}
                @if ($movement->note)
                    <div class="pt-3 border-t border-zinc-100 dark:border-zinc-800">
                        <div class="text-xs text-zinc-400 mb-1">Catatan</div>
                        <div class="text-sm text-zinc-600 dark:text-zinc-300">{{ $movement->note }}</div>
                    </div>
                @endif
            </div>
        @empty
            <div class="text-center py-8 text-zinc-500">
                @if ($search || $filterType || $filterStore || $filterProduct || $filterDateFrom || $filterDateTo)
                    Tidak ada data yang cocok dengan filter
                @else
                    Belum ada pergerakan stok. Silakan tambah stok masuk terlebih dahulu.
                @endif
            </div>
        @endforelse
    </div>

    <div class="mt-4">
        {{ $this->movements->links() }}
    </div>

    {{-- Print Preview Modal --}}
    <flux:modal name="stock-print-modal" class="max-w-6xl w-[calc(100%-2rem)] mx-4">
        <div class="mb-4 flex items-center gap-2">
            <div class="flex size-9 items-center justify-center rounded-lg bg-brand-50 text-brand-600 ring-1 ring-inset ring-brand-100 dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/20">
                <flux:icon.printer class="size-4" />
            </div>
            <div>
                <div class="text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">Preview Cetak Pergerakan Stok</div>
                <div class="text-[11px] text-zinc-500">Laporan mengikuti filter yang sedang dipilih</div>
            </div>
        </div>

        <div id="stock-report-content" class="max-h-[65vh] overflow-auto rounded-lg bg-white p-6 text-black ring-1 ring-zinc-200 shadow-inner">
            <div class="text-center">
                <div class="text-xl font-bold uppercase">{{ $this->storeInfo['name'] }}</div>
                @if ($this->storeInfo['address'])
                    <div class="mt-1 text-sm">{{ $this->storeInfo['address'] }}</div>
                @endif
                @if ($this->storeInfo['phone'])
                    <div class="text-sm">Telp: {{ $this->storeInfo['phone'] }}</div>
                @endif
                <div class="mt-4 border-y border-black py-2 text-sm font-semibold uppercase">
                    Laporan Pergerakan Stok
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

            <div class="mt-5 grid grid-cols-5 gap-3 text-sm">
                <div class="rounded border border-zinc-300 p-3">
                    <div class="text-xs uppercase text-zinc-500">Total Data</div>
                    <div class="mt-1 font-mono font-bold">{{ number_format($this->printSummary['total'], 0, ',', '.') }}</div>
                </div>
                <div class="rounded border border-zinc-300 p-3">
                    <div class="text-xs uppercase text-zinc-500">Masuk</div>
                    <div class="mt-1 font-mono font-bold">+{{ number_format($this->printSummary['in'], 0, ',', '.') }}</div>
                </div>
                <div class="rounded border border-zinc-300 p-3">
                    <div class="text-xs uppercase text-zinc-500">Keluar</div>
                    <div class="mt-1 font-mono font-bold">-{{ number_format($this->printSummary['out'], 0, ',', '.') }}</div>
                </div>
                <div class="rounded border border-zinc-300 p-3">
                    <div class="text-xs uppercase text-zinc-500">Penyesuaian</div>
                    <div class="mt-1 font-mono font-bold">{{ number_format($this->printSummary['adjustment'], 0, ',', '.') }}</div>
                </div>
                <div class="rounded border border-zinc-300 p-3">
                    <div class="text-xs uppercase text-zinc-500">Transfer</div>
                    <div class="mt-1 font-mono font-bold">{{ number_format($this->printSummary['transfer'], 0, ',', '.') }}</div>
                </div>
            </div>

            <table class="mt-5 w-full border-collapse text-xs">
                <thead>
                    <tr>
                        <th class="border border-zinc-400 bg-zinc-100 px-2 py-2 text-left">Tanggal</th>
                        <th class="border border-zinc-400 bg-zinc-100 px-2 py-2 text-left">Tipe</th>
                        <th class="border border-zinc-400 bg-zinc-100 px-2 py-2 text-left">Produk</th>
                        <th class="border border-zinc-400 bg-zinc-100 px-2 py-2 text-left">Cabang</th>
                        <th class="border border-zinc-400 bg-zinc-100 px-2 py-2 text-right">Qty</th>
                        <th class="border border-zinc-400 bg-zinc-100 px-2 py-2 text-left">Referensi</th>
                        <th class="border border-zinc-400 bg-zinc-100 px-2 py-2 text-left">Oleh</th>
                        <th class="border border-zinc-400 bg-zinc-100 px-2 py-2 text-left">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->printMovements as $movement)
                        <tr>
                            <td class="border border-zinc-300 px-2 py-2">
                                {{ $movement->created_at->format('d M Y H:i') }}
                            </td>
                            <td class="border border-zinc-300 px-2 py-2">
                                {{ $this->getTypeLabel($movement->type) }}
                            </td>
                            <td class="border border-zinc-300 px-2 py-2">
                                <div class="font-semibold">{{ $movement->product->name }}</div>
                                <div>{{ $movement->product->sku }}</div>
                            </td>
                            <td class="border border-zinc-300 px-2 py-2">
                                @if ($movement->type === 'transfer' && $movement->toStore)
                                    {{ $movement->store->name }} -> {{ $movement->toStore->name }}
                                @else
                                    {{ $movement->store->name }}
                                @endif
                            </td>
                            <td class="border border-zinc-300 px-2 py-2 text-right font-mono">
                                {{ $movement->type === 'out' ? '-' : ($movement->type === 'transfer' ? '' : '+') }}{{ $movement->quantity }}
                            </td>
                            <td class="border border-zinc-300 px-2 py-2">
                                {{ $movement->reference ?: '-' }}
                            </td>
                            <td class="border border-zinc-300 px-2 py-2">
                                {{ $movement->user->name }}
                            </td>
                            <td class="border border-zinc-300 px-2 py-2">
                                {{ $movement->note ?: '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="border border-zinc-300 px-3 py-8 text-center text-zinc-500">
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
                x-on:click="window.raflyPrintStockReport()"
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
        window.raflyPrintStockReport = function () {
            const content = document.getElementById('stock-report-content');
            if (!content) {
                console.error('[raflyPrintStockReport] #stock-report-content not found in DOM');
                alert('Laporan belum siap. Silakan tutup dan buka kembali preview.');
                return;
            }

            const existing = document.getElementById('rafly-stock-print-frame');
            if (existing) existing.remove();

            const iframe = document.createElement('iframe');
            iframe.id = 'rafly-stock-print-frame';
            iframe.setAttribute('aria-hidden', 'true');
            iframe.style.cssText = 'position:fixed;right:-9999px;bottom:-9999px;width:1100px;height:700px;border:0;';

            iframe.onload = function () {
                setTimeout(function () {
                    try {
                        iframe.contentWindow.focus();
                        iframe.contentWindow.print();
                    } catch (e) {
                        console.error('[raflyPrintStockReport] Print failed:', e);
                        alert('Gagal membuka dialog print: ' + e.message);
                    }
                }, 150);
            };

            const styleTags = Array.from(
                document.querySelectorAll('link[rel="stylesheet"], style')
            ).map(function (el) { return el.outerHTML; }).join('');

            const html =
                '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Laporan Pergerakan Stok</title>' +
                styleTags +
                '<style>' +
                '@page { margin: 10mm; size: A4 landscape; }' +
                'html, body { margin: 0; padding: 0; background: #fff !important; color: #000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }' +
                'body { font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; font-size: 11px; line-height: 1.35; }' +
                '#stock-report-content { max-height: none !important; overflow: visible !important; padding: 0 !important; background: #fff !important; color: #000 !important; box-shadow: none !important; border: none !important; width: 100% !important; }' +
                '#stock-report-content * { color: #000 !important; visibility: visible !important; }' +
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
