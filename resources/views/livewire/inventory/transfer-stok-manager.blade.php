<?php

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\Store;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public ?int $from_store_id = null;
    public ?int $to_store_id = null;
    public ?int $product_id = null;
    public ?int $quantity = null;
    public string $note = '';

    // Product search
    public string $productSearch = '';
    public string $selectedProductName = '';

    public function mount(): void
    {
        $this->from_store_id = auth()->user()->store_id;
    }

    #[Computed]
    public function stores()
    {
        return Store::orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function products()
    {
        if (strlen($this->productSearch) < 1) {
            return collect();
        }

        return Product::where(function ($q) {
                $q->where('name', 'like', "%{$this->productSearch}%")
                  ->orWhere('sku', 'like', "%{$this->productSearch}%");
            })
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'sku']);
    }

    #[Computed]
    public function fromStoreStock(): ?int
    {
        if (!$this->product_id || !$this->from_store_id) {
            return null;
        }

        return ProductStock::where('product_id', $this->product_id)
            ->where('store_id', $this->from_store_id)
            ->value('quantity') ?? 0;
    }

    public function updatedProductSearch(): void
    {
        unset($this->products);
    }

    public function updatedFromStoreId(): void
    {
        unset($this->fromStoreStock);
    }

    public function updatedProductId(): void
    {
        unset($this->fromStoreStock);
    }

    public function selectProduct(int $productId): void
    {
        $product = Product::find($productId);
        if ($product) {
            $this->product_id = $product->id;
            $this->selectedProductName = "{$product->name} ({$product->sku})";
            $this->productSearch = '';
            unset($this->fromStoreStock);
        }
    }

    public function clearProduct(): void
    {
        $this->product_id = null;
        $this->selectedProductName = '';
        $this->productSearch = '';
        unset($this->fromStoreStock);
    }

    public function save(): void
    {
        $validated = $this->validate([
            'product_id'    => 'required|exists:products,id',
            'from_store_id' => 'required|exists:stores,id',
            'to_store_id'   => 'required|exists:stores,id|different:from_store_id',
            'quantity'      => 'required|integer|min:1',
            'note'          => 'nullable|string|max:500',
        ], [
            'to_store_id.different' => 'Cabang tujuan tidak boleh sama dengan cabang asal.',
        ]);

        $fromStock = ProductStock::where('product_id', $this->product_id)
            ->where('store_id', $this->from_store_id)
            ->first();

        if (!$fromStock || $fromStock->quantity < $this->quantity) {
            $available = $fromStock?->quantity ?? 0;
            $this->addError('quantity', "Stok tidak cukup. Stok tersedia: {$available} unit.");
            return;
        }

        $fromStore = Store::findOrFail($this->from_store_id);
        $toStore   = Store::findOrFail($this->to_store_id);
        $product   = Product::findOrFail($this->product_id);

        // Kurangi stok cabang asal
        $fromStock->decrement('quantity', $this->quantity);

        // Tambah stok cabang tujuan
        $toStock = ProductStock::firstOrNew([
            'product_id' => $this->product_id,
            'store_id'   => $this->to_store_id,
        ]);
        $toStock->quantity = ($toStock->quantity ?? 0) + $this->quantity;
        $toStock->save();

        // Catat satu stock_movement bertipe transfer
        StockMovement::create([
            'product_id'   => $this->product_id,
            'store_id'     => $this->from_store_id,
            'to_store_id'  => $this->to_store_id,
            'user_id'      => auth()->id(),
            'type'         => 'transfer',
            'quantity'     => $this->quantity,
            'note'         => $this->note,
        ]);

        Flux::toast(
            variant: 'success',
            text: "{$this->quantity} unit {$product->name} berhasil ditransfer dari {$fromStore->name} ke {$toStore->name}."
        );

        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->product_id = null;
        $this->selectedProductName = '';
        $this->productSearch = '';
        $this->from_store_id = auth()->user()->store_id;
        $this->to_store_id = null;
        $this->quantity = null;
        $this->note = '';
        $this->resetValidation();
        unset($this->fromStoreStock);
    }
}; ?>

<div>
    <flux:card>
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Form Transfer Stok</flux:heading>
                <flux:subheading>Pindahkan stok antar cabang. Stok cabang asal akan berkurang dan cabang tujuan akan bertambah.</flux:subheading>
            </div>

            <form wire:submit="save" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {{-- Produk (Search bar) --}}
                    <div class="md:col-span-2">
                        <flux:field>
                            <flux:label>Produk <span class="text-red-500">*</span></flux:label>

                            @if ($product_id && $selectedProductName)
                                <div class="flex items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 dark:border-zinc-700 dark:bg-zinc-800">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <flux:icon.cube class="size-4 shrink-0 text-blue-600 dark:text-blue-400" />
                                        <span class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $selectedProductName }}</span>
                                    </div>
                                    <button
                                        type="button"
                                        wire:click="clearProduct"
                                        class="shrink-0 rounded-md p-1 text-zinc-400 transition-colors hover:bg-zinc-200 hover:text-zinc-700 dark:hover:bg-zinc-700 dark:hover:text-zinc-200"
                                        aria-label="Ganti produk"
                                    >
                                        <flux:icon.x-mark class="size-4" />
                                    </button>
                                </div>
                            @else
                                <div class="relative">
                                    <flux:input
                                        wire:model.live.debounce.300ms="productSearch"
                                        placeholder="Ketik nama atau SKU produk..."
                                        autocomplete="off"
                                    >
                                        <x-slot name="leading">
                                            <flux:icon.magnifying-glass class="size-4 text-zinc-400" />
                                        </x-slot>
                                    </flux:input>

                                    @if (strlen($productSearch) >= 1 && $this->products->count() > 0)
                                        <div class="absolute z-40 mt-1 w-full overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
                                            <div class="max-h-60 overflow-y-auto">
                                                @foreach ($this->products as $product)
                                                    <button
                                                        type="button"
                                                        wire:click="selectProduct({{ $product->id }})"
                                                        class="flex w-full items-center gap-3 border-b border-zinc-100 px-4 py-3 text-left transition-colors last:border-0 hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800"
                                                    >
                                                        <div class="min-w-0">
                                                            <div class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $product->name }}</div>
                                                            <div class="mt-0.5 font-mono text-xs text-zinc-500">{{ $product->sku }}</div>
                                                        </div>
                                                    </button>
                                                @endforeach
                                            </div>
                                        </div>
                                    @elseif (strlen($productSearch) >= 1 && $this->products->count() === 0)
                                        <div class="absolute z-40 mt-1 w-full rounded-xl border border-zinc-200 bg-white p-3 text-center text-sm text-zinc-500 shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
                                            Produk tidak ditemukan
                                        </div>
                                    @endif
                                </div>
                            @endif

                            <flux:error name="product_id" />
                        </flux:field>
                    </div>

                    {{-- Cabang Asal --}}
                    <div>
                        <flux:field>
                            <flux:label>Cabang Asal <span class="text-red-500">*</span></flux:label>
                            <flux:select wire:model.live="from_store_id" required>
                                <option value="">-- Pilih Cabang Asal --</option>
                                @foreach ($this->stores as $store)
                                    <option value="{{ $store->id }}">{{ $store->name }}</option>
                                @endforeach
                            </flux:select>
                            <flux:error name="from_store_id" />

                            @if ($this->fromStoreStock !== null)
                                <flux:description>
                                    Stok tersedia:
                                    <span class="font-semibold {{ $this->fromStoreStock > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }}">
                                        {{ $this->fromStoreStock }} unit
                                    </span>
                                </flux:description>
                            @endif
                        </flux:field>
                    </div>

                    {{-- Cabang Tujuan --}}
                    <div>
                        <flux:field>
                            <flux:label>Cabang Tujuan <span class="text-red-500">*</span></flux:label>
                            <flux:select wire:model="to_store_id" required>
                                <option value="">-- Pilih Cabang Tujuan --</option>
                                @foreach ($this->stores as $store)
                                    @if ($store->id != $from_store_id)
                                        <option value="{{ $store->id }}">{{ $store->name }}</option>
                                    @endif
                                @endforeach
                            </flux:select>
                            <flux:error name="to_store_id" />
                        </flux:field>
                    </div>

                    {{-- Quantity --}}
                    <div>
                        <flux:field>
                            <flux:label>Jumlah Transfer <span class="text-red-500">*</span></flux:label>
                            <flux:input
                                wire:model="quantity"
                                type="number"
                                min="1"
                                placeholder="0"
                                required
                            />
                            <flux:error name="quantity" />
                        </flux:field>
                    </div>

                    {{-- Catatan --}}
                    <div>
                        <flux:field>
                            <flux:label>Catatan <span class="text-zinc-400 text-xs">- Opsional</span></flux:label>
                            <flux:input
                                wire:model="note"
                                placeholder="Alasan transfer, dll."
                            />
                            <flux:error name="note" />
                        </flux:field>
                    </div>
                </div>

                {{-- Arrow indicator --}}
                @if ($from_store_id && $to_store_id && $from_store_id != $to_store_id)
                    @php
                        $fromName = $this->stores->firstWhere('id', $from_store_id)?->name ?? '–';
                        $toName   = $this->stores->firstWhere('id', $to_store_id)?->name ?? '–';
                    @endphp
                    <div class="flex items-center justify-center gap-3 rounded-lg border border-blue-100 bg-blue-50 px-4 py-3 text-sm dark:border-blue-500/20 dark:bg-blue-500/10">
                        <span class="font-medium text-blue-800 dark:text-blue-300">{{ $fromName }}</span>
                        <flux:icon.arrow-right class="size-4 text-blue-500" />
                        <span class="font-medium text-blue-800 dark:text-blue-300">{{ $toName }}</span>
                        @if ($quantity)
                            <span class="ml-1 rounded-full bg-blue-100 px-2 py-0.5 font-mono text-xs font-semibold text-blue-700 dark:bg-blue-500/20 dark:text-blue-300">
                                {{ $quantity }} unit
                            </span>
                        @endif
                    </div>
                @endif

                <div class="flex justify-end gap-2 pt-4 border-t dark:border-zinc-700">
                    <flux:button type="button" variant="ghost" wire:click="resetForm">
                        Reset
                    </flux:button>
                    <flux:button type="submit" variant="primary">
                        <div class="flex items-center gap-2">
                            <flux:icon.arrow-right-circle class="size-4" />
                            <span>Proses Transfer</span>
                        </div>
                    </flux:button>
                </div>
            </form>
        </div>
    </flux:card>
</div>
