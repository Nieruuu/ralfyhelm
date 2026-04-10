<?php

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    // Search & products
    public string $search = '';
    public ?int $selectedStoreId = null;

    // Cart (server-side)
    public array $cart = [];

    // Payment
    public string $paymentMethod = 'cash';
    public ?float $paidAmount = null;

    // Transaction data
    public string $invoiceNumber = '';
    public ?float $subtotal = 0;
    public ?float $discountTotal = 0;
    public ?float $serviceFeeTotal = 0;
    public ?float $grandTotal = 0;
    public ?float $changeAmount = 0;

    public function mount(): void
    {
        $this->selectedStoreId = auth()->user()->store_id;
        $this->generateInvoiceNumber();
    }

    public function generateInvoiceNumber(): void
    {
        $prefix = 'INV';
        $date = now()->format('Ymd');
        $random = strtoupper(substr(uniqid(), -4));
        $this->invoiceNumber = "{$prefix}-{$date}-{$random}";
    }

    #[Computed]
    public function products()
    {
        if (empty($this->search)) {
            return collect();
        }

        return Product::query()
            ->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                    ->orWhere('sku', 'like', "%{$this->search}%");
            })
            ->with(['productStocks' => function ($q) {
                $q->where('store_id', $this->selectedStoreId);
            }])
            ->limit(10)
            ->get();
    }

    #[Computed]
    public function stores()
    {
        return Store::orderBy('name')->get();
    }

    public function addToCart(int $productId): void
    {
        $product = Product::with(['productStocks' => function ($q) {
            $q->where('store_id', $this->selectedStoreId);
        }])->findOrFail($productId);

        $availableStock = $product->productStocks->first()?->quantity ?? 0;

        if ($availableStock <= 0) {
            Flux::toast(variant: 'danger', text: "Stok {$product->name} habis di cabang ini!");
            return;
        }

        // Check if already in cart
        $existingIndex = collect($this->cart)->search(function ($item) use ($productId) {
            return $item['product_id'] === $productId;
        });

        if ($existingIndex !== false) {
            // Increase qty
            if ($this->cart[$existingIndex]['quantity'] >= $availableStock) {
                Flux::toast(variant: 'warning', text: "Stok {$product->name} tidak mencukupi!");
                return;
            }
            $this->cart[$existingIndex]['quantity']++;
        } else {
            // Add new item
            $this->cart[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'price' => $product->price,
                'original_price' => $product->price,
                'quantity' => 1,
                'discount_amount' => 0,
                'service_fee' => 0,
                'available_stock' => $availableStock,
            ];
        }

        $this->search = '';
        $this->calculateTotals();
        Flux::toast(variant: 'success', text: "{$product->name} ditambahkan ke keranjang");
    }

    public function removeFromCart(int $index): void
    {
        unset($this->cart[$index]);
        $this->cart = array_values($this->cart);
        $this->calculateTotals();
    }

    public function updateCartItem(int $index, string $field, $value): void
    {
        if (!isset($this->cart[$index])) return;

        switch ($field) {
            case 'quantity':
                $qty = max(1, intval($value));
                if ($qty > $this->cart[$index]['available_stock']) {
                    Flux::toast(variant: 'warning', text: 'Stok tidak mencukupi!');
                    $qty = $this->cart[$index]['available_stock'];
                }
                $this->cart[$index]['quantity'] = $qty;
                break;

            case 'price':
                $this->cart[$index]['price'] = max(0, floatval($value));
                break;

            case 'discount':
                $this->cart[$index]['discount_amount'] = max(0, floatval($value));
                break;

            case 'service_fee':
                $this->cart[$index]['service_fee'] = max(0, floatval($value));
                break;
        }

        $this->calculateTotals();
    }

    public function calculateTotals(): void
    {
        $this->subtotal = 0;
        $this->discountTotal = 0;
        $this->serviceFeeTotal = 0;

        foreach ($this->cart as &$item) {
            $itemSubtotal = $item['price'] * $item['quantity'];
            $itemDiscount = $item['discount_amount'] * $item['quantity'];
            $itemServiceFee = $item['service_fee'] * $item['quantity'];

            $item['subtotal'] = $itemSubtotal - $itemDiscount + $itemServiceFee;

            $this->subtotal += $itemSubtotal;
            $this->discountTotal += $itemDiscount;
            $this->serviceFeeTotal += $itemServiceFee;
        }

        $this->grandTotal = $this->subtotal - $this->discountTotal + $this->serviceFeeTotal;
        $this->calculateChange();
    }

    public function calculateChange(): void
    {
        if ($this->paymentMethod === 'cash' && $this->paidAmount !== null) {
            $this->changeAmount = $this->paidAmount - $this->grandTotal;
        } else {
            $this->changeAmount = 0;
        }
    }

    public function updatedPaidAmount(): void
    {
        $this->calculateChange();
    }

    public function updatedPaymentMethod(): void
    {
        if ($this->paymentMethod !== 'cash') {
            $this->paidAmount = $this->grandTotal;
            $this->changeAmount = 0;
        } else {
            $this->paidAmount = null;
            $this->changeAmount = 0;
        }
    }

    public function processTransaction(): void
    {
        if (empty($this->cart)) {
            Flux::toast(variant: 'danger', text: 'Keranjang masih kosong!');
            return;
        }

        if (!$this->selectedStoreId) {
            Flux::toast(variant: 'danger', text: 'Pilih cabang terlebih dahulu!');
            return;
        }

        if ($this->paymentMethod === 'cash' && ($this->paidAmount === null || $this->paidAmount < $this->grandTotal)) {
            Flux::toast(variant: 'danger', text: 'Jumlah bayar tidak mencukupi!');
            return;
        }

        DB::transaction(function () {
            // Re-validate stock
            foreach ($this->cart as $item) {
                $productStock = ProductStock::where('product_id', $item['product_id'])
                    ->where('store_id', $this->selectedStoreId)
                    ->lockForUpdate()
                    ->first();

                $availableStock = $productStock?->quantity ?? 0;

                if ($availableStock < $item['quantity']) {
                    throw new \Exception("Stok {$item['name']} tidak mencukupi! Tersisa: {$availableStock}");
                }
            }

            // Create transaction
            $transaction = Transaction::create([
                'user_id' => auth()->id(),
                'store_id' => $this->selectedStoreId,
                'invoice_number' => $this->invoiceNumber,
                'payment_method' => $this->paymentMethod,
                'subtotal' => $this->subtotal,
                'discount_total' => $this->discountTotal,
                'service_fee_total' => $this->serviceFeeTotal,
                'grand_total' => $this->grandTotal,
                'paid_amount' => $this->paidAmount,
                'change_amount' => $this->changeAmount > 0 ? $this->changeAmount : 0,
            ]);

            // Create transaction items & update stock
            foreach ($this->cart as $item) {
                TransactionItem::create([
                    'transaction_id' => $transaction->id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['price'],
                    'discount_amount' => $item['discount_amount'],
                    'service_fee' => $item['service_fee'],
                    'subtotal' => $item['subtotal'],
                ]);

                // Update product stock
                $productStock = ProductStock::where('product_id', $item['product_id'])
                    ->where('store_id', $this->selectedStoreId)
                    ->first();

                if ($productStock) {
                    $productStock->quantity -= $item['quantity'];
                    $productStock->save();
                }

                // Insert stock movement
                StockMovement::create([
                    'product_id' => $item['product_id'],
                    'store_id' => $this->selectedStoreId,
                    'user_id' => auth()->id(),
                    'type' => 'out',
                    'quantity' => $item['quantity'],
                    'reference' => $this->invoiceNumber,
                    'note' => 'Penjualan POS',
                ]);
            }
        });

        Flux::toast(variant: 'success', text: "Transaksi berhasil! Invoice: {$this->invoiceNumber}");
        $this->resetTransaction();
    }

    public function resetTransaction(): void
    {
        $this->cart = [];
        $this->paymentMethod = 'cash';
        $this->paidAmount = null;
        $this->subtotal = 0;
        $this->discountTotal = 0;
        $this->serviceFeeTotal = 0;
        $this->grandTotal = 0;
        $this->changeAmount = 0;
        $this->generateInvoiceNumber();
    }

    public function getItemSubtotal($item): float
    {
        return ($item['price'] * $item['quantity']) 
            - ($item['discount_amount'] * $item['quantity']) 
            + ($item['service_fee'] * $item['quantity']);
    }
}; ?>

<div class="h-[calc(100vh-8rem)] flex flex-col lg:flex-row gap-4">
    {{-- KOLOM KIRI: Search & Keranjang --}}
    <div class="flex-1 flex flex-col gap-4 min-h-0">
        {{-- Search Bar --}}
        <flux:card class="shrink-0">
            <div class="flex flex-col sm:flex-row gap-4">
                <div class="flex-1 relative">
                    <flux:input 
                        wire:model.live.debounce.300ms="search" 
                        placeholder="Cari produk (nama/SKU/barcode)..."
                        autocomplete="off"
                    >
                        <x-slot name="leading">
                            <flux:icon.magnifying-glass class="size-5 text-zinc-400" />
                        </x-slot>
                    </flux:input>

                    {{-- Search Results Dropdown --}}
                    @if (!empty($search) && $this->products->count() > 0)
                        <div class="absolute z-50 w-full mt-1 bg-white dark:bg-zinc-800 rounded-lg shadow-lg border dark:border-zinc-700 max-h-64 overflow-y-auto">
                            @foreach ($this->products as $product)
                                @php
                                    $stock = $product->productStocks->first()?->quantity ?? 0;
                                @endphp
                                <button 
                                    type="button"
                                    wire:click="addToCart({{ $product->id }})"
                                    class="w-full px-4 py-3 flex items-center justify-between hover:bg-zinc-50 dark:hover:bg-zinc-700 border-b dark:border-zinc-700 last:border-0 {{ $stock <= 0 ? 'opacity-50 cursor-not-allowed' : '' }}"
                                    {{ $stock <= 0 ? 'disabled' : '' }}
                                >
                                    <div class="flex items-center gap-3">
                                        @if ($product->image)
                                            <img src="{{ Storage::url($product->image) }}" class="w-10 h-10 object-cover rounded">
                                        @else
                                            <div class="w-10 h-10 bg-zinc-200 dark:bg-zinc-700 rounded flex items-center justify-center">
                                                <flux:icon.photo class="size-5 text-zinc-400" />
                                            </div>
                                        @endif
                                        <div class="text-left">
                                            <div class="font-medium">{{ $product->name }}</div>
                                            <div class="text-sm text-zinc-500">{{ $product->sku }}</div>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <div class="font-medium">Rp {{ number_format($product->price, 0, ',', '.') }}</div>
                                        <div class="text-xs {{ $stock <= 5 ? 'text-red-500' : 'text-zinc-500' }}">
                                            Stok: {{ $stock }}
                                        </div>
                                    </div>
                                </button>
                            @endforeach
                        </div>
                    @elseif (!empty($search) && $this->products->count() === 0)
                        <div class="absolute z-50 w-full mt-1 bg-white dark:bg-zinc-800 rounded-lg shadow-lg border dark:border-zinc-700 p-4 text-center text-zinc-500">
                            Produk tidak ditemukan
                        </div>
                    @endif
                </div>

                {{-- Store Selection --}}
                <div class="w-full sm:w-48">
                    <flux:select wire:model.live="selectedStoreId">
                        @foreach ($this->stores as $store)
                            <option value="{{ $store->id }}" {{ $store->id == $selectedStoreId ? 'selected' : '' }}>
                                {{ $store->name }}
                            </option>
                        @endforeach
                    </flux:select>
                </div>
            </div>
        </flux:card>

        {{-- Cart Items --}}
        <flux:card class="flex-1 min-h-0 flex flex-col">
            <div class="flex items-center justify-between mb-4 shrink-0">
                <flux:heading size="lg">Keranjang ({{ count($cart) }} item)</flux:heading>
                @if (!empty($cart))
                    <flux:button type="button" variant="ghost" size="sm" wire:click="resetTransaction" class="text-red-500">
                        <flux:icon.trash class="size-4 mr-1" />
                        Kosongkan
                    </flux:button>
                @endif
            </div>

            <div class="flex-1 overflow-y-auto -mx-4 px-4">
                @if (empty($cart))
                    <div class="h-full flex flex-col items-center justify-center text-zinc-400">
                        <flux:icon.shopping-cart class="size-16 mb-4" />
                        <p>Keranjang masih kosong</p>
                        <p class="text-sm">Cari produk untuk memulai</p>
                    </div>
                @else
                    <div class="space-y-3">
                        @foreach ($cart as $index => $item)
                            <div class="bg-zinc-50 dark:bg-zinc-800/50 rounded-lg p-3 border dark:border-zinc-700">
                                {{-- Header: Name & Delete --}}
                                <div class="flex items-start justify-between mb-2">
                                    <div>
                                        <div class="font-medium">{{ $item['name'] }}</div>
                                        <div class="text-xs text-zinc-500">{{ $item['sku'] }}</div>
                                    </div>
                                    <button 
                                        type="button" 
                                        wire:click="removeFromCart({{ $index }})"
                                        class="text-red-500 hover:text-red-700 p-1"
                                    >
                                        <flux:icon.x-mark class="size-4" />
                                    </button>
                                </div>

                                {{-- Editable Fields --}}
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-sm">
                                    {{-- Qty --}}
                                    <div>
                                        <label class="text-xs text-zinc-500">Qty</label>
                                        <input 
                                            type="number" 
                                            min="1" 
                                            max="{{ $item['available_stock'] }}"
                                            value="{{ $item['quantity'] }}"
                                            wire:change="updateCartItem({{ $index }}, 'quantity', $event.target.value)"
                                            class="w-full px-2 py-1 rounded border dark:border-zinc-600 bg-white dark:bg-zinc-700 text-sm"
                                        >
                                    </div>

                                    {{-- Harga --}}
                                    <div>
                                        <label class="text-xs text-zinc-500">Harga</label>
                                        <input 
                                            type="number" 
                                            min="0"
                                            value="{{ $item['price'] }}"
                                            wire:change="updateCartItem({{ $index }}, 'price', $event.target.value)"
                                            class="w-full px-2 py-1 rounded border dark:border-zinc-600 bg-white dark:bg-zinc-700 text-sm"
                                        >
                                    </div>

                                    {{-- Diskon --}}
                                    <div>
                                        <label class="text-xs text-zinc-500">Diskon</label>
                                        <input 
                                            type="number" 
                                            min="0"
                                            value="{{ $item['discount_amount'] }}"
                                            wire:change="updateCartItem({{ $index }}, 'discount', $event.target.value)"
                                            class="w-full px-2 py-1 rounded border dark:border-zinc-600 bg-white dark:bg-zinc-700 text-sm"
                                            placeholder="0"
                                        >
                                    </div>

                                    {{-- Service Fee --}}
                                    <div>
                                        <label class="text-xs text-zinc-500">Jasa</label>
                                        <input 
                                            type="number" 
                                            min="0"
                                            value="{{ $item['service_fee'] }}"
                                            wire:change="updateCartItem({{ $index }}, 'service_fee', $event.target.value)"
                                            class="w-full px-2 py-1 rounded border dark:border-zinc-600 bg-white dark:bg-zinc-700 text-sm"
                                            placeholder="0"
                                        >
                                    </div>
                                </div>

                                {{-- Subtotal --}}
                                <div class="mt-2 text-right">
                                    <span class="text-sm text-zinc-500">Subtotal:</span>
                                    <span class="font-medium">Rp {{ number_format($this->getItemSubtotal($item), 0, ',', '.') }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </flux:card>
    </div>

    {{-- KOLOM KANAN: Pembayaran --}}
    <div class="w-full lg:w-96 shrink-0">
        <flux:card class="h-full flex flex-col">
            <flux:heading size="lg" class="mb-4">Pembayaran</flux:heading>

            {{-- Invoice Info --}}
            <div class="bg-zinc-50 dark:bg-zinc-800/50 rounded-lg p-3 mb-4 border dark:border-zinc-700">
                <div class="text-xs text-zinc-500">No. Invoice</div>
                <div class="font-mono font-medium">{{ $invoiceNumber }}</div>
                <div class="text-xs text-zinc-500 mt-1">{{ now()->format('d M Y H:i') }}</div>
            </div>

            {{-- Summary --}}
            <div class="space-y-2 mb-4">
                <div class="flex justify-between text-sm">
                    <span class="text-zinc-500">Subtotal</span>
                    <span>Rp {{ number_format($subtotal, 0, ',', '.') }}</span>
                </div>
                @if ($discountTotal > 0)
                    <div class="flex justify-between text-sm text-red-500">
                        <span>Diskon</span>
                        <span>-Rp {{ number_format($discountTotal, 0, ',', '.') }}</span>
                    </div>
                @endif
                @if ($serviceFeeTotal > 0)
                    <div class="flex justify-between text-sm">
                        <span class="text-zinc-500">Biaya Jasa</span>
                        <span>Rp {{ number_format($serviceFeeTotal, 0, ',', '.') }}</span>
                    </div>
                @endif
                <div class="border-t dark:border-zinc-700 pt-2 flex justify-between font-medium text-lg">
                    <span>Total</span>
                    <span>Rp {{ number_format($grandTotal, 0, ',', '.') }}</span>
                </div>
            </div>

            {{-- Payment Method --}}
            <div class="mb-4">
                <flux:label>Metode Pembayaran</flux:label>
                <div class="grid grid-cols-3 gap-2 mt-2">
                    <button 
                        type="button"
                        wire:click="$set('paymentMethod', 'cash')"
                        class="p-3 rounded-lg border text-center transition-colors {{ $paymentMethod === 'cash' ? 'bg-blue-500 text-white border-blue-500' : 'bg-white dark:bg-zinc-800 dark:border-zinc-600 hover:bg-zinc-50' }}"
                    >
                        <flux:icon.banknotes class="size-6 mx-auto mb-1" />
                        <div class="text-xs">Cash</div>
                    </button>
                    <button 
                        type="button"
                        wire:click="$set('paymentMethod', 'transfer')"
                        class="p-3 rounded-lg border text-center transition-colors {{ $paymentMethod === 'transfer' ? 'bg-blue-500 text-white border-blue-500' : 'bg-white dark:bg-zinc-800 dark:border-zinc-600 hover:bg-zinc-50' }}"
                    >
                        <flux:icon.building-library class="size-6 mx-auto mb-1" />
                        <div class="text-xs">Transfer</div>
                    </button>
                    <button 
                        type="button"
                        wire:click="$set('paymentMethod', 'qris')"
                        class="p-3 rounded-lg border text-center transition-colors {{ $paymentMethod === 'qris' ? 'bg-blue-500 text-white border-blue-500' : 'bg-white dark:bg-zinc-800 dark:border-zinc-600 hover:bg-zinc-50' }}"
                    >
                        <flux:icon.qr-code class="size-6 mx-auto mb-1" />
                        <div class="text-xs">QRIS</div>
                    </button>
                </div>
            </div>

            {{-- Cash Payment Input --}}
            @if ($paymentMethod === 'cash')
                <div class="mb-4">
                    <flux:input 
                        wire:model.live="paidAmount" 
                        type="number"
                        label="Jumlah Bayar"
                        placeholder="0"
                        min="{{ $grandTotal }}"
                    />
                    
                    @if ($changeAmount > 0)
                        <div class="mt-2 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg">
                            <div class="text-sm text-green-600 dark:text-green-400">Kembalian</div>
                            <div class="text-2xl font-bold text-green-600 dark:text-green-400">
                                Rp {{ number_format($changeAmount, 0, ',', '.') }}
                            </div>
                        </div>
                    @elseif ($paidAmount !== null && $paidAmount < $grandTotal)
                        <div class="mt-2 text-sm text-red-500">
                            Jumlah bayar kurang Rp {{ number_format($grandTotal - $paidAmount, 0, ',', '.') }}
                        </div>
                    @endif
                </div>
            @endif

            {{-- Process Button --}}
            <div class="mt-auto pt-4">
                <flux:button 
                    type="button"
                    variant="primary" 
                    class="w-full py-4 text-lg"
                    wire:click="processTransaction"
                    :disabled="empty($cart) || ($paymentMethod === 'cash' && ($paidAmount === null || $paidAmount < $grandTotal))"
                >
                    <div class="flex items-center justify-center gap-2">
                        <flux:icon.check-circle class="size-6" />
                        <span>Bayar Rp {{ number_format($grandTotal, 0, ',', '.') }}</span>
                    </div>
                </flux:button>
            </div>
        </flux:card>
    </div>
</div>
