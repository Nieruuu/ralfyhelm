<?php

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\Store;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    // Form fields
    public ?int $product_id = null;
    public ?int $store_id = null;
    public ?int $quantity = null;
    public ?float $cost_price = null;
    public string $note = '';
    public string $reference = '';

    // Product search
    public string $productSearch = '';
    public string $selectedProductName = '';

    public function mount(): void
    {
        $this->store_id = auth()->user()->store_id;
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
            ->get(['id', 'name', 'sku', 'cost_price']);
    }

    public function selectProduct(int $productId): void
    {
        $product = Product::find($productId);
        if ($product) {
            $this->product_id = $product->id;
            $this->selectedProductName = "{$product->name} ({$product->sku})";
            $this->cost_price = $product->cost_price;
            $this->productSearch = '';
        }
    }

    public function clearProduct(): void
    {
        $this->product_id = null;
        $this->selectedProductName = '';
        $this->cost_price = null;
        $this->productSearch = '';
    }

    #[Computed]
    public function stores()
    {
        return Store::orderBy('name')->get(['id', 'name']);
    }

    public function updatedProductSearch(): void
    {
        unset($this->products);
    }

    public function updatedCostPrice($value): void
    {
        if ($value !== null && $value !== '') {
            $this->cost_price = floatval(str_replace('.', '', $value));
        }
    }

    public function save(): void
    {
        $validated = $this->validate([
            'product_id' => 'required|exists:products,id',
            'store_id' => 'required|exists:stores,id',
            'quantity' => 'required|integer|min:1',
            'cost_price' => 'nullable|numeric|min:0',
            'reference' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:500',
        ]);

        $product = Product::findOrFail($this->product_id);
        $store = Store::findOrFail($this->store_id);

        // Update atau create product_stock
        $productStock = ProductStock::firstOrNew([
            'product_id' => $this->product_id,
            'store_id' => $this->store_id,
        ]);

        $oldQuantity = $productStock->quantity ?? 0;
        $productStock->quantity = $oldQuantity + $this->quantity;
        $productStock->save();

        // Update cost_price di product jika diisi dan berbeda
        if ($this->cost_price !== null && $this->cost_price != $product->cost_price) {
            $product->update(['cost_price' => $this->cost_price]);
        }

        // Insert stock_movements
        StockMovement::create([
            'product_id' => $this->product_id,
            'store_id' => $this->store_id,
            'user_id' => auth()->id(),
            'type' => 'in',
            'quantity' => $this->quantity,
            'reference' => $this->reference,
            'note' => $this->note,
        ]);

        Flux::toast(variant: 'success', text: "Stok masuk berhasil dicatat. {$product->name} di {$store->name} bertambah {$this->quantity} unit.");
        
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->product_id = null;
        $this->selectedProductName = '';
        $this->productSearch = '';
        $this->store_id = auth()->user()->store_id;
        $this->quantity = null;
        $this->cost_price = null;
        $this->note = '';
        $this->reference = '';
        $this->resetValidation();
    }
}; ?>

<div>
    <flux:card>
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Stok Masuk</flux:heading>
                <flux:subheading>Catat barang masuk dari supplier ke gudang/cabang</flux:subheading>
            </div>

            <form wire:submit="save" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {{-- Produk (Search bar) --}}
                    <div class="md:col-span-2">
                        <flux:field>
                            <flux:label>Produk <span class="text-red-500">*</span></flux:label>

                            @if ($product_id && $selectedProductName)
                                {{-- Selected product display --}}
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
                                {{-- Search input --}}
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
                                                        class="flex w-full items-center justify-between gap-3 border-b border-zinc-100 px-4 py-3 text-left transition-colors last:border-0 hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800"
                                                    >
                                                        <div class="min-w-0">
                                                            <div class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $product->name }}</div>
                                                            <div class="mt-0.5 font-mono text-xs text-zinc-500">{{ $product->sku }}</div>
                                                        </div>
                                                        @if ($product->cost_price)
                                                            <div class="shrink-0 text-right">
                                                                <div class="text-[10px] uppercase tracking-wide text-zinc-400">HPP</div>
                                                                <div class="text-sm font-semibold tabular-nums text-zinc-700 dark:text-zinc-300">
                                                                    Rp {{ number_format($product->cost_price, 0, ',', '.') }}
                                                                </div>
                                                            </div>
                                                        @endif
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

                    {{-- Cabang --}}
                    <div>
                        <flux:field>
                            <flux:label>Cabang <span class="text-red-500">*</span></flux:label>
                            <flux:select wire:model="store_id" required>
                                <option value="">-- Pilih Cabang --</option>
                                @foreach ($this->stores as $store)
                                    <option value="{{ $store->id }}">{{ $store->name }}</option>
                                @endforeach
                            </flux:select>
                            <flux:error name="store_id" />
                        </flux:field>
                    </div>

                    {{-- Quantity --}}
                    <div>
                        <flux:field>
                            <flux:label>Jumlah Masuk <span class="text-red-500">*</span></flux:label>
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

                    {{-- Cost Price --}}
                    <div>
                        <flux:field>
                            <flux:label>Harga Modal (HPP) <span class="text-zinc-400 text-xs">- Opsional, update jika berubah</span></flux:label>
                            <div
                                x-data
                                @input="if($event.target.matches('input')){let r=$event.target.value.replace(/[^0-9]/g,'');$event.target.value=r?r.replace(/\B(?=(\d{3})+(?!\d))/g,'.'):''}"
                                x-effect="{ const inp=$el.querySelector('input'); const n=parseInt($wire.cost_price)||0; if(inp&&inp!==document.activeElement) inp.value=n>0?String(n).replace(/\B(?=(\d{3})+(?!\d))/g,'.'):'' }"
                            >
                                <flux:input
                                    wire:model="cost_price"
                                    type="text"
                                    placeholder="Harga modal per unit"
                                />
                            </div>
                            <flux:error name="cost_price" />
                        </flux:field>
                    </div>

                    {{-- Reference --}}
                    <div>
                        <flux:field>
                            <flux:label>No. Referensi <span class="text-zinc-400 text-xs">- Opsional</span></flux:label>
                            <flux:input 
                                wire:model="reference" 
                                placeholder="Contoh: INV-2026-001"
                            />
                            <flux:error name="reference" />
                        </flux:field>
                    </div>

                    {{-- Note --}}
                    <div class="md:col-span-2">
                        <flux:field>
                            <flux:label>Catatan <span class="text-zinc-400 text-xs">- Opsional</span></flux:label>
                            <flux:textarea 
                                wire:model="note" 
                                placeholder="Catatan tambahan..."
                                rows="2"
                            />
                            <flux:error name="note" />
                        </flux:field>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-4 border-t dark:border-zinc-700">
                    <flux:button type="button" variant="ghost" wire:click="resetForm">
                        Reset
                    </flux:button>
                    <flux:button type="submit" variant="primary">
                        <div class="flex items-center gap-2">
                            <flux:icon.archive-box-arrow-down class="size-4" />
                            <span>Simpan Stok Masuk</span>
                        </div>
                    </flux:button>
                </div>
            </form>
        </div>
    </flux:card>
</div>
