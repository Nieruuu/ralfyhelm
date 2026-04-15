<?php

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\Store;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public ?int $product_id = null;
    public ?int $store_id = null;
    public ?int $quantity = null;
    public string $reason = '';
    public string $note = '';

    public string $productSearch = '';
    public string $selectedProductName = '';
    public ?int $currentStock = null;

    public array $reasons = [
        'rusak'          => 'Barang Rusak',
        'hilang'         => 'Barang Hilang',
        'retur_supplier' => 'Retur ke Supplier',
        'stok_opname'    => 'Penyesuaian Stok Opname',
        'lainnya'        => 'Lainnya',
    ];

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
            ->get(['id', 'name', 'sku']);
    }

    #[Computed]
    public function stores()
    {
        return Store::orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function stockBreakdown()
    {
        if (!$this->product_id) {
            return collect();
        }

        $stocks = ProductStock::where('product_id', $this->product_id)
            ->pluck('quantity', 'store_id');

        return $this->stores->map(fn ($store) => [
            'id'       => $store->id,
            'name'     => $store->name,
            'quantity' => (int) ($stocks[$store->id] ?? 0),
        ]);
    }

    public function updatedProductSearch(): void
    {
        unset($this->products);
    }

    public function updatedStoreId(): void
    {
        $this->refreshCurrentStock();
    }

    public function selectProduct(int $productId): void
    {
        $product = Product::find($productId);
        if ($product) {
            $this->product_id = $product->id;
            $this->selectedProductName = "{$product->name} ({$product->sku})";
            $this->productSearch = '';
            $this->refreshCurrentStock();
        }
    }

    public function clearProduct(): void
    {
        $this->product_id = null;
        $this->selectedProductName = '';
        $this->productSearch = '';
        $this->currentStock = null;
    }

    private function refreshCurrentStock(): void
    {
        if ($this->product_id && $this->store_id) {
            $this->currentStock = (int) (ProductStock::where('product_id', $this->product_id)
                ->where('store_id', $this->store_id)
                ->value('quantity') ?? 0);
        } else {
            $this->currentStock = null;
        }
        unset($this->stockBreakdown);
    }

    public function confirmSave(): void
    {
        $this->validateInput();
        $this->dispatch('modal-show', name: 'stok-keluar-confirm');
    }

    private function validateInput(): array
    {
        return $this->validate([
            'product_id' => 'required|exists:products,id',
            'store_id'   => 'required|exists:stores,id',
            'quantity'   => 'required|integer|min:1',
            'reason'     => 'required|in:' . implode(',', array_keys($this->reasons)),
            'note'       => 'nullable|string|max:500',
        ]);
    }

    public function save(): void
    {
        $this->validateInput();

        try {
            DB::transaction(function () {
                $stock = ProductStock::where('product_id', $this->product_id)
                    ->where('store_id', $this->store_id)
                    ->lockForUpdate()
                    ->first();

                if (!$stock || $stock->quantity < $this->quantity) {
                    throw ValidationException::withMessages([
                        'quantity' => 'Jumlah melebihi stok saat ini (' . ($stock->quantity ?? 0) . ' unit).',
                    ]);
                }

                $stock->quantity -= $this->quantity;
                $stock->save();

                StockMovement::create([
                    'product_id' => $this->product_id,
                    'store_id'   => $this->store_id,
                    'user_id'    => auth()->id(),
                    'type'       => 'adjustment',
                    'quantity'   => $this->quantity,
                    'reference'  => $this->reason,
                    'note'       => $this->note,
                ]);
            });
        } catch (ValidationException $e) {
            $this->dispatch('modal-close', name: 'stok-keluar-confirm');
            throw $e;
        }

        $product = Product::find($this->product_id);
        $store = Store::find($this->store_id);

        Flux::toast(variant: 'success', text: "Stok keluar dicatat. {$product->name} di {$store->name} berkurang {$this->quantity} unit.");
        $this->dispatch('modal-close', name: 'stok-keluar-confirm');
        $keepProductId = $this->product_id;
        $keepStoreId = $this->store_id;
        $this->resetForm();
        $this->product_id = $keepProductId;
        $this->store_id = $keepStoreId;
        if ($keepProductId) {
            $product = Product::find($keepProductId);
            if ($product) {
                $this->selectedProductName = "{$product->name} ({$product->sku})";
            }
        }
        $this->refreshCurrentStock();
    }

    public function resetForm(): void
    {
        $this->product_id = null;
        $this->selectedProductName = '';
        $this->productSearch = '';
        $this->store_id = auth()->user()->store_id;
        $this->quantity = null;
        $this->reason = '';
        $this->note = '';
        $this->currentStock = null;
        $this->resetValidation();
    }
}; ?>

<div>
    <flux:card>
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Stok Keluar / Penyesuaian</flux:heading>
                <flux:subheading>Catat pengurangan stok di luar penjualan POS (barang rusak, hilang, retur supplier, dsb.)</flux:subheading>
            </div>

            <form wire:submit="confirmSave" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {{-- Produk --}}
                    <div class="md:col-span-2">
                        <flux:field>
                            <flux:label>Produk <span class="text-red-500">*</span></flux:label>

                            @if ($product_id && $selectedProductName)
                                <div class="rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 dark:border-zinc-700 dark:bg-zinc-800">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <flux:icon.cube class="size-4 shrink-0 text-amber-600 dark:text-amber-400" />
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

                                    {{-- Breakdown stok per cabang --}}
                                    <div class="mt-2 pt-2 border-t border-zinc-200 dark:border-zinc-700">
                                        <div class="text-xs text-zinc-500 dark:text-zinc-400 mb-1.5">Stok per cabang:</div>
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach ($this->stockBreakdown as $row)
                                                @php
                                                    $isSelected = $store_id === $row['id'];
                                                    $isEmpty = $row['quantity'] <= 0;
                                                @endphp
                                                <button
                                                    type="button"
                                                    wire:click="$set('store_id', {{ $row['id'] }})"
                                                    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs transition-colors
                                                        {{ $isSelected
                                                            ? 'border-amber-500 bg-amber-50 text-amber-900 dark:border-amber-400 dark:bg-amber-950 dark:text-amber-100'
                                                            : 'border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800' }}"
                                                >
                                                    <span class="font-medium">{{ $row['name'] }}</span>
                                                    <span class="font-mono {{ $isEmpty ? 'text-red-500' : 'text-zinc-500 dark:text-zinc-400' }}">
                                                        {{ $row['quantity'] }}
                                                    </span>
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>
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
                                                        class="flex w-full items-center justify-between gap-3 border-b border-zinc-100 px-4 py-3 text-left transition-colors last:border-0 hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800"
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

                    {{-- Cabang --}}
                    <div>
                        <flux:field>
                            <flux:label>Cabang <span class="text-red-500">*</span></flux:label>
                            <flux:select wire:model.live="store_id" required>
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
                            <flux:label>
                                Jumlah Keluar <span class="text-red-500">*</span>
                                @if (!is_null($currentStock))
                                    <span class="text-zinc-400 text-xs">- Stok cabang terpilih: {{ $currentStock }}</span>
                                @endif
                            </flux:label>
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

                    {{-- Reason --}}
                    <div>
                        <flux:field>
                            <flux:label>Alasan <span class="text-red-500">*</span></flux:label>
                            <flux:select wire:model="reason" required>
                                <option value="">-- Pilih Alasan --</option>
                                @foreach ($reasons as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </flux:select>
                            <flux:error name="reason" />
                        </flux:field>
                    </div>

                    {{-- Note --}}
                    <div>
                        <flux:field>
                            <flux:label>Catatan <span class="text-zinc-400 text-xs">- Opsional tapi disarankan</span></flux:label>
                            <flux:input
                                wire:model="note"
                                placeholder="Detail: nomor batch, nama pegawai yang lapor, dsb."
                            />
                            <flux:error name="note" />
                        </flux:field>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-4 border-t dark:border-zinc-700">
                    <flux:button type="button" variant="ghost" wire:click="resetForm">
                        Reset
                    </flux:button>
                    <flux:button type="submit" variant="danger">
                        <div class="flex items-center gap-2">
                            <flux:icon.archive-box-x-mark class="size-4" />
                            <span>Catat Stok Keluar</span>
                        </div>
                    </flux:button>
                </div>
            </form>
        </div>
    </flux:card>

    {{-- Confirmation Modal --}}
    <flux:modal name="stok-keluar-confirm" class="max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Konfirmasi Stok Keluar</flux:heading>
                <flux:subheading>
                    Aksi ini akan mengurangi stok secara permanen. Periksa data di bawah sebelum melanjutkan.
                </flux:subheading>
            </div>

            <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/50 space-y-2 text-sm">
                <div class="flex justify-between gap-3">
                    <span class="text-zinc-500">Produk</span>
                    <span class="font-medium text-right">{{ $selectedProductName ?: '-' }}</span>
                </div>
                <div class="flex justify-between gap-3">
                    <span class="text-zinc-500">Jumlah keluar</span>
                    <span class="font-semibold text-red-600 dark:text-red-400">{{ $quantity ?? 0 }} unit</span>
                </div>
                <div class="flex justify-between gap-3">
                    <span class="text-zinc-500">Stok saat ini</span>
                    <span>{{ $currentStock ?? 0 }} unit</span>
                </div>
                <div class="flex justify-between gap-3">
                    <span class="text-zinc-500">Stok setelah</span>
                    <span class="font-medium">{{ max(($currentStock ?? 0) - ($quantity ?? 0), 0) }} unit</span>
                </div>
                <div class="flex justify-between gap-3">
                    <span class="text-zinc-500">Alasan</span>
                    <span class="font-medium">{{ $reasons[$reason] ?? '-' }}</span>
                </div>
                @if ($note)
                    <div class="flex justify-between gap-3">
                        <span class="text-zinc-500">Catatan</span>
                        <span class="font-medium text-right">{{ $note }}</span>
                    </div>
                @endif
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">Batal</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="save">Ya, Catat Stok Keluar</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
