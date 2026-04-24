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
            ->orderBy('created_at', 'desc')
            ->paginate(20);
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
                        icon="calendar-days"
                        placeholder="Dari tanggal"
                        value="{{ $filterDateFrom ? date('d/m/Y', strtotime($filterDateFrom)) : '' }}"
                        readonly
                        tabindex="-1"
                        aria-hidden="true"
                    />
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
                        icon="calendar-days"
                        placeholder="Sampai tanggal"
                        value="{{ $filterDateTo ? date('d/m/Y', strtotime($filterDateTo)) : '' }}"
                        readonly
                        tabindex="-1"
                        aria-hidden="true"
                    />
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
                <div>
                    <flux:button type="button" variant="outline" wire:click="clearFilters" class="text-rose-600 border-rose-200 hover:bg-rose-50 hover:border-rose-300 dark:border-rose-500/30 dark:text-rose-400 dark:hover:bg-rose-500/10">
                        <div class="flex items-center gap-1.5">
                            <flux:icon.x-mark class="size-4" />
                            <span>Hapus filter</span>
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
</div>
