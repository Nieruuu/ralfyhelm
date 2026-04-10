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

    public function mount(): void
    {
        // Default ke cabang user saat ini jika ada
        $this->store_id = auth()->user()->store_id;
    }

    #[Computed]
    public function products()
    {
        return Product::orderBy('name')->get(['id', 'name', 'sku', 'cost_price']);
    }

    #[Computed]
    public function stores()
    {
        return Store::orderBy('name')->get(['id', 'name']);
    }

    public function updatedProductId($value): void
    {
        if ($value) {
            $product = Product::find($value);
            if ($product) {
                $this->cost_price = $product->cost_price;
            }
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
                    {{-- Produk (Searchable) --}}
                    <div class="md:col-span-2">
                        <flux:field>
                            <flux:label>Produk <span class="text-red-500">*</span></flux:label>
                            <flux:select wire:model.live="product_id" required>
                                <option value="">-- Cari Produk --</option>
                                @foreach ($this->products as $product)
                                    <option value="{{ $product->id }}">
                                        {{ $product->name }} ({{ $product->sku }})
                                        @if ($product->cost_price)
                                            - HPP: Rp {{ number_format($product->cost_price, 0, ',', '.') }}
                                        @endif
                                    </option>
                                @endforeach
                            </flux:select>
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
                            <flux:input 
                                wire:model="cost_price" 
                                type="number"
                                min="0"
                                placeholder="Harga modal per unit"
                            />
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
