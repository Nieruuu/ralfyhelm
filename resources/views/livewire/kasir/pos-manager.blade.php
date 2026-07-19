<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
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
    public ?int $categoryBrowserCategoryId = null;
    public string $categoryBrowserSearch = '';

    // Cart (server-side)
    public array $cart = [];

    // Product confirmation preview
    public array $previewProduct = [];

    // Service item form
    public string $serviceNote = '';
    public ?float $serviceFee = null;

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

    // Dummy Data Mode
    public bool $dummyMode = false;
    public string $transactionDate = '';

    public function mount(): void
    {
        $user = auth()->user();

        if ($user->hasRole('kasir')) {
            if (!$user->store_id) {
                abort(403, 'Akun kasir belum terdaftar di cabang manapun. Hubungi owner.');
            }
            $this->selectedStoreId = $user->store_id;
        } else {
            $this->selectedStoreId = $user->store_id ?? Store::orderBy('id')->value('id');
        }

        $this->dummyMode = Setting::get('dummy_mode', 'false') === 'true';
        if ($this->dummyMode) {
            $this->transactionDate = now()->format('Y-m-d\TH:i');
        }

        $this->generateInvoiceNumber();
    }

    public function updatedSelectedStoreId($value): void
    {
        $user = auth()->user();

        if ($user->hasRole('kasir')) {
            $this->selectedStoreId = $user->store_id;
            return;
        }

        if (!empty($this->cart)) {
            $this->cart = [];
            $this->calculateTotals();
            Flux::toast(variant: 'warning', text: 'Keranjang dikosongkan karena cabang diganti.');
        }
    }

    private function assertStoreAuthorization(): void
    {
        $user = auth()->user();

        if ($user->hasRole('kasir') && (int) $this->selectedStoreId !== (int) $user->store_id) {
            $this->selectedStoreId = $user->store_id;
            abort(403, 'Anda hanya bisa bertransaksi di cabang Anda.');
        }
    }

    public function generateInvoiceNumber(): void
    {
        $this->invoiceNumber = $this->buildInvoiceNumber();
    }

    public function updatedTransactionDate(): void
    {
        $this->generateInvoiceNumber();
    }

    private function buildInvoiceNumber(): string
    {
        $prefix = 'INV';
        
        $dateObj = ($this->dummyMode && $this->transactionDate) 
            ? \Carbon\Carbon::parse($this->transactionDate) 
            : now();

        $date = $dateObj->format('Ymd');
        $time = $dateObj->format('His');
        $random = strtoupper(bin2hex(random_bytes(2)));
        return "{$prefix}-{$date}-{$time}-{$random}";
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
            ->limit(10)
            ->get();
    }

    #[Computed]
    public function categories()
    {
        return Category::query()
            ->withCount('products')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function categoryBrowserProducts()
    {
        $search = trim($this->categoryBrowserSearch);

        if ($search === '' && ! $this->categoryBrowserCategoryId) {
            return collect();
        }

        $query = Product::query();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        } else {
            $query->where('category_id', $this->categoryBrowserCategoryId);
        }

        return $query
            ->orderByDesc('stock_quantity')
            ->orderBy('name')
            ->limit(60)
            ->get();
    }

    public function openCategoryBrowser(): void
    {
        $this->categoryBrowserCategoryId ??= Category::query()
            ->withCount('products')
            ->orderByDesc('products_count')
            ->orderBy('name')
            ->first()?->id;

        $this->search = '';
        $this->categoryBrowserSearch = '';
        unset($this->categoryBrowserProducts);
    }

    public function selectCategoryInBrowser(int $categoryId): void
    {
        $this->categoryBrowserCategoryId = $categoryId;
        $this->categoryBrowserSearch = '';
        unset($this->categoryBrowserProducts);
    }

    public function updatedCategoryBrowserSearch(): void
    {
        unset($this->categoryBrowserProducts);
    }

    public function updatedCategoryBrowserCategoryId(): void
    {
        $this->categoryBrowserSearch = '';
        unset($this->categoryBrowserProducts);
    }

    #[Computed]
    public function stores()
    {
        return Store::orderBy('name')->get();
    }

    public function selectProduct(int $productId): void
    {
        $product = Product::findOrFail($productId);

        $stock = $product->stock_quantity ?? 0;

        $this->previewProduct = [
            'id'    => $product->id,
            'name'  => $product->name,
            'sku'   => $product->sku,
            'price' => $product->price,
            'min_sell_price' => $product->min_sell_price ?? 0,
            'image' => $product->image,
            'stock' => $stock,
        ];

        $this->search = '';
        $this->dispatch('modal-show', name: 'konfirmasi-produk');
    }

    public function addToCart(int $productId): void
    {
        $this->assertStoreAuthorization();

        $product = Product::findOrFail($productId);

        $availableStock = $product->stock_quantity ?? 0;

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
                'cost_price' => $product->cost_price ?? 0,
                'min_sell_price' => $product->min_sell_price ?? $product->cost_price ?? 0,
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

    public function updatedServiceFee($value): void
    {
        if ($value !== null && $value !== '') {
            $this->serviceFee = floatval(str_replace('.', '', $value));
        }
    }

    public function addServiceItem(): void
    {
        $this->assertStoreAuthorization();

        try {
            $this->validate([
                'serviceNote' => 'required|string|max:255',
                'serviceFee' => 'required|numeric|min:1',
            ], [
                'serviceNote.required' => 'Deskripsi jasa harus diisi.',
                'serviceFee.required' => 'Biaya jasa harus diisi.',
                'serviceFee.min' => 'Biaya jasa minimal Rp 1.',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Validation errors will be displayed automatically
            return;
        }

        $this->cart[] = [
            'product_id' => null,
            'name' => $this->serviceNote,
            'sku' => null,
            'price' => 0,
            'original_price' => 0,
            'quantity' => 1,
            'discount_amount' => 0,
            'service_fee' => $this->serviceFee,
            'service_note' => $this->serviceNote,
            'available_stock' => null,
            'is_service' => true,
        ];

        $this->serviceNote = '';
        $this->serviceFee = null;
        $this->calculateTotals();
        Flux::toast(variant: 'success', text: 'Jasa ditambahkan ke keranjang');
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

        $isService = !empty($this->cart[$index]['is_service']);

        switch ($field) {
            case 'quantity':
                $qty = max(1, intval($value));
                $this->cart[$index]['quantity'] = $qty;
                if (!$isService && $qty > $this->cart[$index]['available_stock']) {
                    Flux::toast(variant: 'warning', text: "Jumlah melebihi stok tersedia ({$this->cart[$index]['available_stock']} unit). Kurangi sebelum checkout.");
                }
                break;

            case 'price':
                $this->cart[$index]['price'] = max(0, floatval(str_replace('.', '', $value)));
                break;

            case 'discount':
                $this->cart[$index]['discount_amount'] = max(0, floatval(str_replace('.', '', $value)));
                break;

            case 'service_fee':
                $this->cart[$index]['service_fee'] = max(0, floatval(str_replace('.', '', $value)));
                break;

            case 'service_note':
                $this->cart[$index]['service_note'] = strval($value);
                $this->cart[$index]['name'] = strval($value);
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
        $this->assertStoreAuthorization();

        if (empty($this->cart)) {
            Flux::toast(variant: 'danger', text: 'Keranjang masih kosong!');
            return;
        }

        foreach ($this->cart as $item) {
            if (!empty($item['is_service'])) continue;
            if (($item['quantity'] ?? 0) > ($item['available_stock'] ?? 0)) {
                Flux::toast(variant: 'danger', text: "Jumlah \"{$item['name']}\" ({$item['quantity']}) melebihi stok tersedia ({$item['available_stock']} unit). Kurangi jumlah terlebih dahulu.");
                return;
            }

            $effectivePrice = ($item['price'] ?? 0) - ($item['discount_amount'] ?? 0);
            $minPrice = $item['min_sell_price'] ?? 0;

            if ($minPrice > 0 && $effectivePrice < $minPrice) {
                $effFmt = number_format($effectivePrice, 0, ',', '.');
                $minFmt = number_format($minPrice, 0, ',', '.');
                Flux::toast(variant: 'danger', text: "Harga akhir \"{$item['name']}\" Rp {$effFmt} di bawah harga jual minimum Rp {$minFmt}. Kurangi diskonnya.");
                return;
            }
        }

        if (!$this->selectedStoreId) {
            Flux::toast(variant: 'danger', text: 'Pilih cabang terlebih dahulu!');
            return;
        }

        if ($this->paymentMethod === 'cash' && ($this->paidAmount === null || $this->paidAmount < $this->grandTotal)) {
            Flux::toast(variant: 'danger', text: 'Jumlah bayar tidak mencukupi!');
            return;
        }

        $maxAttempts = 3;

        try {
            if ($this->dummyMode && $this->transactionDate) {
                \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse($this->transactionDate));
            }

            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                $this->invoiceNumber = $this->buildInvoiceNumber();

                try {
                DB::transaction(function () {
                    // Re-validate stock with row lock (skip service items)
                    foreach ($this->cart as $item) {
                        if (!empty($item['is_service'])) continue;

                        $product = Product::lockForUpdate()->find($item['product_id']);

                        $availableStock = $product?->stock_quantity ?? 0;

                        if ($availableStock < $item['quantity']) {
                            throw new \RuntimeException("Stok {$item['name']} tidak mencukupi! Tersisa: {$availableStock}");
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
                        $isService = !empty($item['is_service']);

                        TransactionItem::create([
                            'transaction_id' => $transaction->id,
                            'product_id' => $isService ? null : $item['product_id'],
                            'quantity' => $item['quantity'],
                            'unit_price' => $item['price'],
                            'cost_at_sale' => $isService ? 0 : ($item['cost_price'] ?? 0),
                            'discount_amount' => $item['discount_amount'],
                            'service_fee' => $item['service_fee'],
                            'service_note' => $item['service_note'] ?? null,
                            'subtotal' => $item['subtotal'],
                        ]);

                        // Skip stock deduction for service-only items
                        if ($isService) continue;

                        if ($product) {
                            $product->stock_quantity -= $item['quantity'];
                            $product->save();
                        }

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
                return;
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                // Invoice collision — retry with a fresh number
                if ($attempt === $maxAttempts) {
                    Flux::toast(variant: 'danger', text: 'Gagal membuat invoice setelah beberapa percobaan. Silakan coba lagi.');
                    return;
                }
                // Continue loop
            } catch (\Throwable $e) {
                Flux::toast(variant: 'danger', text: $e->getMessage());
                return;
            }
        }
        } finally {
            \Carbon\Carbon::setTestNow();
        }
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

    #[Computed]
    public function hasInvalidQuantity(): bool
    {
        foreach ($this->cart as $item) {
            if (!empty($item['is_service'])) continue;
            if (($item['quantity'] ?? 0) > ($item['available_stock'] ?? 0)) {
                return true;
            }
        }
        return false;
    }
}; ?>

<div class="rh-page-bg -m-6 p-6 lg:-m-8 lg:p-8">
    {{-- Back to dashboard --}}
    @if (auth()->user()->hasRole('owner'))
        <div class="rh-animate-in mb-4">
            <a href="{{ route('inventory.dashboard') }}" wire:navigate class="inline-flex items-center gap-1.5 text-sm text-zinc-500 transition-colors hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100">
                <flux:icon.arrow-left class="size-4" />
                Kembali ke Dashboard
            </a>
        </div>
    @endif

    {{-- Page header --}}
    <div class="rh-animate-in mb-6">
        <div class="flex items-center gap-2 text-xs font-medium uppercase tracking-wider text-blue-600 dark:text-blue-400">
            <span class="size-1.5 rounded-full bg-blue-500"></span>
            Rafly Helm · Point of Sale
        </div>
        <h1 class="mt-2 text-2xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-50 sm:text-3xl">
            Kasir — Transaksi Baru
        </h1>
        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
            {{ now()->translatedFormat('l, d F Y') }} · {{ now()->format('H:i') }} WIB
        </p>
    </div>

    <div class="flex flex-col gap-6 lg:flex-row lg:h-[calc(100vh-14rem)]">
        {{-- KOLOM KIRI: Search & Keranjang --}}
        <div class="flex flex-1 min-h-0 flex-col gap-4 order-1">
            {{-- Search Bar --}}
            <div class="rh-card rh-animate-in shrink-0 p-4" style="animation-delay:60ms; z-index: 10; position: relative;">
                <div class="flex flex-col gap-3 sm:flex-row">
                    <div class="search-container relative flex-1">
                        <flux:input
                            wire:model.live.debounce.300ms="search"
                            placeholder="Cari produk (nama / SKU)..."
                            autocomplete="off"
                            class="w-full"
                        >
                            <x-slot name="leading">
                                <flux:icon.magnifying-glass class="size-5 text-zinc-400" />
                            </x-slot>
                        </flux:input>

                        {{-- Search Results Dropdown --}}
                        @if (!empty($search) && $this->products->count() > 0)
                            <div class="search-dropdown absolute mt-2 w-full overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-2xl dark:border-zinc-700 dark:bg-zinc-900" style="max-height: 300px; overflow-y: auto;">
                                <div class="max-h-72 overflow-y-auto">
                                    @foreach ($this->products as $product)
                                        @php $stock = $product->stock_quantity ?? 0; @endphp
                                        <button
                                            type="button"
                                            wire:click="selectProduct({{ $product->id }})"
                                            class="group flex w-full items-center gap-3 border-b border-zinc-100 px-4 py-3 text-left transition-colors last:border-0 hover:bg-brand-50/60 disabled:cursor-not-allowed disabled:opacity-50 dark:border-zinc-700 dark:hover:bg-brand-500/10"
                                            @disabled($stock <= 0)
                                        >
                                            @if ($product->image)
                                                <img src="{{ Storage::url($product->image) }}" class="size-11 rounded-lg object-cover ring-1 ring-zinc-200 dark:ring-zinc-700" alt="">
                                            @else
                                                <div class="flex size-11 items-center justify-center rounded-lg bg-zinc-100 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:ring-zinc-700">
                                                    <flux:icon.photo class="size-5 text-zinc-400" />
                                                </div>
                                            @endif
                                            <div class="min-w-0 flex-1">
                                                <div class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $product->name }}</div>
                                                <div class="mt-0.5 truncate font-mono text-[11px] text-zinc-500">{{ $product->sku }}</div>
                                            </div>
                                            <div class="shrink-0 text-right">
                                                <div class="text-sm font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">
                                                    Rp {{ number_format($product->price, 0, ',', '.') }}
                                                </div>
                                                <div class="mt-0.5 text-[11px] {{ $stock <= 0 ? 'text-rose-500 font-semibold' : ($stock <= 5 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400') }}">
                                                    @if ($stock <= 0) Habis @else Stok: {{ $stock }} @endif
                                                </div>
                                            </div>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @elseif (!empty($search) && $this->products->count() === 0)
                            <div class="search-dropdown absolute mt-2 w-full rounded-xl border border-zinc-200 bg-white p-4 text-center text-sm text-zinc-500 shadow-xl dark:border-zinc-700 dark:bg-zinc-900">
                                <flux:icon.magnifying-glass class="mx-auto mb-1 size-5 text-zinc-400" />
                                Produk tidak ditemukan
                            </div>
                        @endif
                    </div>

                    {{-- Browse by Category Button --}}
                    <div class="w-full shrink-0 sm:w-auto">
                        <flux:button
                            type="button"
                            variant="outline"
                            size="sm"
                            x-on:click="$dispatch('modal-show', { name: 'pilih-produk-kategori' }); $wire.openCategoryBrowser()"
                            class="inline-flex h-11 w-full items-center justify-center gap-2 whitespace-nowrap border-brand-200 bg-brand-50 text-brand-700 hover:border-brand-300 hover:bg-brand-100 dark:border-brand-500/30 dark:bg-brand-500/10 dark:text-brand-300 dark:hover:bg-brand-500/20 sm:h-10 sm:w-auto"
                        >
                            <flux:icon.squares-2x2 class="size-4 shrink-0" />
                            <span class="hidden sm:inline">Pilih dari Kategori</span>
                            <span class="sm:hidden">Pilih Kategori</span>
                        </flux:button>
                    </div>

                    {{-- Store Selection --}}
                    <div class="w-full sm:w-48">
                        @if (auth()->user()->hasRole('kasir'))
                            <div class="flex h-10 items-center gap-2 rounded-lg border border-zinc-200 bg-zinc-50 px-3 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                                <flux:icon.building-storefront class="size-4 shrink-0 text-blue-600 dark:text-blue-400" />
                                <span class="truncate font-medium">{{ $this->stores->firstWhere('id', $selectedStoreId)?->name ?? '-' }}</span>
                                <span class="ml-auto text-[10px] uppercase tracking-wide text-zinc-400">terkunci</span>
                            </div>
                        @else
                            <flux:select wire:model.live="selectedStoreId" class="w-full">
                                @foreach ($this->stores as $store)
                                    <option value="{{ $store->id }}" {{ $store->id == $selectedStoreId ? 'selected' : '' }}>
                                        {{ $store->name }}
                                    </option>
                                @endforeach
                            </flux:select>
                        @endif
                    </div>

                    {{-- Tambah Jasa Button --}}
                    <div class="shrink-0">
                        <flux:button type="button" variant="ghost" size="sm" x-on:click="$dispatch('modal-show', { name: 'tambah-jasa' })" class="inline-flex h-10 items-center gap-2 whitespace-nowrap border border-amber-300 bg-amber-50 text-amber-700 hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-400 dark:hover:bg-amber-500/20">
                            <flux:icon.wrench-screwdriver class="size-4 shrink-0" />
                            <span class="hidden sm:inline">Tambah Jasa</span>
                            <span class="sm:hidden">Jasa</span>
                        </flux:button>
                    </div>
                </div>
            </div>

            {{-- Cart Items --}}
            <div class="rh-card rh-animate-in flex min-h-[320px] flex-1 flex-col p-5 lg:min-h-0" style="animation-delay:120ms; z-index: 1;">
                <div class="mb-4 flex shrink-0 items-center justify-between">
                    <div class="flex items-center gap-2">
                        <div class="flex size-8 items-center justify-center rounded-lg bg-brand-50 text-brand-600 ring-1 ring-inset ring-brand-100 dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/20">
                            <flux:icon.shopping-cart class="size-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">
                                Keranjang
                                <span class="ml-1 text-xs font-normal text-zinc-500">({{ count($cart) }} item)</span>
                            </h3>
                        </div>
                    </div>
                    @if (!empty($cart))
                        <button
                            type="button"
                            wire:click="resetTransaction"
                            wire:confirm="Kosongkan keranjang?"
                            class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium text-rose-600 transition-colors hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10"
                        >
                            <flux:icon.trash class="size-3.5" />
                            Kosongkan
                        </button>
                    @endif
                </div>

                <div class="-mx-5 flex-1 overflow-y-auto px-5">
                    @if (empty($cart))
                        <div class="flex h-full min-h-[240px] flex-col items-center justify-center text-center">
                            <div class="flex size-16 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400 ring-1 ring-zinc-200 dark:bg-zinc-800/60 dark:text-zinc-500 dark:ring-zinc-700">
                                <flux:icon.shopping-cart class="size-7" />
                            </div>
                            <p class="mt-4 text-sm font-medium text-zinc-700 dark:text-zinc-300">Keranjang masih kosong</p>
                            <p class="mt-1 text-xs text-zinc-500">Ketik nama atau SKU produk di kotak pencarian di atas</p>
                        </div>
                    @else
                        <ul class="space-y-3">
                            @foreach ($cart as $index => $item)
                                <li class="rh-animate-in group rounded-xl border p-3 transition-colors
                                    {{ !empty($item['is_service'])
                                        ? 'border-amber-200 bg-amber-50/50 hover:border-amber-300 dark:border-amber-500/30 dark:bg-amber-500/5 dark:hover:border-amber-500/50'
                                        : 'border-zinc-200 bg-white hover:border-brand-200 dark:border-zinc-700 dark:bg-zinc-800 dark:hover:border-brand-500/30' }}"
                                    style="animation-delay:{{ $index * 40 }}ms"
                                >
                                    @if (!empty($item['is_service']))
                                        {{-- SERVICE ITEM CARD --}}
                                        <div class="mb-2.5 flex items-start justify-between gap-3">
                                            <div class="flex items-center gap-2 min-w-0 flex-1">
                                                <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-600 dark:bg-amber-500/20 dark:text-amber-400">
                                                    <flux:icon.wrench-screwdriver class="size-4" />
                                                </div>
                                                <div class="min-w-0 flex-1">
                                                    <div class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $item['name'] }}</div>
                                                    <div class="mt-0.5 text-[11px] font-medium text-amber-600 dark:text-amber-400">Jasa / Service</div>
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                wire:click="removeFromCart({{ $index }})"
                                                class="shrink-0 rounded-md p-1 text-zinc-400 transition-colors hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-500/10 dark:hover:text-rose-400"
                                                aria-label="Hapus item"
                                            >
                                                <flux:icon.x-mark class="size-4" />
                                            </button>
                                        </div>

                                        {{-- Service editable fields --}}
                                        <div class="grid grid-cols-2 gap-2 text-xs">
                                            <div>
                                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wide text-zinc-500">Catatan Jasa</label>
                                                <input
                                                    type="text"
                                                    value="{{ $item['service_note'] ?? $item['name'] }}"
                                                    wire:change="updateCartItem({{ $index }}, 'service_note', $event.target.value)"
                                                    class="h-9 w-full rounded-lg border border-amber-200 bg-white px-2 text-sm text-zinc-900 transition-colors focus:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-amber-500/30 dark:bg-zinc-800 dark:text-zinc-100"
                                                >
                                            </div>
                                            <div>
                                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wide text-zinc-500">Biaya Jasa</label>
                                                <input
                                                    type="text"
                                                    value="{{ $item['service_fee'] > 0 ? number_format($item['service_fee'], 0, ',', '.') : '' }}"
                                                    x-data
                                                    @input="let r=$el.value.replace(/[^0-9]/g,''); $el.value=r?r.replace(/\B(?=(\d{3})+(?!\d))/g,'.'):'';"
                                                    wire:change="updateCartItem({{ $index }}, 'service_fee', $event.target.value)"
                                                    placeholder="0"
                                                    class="h-9 w-full rounded-lg border border-amber-200 bg-white px-2 text-center text-sm font-medium tabular-nums text-zinc-900 transition-colors focus:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-amber-500/30 dark:bg-zinc-800 dark:text-zinc-100"
                                                >
                                            </div>
                                        </div>

                                        {{-- Subtotal --}}
                                        <div class="mt-3 flex items-center justify-between border-t border-dashed border-amber-200 pt-2 dark:border-amber-500/20">
                                            <span class="text-[11px] font-medium uppercase tracking-wide text-zinc-500">Subtotal</span>
                                            <span class="text-sm font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">
                                                Rp {{ number_format($this->getItemSubtotal($item), 0, ',', '.') }}
                                            </span>
                                        </div>
                                    @else
                                        {{-- PRODUCT ITEM CARD --}}
                                        <div class="mb-2.5 flex items-start justify-between gap-3">
                                            <div class="min-w-0 flex-1">
                                                <div class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $item['name'] }}</div>
                                                <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-zinc-500">
                                                    <span class="font-mono">{{ $item['sku'] }}</span>
                                                    <span>·</span>
                                                    <span>Stok: {{ $item['available_stock'] }}</span>
                                                    <span>·</span>
                                                    <span class="font-medium text-amber-600 dark:text-amber-400">
                                                        Min Jual: Rp {{ number_format($item['min_sell_price'] ?? 0, 0, ',', '.') }}
                                                    </span>
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                wire:click="removeFromCart({{ $index }})"
                                                class="shrink-0 rounded-md p-1 text-zinc-400 transition-colors hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-500/10 dark:hover:text-rose-400"
                                                aria-label="Hapus item"
                                            >
                                                <flux:icon.x-mark class="size-4" />
                                            </button>
                                        </div>

                                        {{-- Editable Fields --}}
                                        @php $qtyOverStock = $item['quantity'] > ($item['available_stock'] ?? 0); @endphp
                                        <div class="grid grid-cols-4 gap-2 text-xs">
                                            <div>
                                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wide {{ $qtyOverStock ? 'text-rose-500' : 'text-zinc-500' }}">Jumlah</label>
                                                <input
                                                    type="number"
                                                    min="1"
                                                    value="{{ $item['quantity'] }}"
                                                    wire:change="updateCartItem({{ $index }}, 'quantity', $event.target.value)"
                                                    class="h-9 w-full rounded-lg border bg-white px-2 text-center text-sm font-medium tabular-nums text-zinc-900 transition-colors focus:outline-none focus:ring-2 dark:bg-zinc-800 dark:text-zinc-100
                                                        {{ $qtyOverStock
                                                            ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/20 dark:border-rose-500'
                                                            : 'border-zinc-200 focus:border-brand-400 focus:ring-brand-500/20 dark:border-zinc-700' }}"
                                                >
                                            </div>
                                            <div>
                                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wide text-zinc-500">Harga</label>
                                                <div class="h-9 flex items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 px-2 text-center text-sm tabular-nums text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-400">
                                                    {{ number_format($item['price'], 0, ',', '.') }}
                                                </div>
                                            </div>
                                            <div>
                                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wide text-zinc-500">Diskon/pcs</label>
                                                <input
                                                    type="text"
                                                    value="{{ $item['discount_amount'] > 0 ? number_format($item['discount_amount'], 0, ',', '.') : '' }}"
                                                    x-data
                                                    @input="let r=$el.value.replace(/[^0-9]/g,''); $el.value=r?r.replace(/\B(?=(\d{3})+(?!\d))/g,'.'):'';"
                                                    wire:change="updateCartItem({{ $index }}, 'discount', $event.target.value)"
                                                    placeholder="0"
                                                    class="h-9 w-full rounded-lg border border-zinc-200 bg-white px-2 text-center text-sm tabular-nums text-zinc-900 transition-colors focus:border-brand-400 focus:outline-none focus:ring-2 focus:ring-brand-500/20 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100"
                                                >
                                            </div>
                                            <div>
                                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wide text-zinc-500">Biaya Jasa</label>
                                                <input
                                                    type="text"
                                                    value="{{ $item['service_fee'] > 0 ? number_format($item['service_fee'], 0, ',', '.') : '' }}"
                                                    x-data
                                                    @input="let r=$el.value.replace(/[^0-9]/g,''); $el.value=r?r.replace(/\B(?=(\d{3})+(?!\d))/g,'.'):'';"
                                                    wire:change="updateCartItem({{ $index }}, 'service_fee', $event.target.value)"
                                                    placeholder="0"
                                                    class="h-9 w-full rounded-lg border border-zinc-200 bg-white px-2 text-center text-sm tabular-nums text-zinc-900 transition-colors focus:border-brand-400 focus:outline-none focus:ring-2 focus:ring-brand-500/20 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100"
                                                >
                                            </div>

                                            {{-- Peringatan qty melebihi stok --}}
                                            @if ($qtyOverStock)
                                                <div class="col-span-4 min-w-0 flex items-start gap-1.5 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1.5 dark:border-rose-500/30 dark:bg-rose-500/10">
                                                    <flux:icon.exclamation-circle class="mt-0.5 size-3.5 shrink-0 text-rose-500" />
                                                    <span class="wrap-break-word text-[11px] font-medium leading-tight text-rose-600 dark:text-rose-400">
                                                        Jumlah melebihi stok ({{ $item['available_stock'] }} unit). Kurangi sebelum checkout.
                                                    </span>
                                                </div>
                                            @endif
                                        </div>

                                        {{-- Subtotal --}}
                                        <div class="mt-3 flex items-center justify-between border-t border-dashed border-zinc-200 pt-2 dark:border-zinc-700">
                                            <span class="text-[11px] font-medium uppercase tracking-wide text-zinc-500">Subtotal</span>
                                            <span class="text-sm font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">
                                                Rp {{ number_format($this->getItemSubtotal($item), 0, ',', '.') }}
                                            </span>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>

        {{-- KOLOM KANAN: Pembayaran --}}
        <div class="w-full shrink-0 order-2 lg:w-[22rem]">
            <div class="rh-card rh-animate-in overflow-hidden lg:sticky lg:top-24" style="animation-delay:180ms">
                {{-- Header with invoice --}}
                <div class="border-b border-zinc-200 bg-gradient-to-br from-brand-50 to-white px-5 py-4 dark:border-zinc-700 dark:from-brand-500/10 dark:to-transparent">
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="text-[10px] font-semibold uppercase tracking-wider text-brand-600 dark:text-brand-400">Invoice</div>
                            <div class="mt-0.5 font-mono text-xs font-semibold text-zinc-900 dark:text-zinc-100">{{ $invoiceNumber }}</div>
                            <div class="mt-0.5 text-[11px] text-zinc-500">
                                @if($dummyMode && $transactionDate)
                                    {{ \Carbon\Carbon::parse($transactionDate)->format('d M Y · H:i') }} <span class="text-amber-500">(Dummy)</span>
                                @else
                                    {{ now()->format('d M Y · H:i') }}
                                @endif
                            </div>
                        </div>
                        <div class="flex size-10 items-center justify-center rounded-xl bg-white text-brand-600 shadow-sm ring-1 ring-brand-200 dark:bg-zinc-900 dark:text-brand-400 dark:ring-brand-500/30">
                            <flux:icon.document-text class="size-5" />
                        </div>
                    </div>
                </div>

                <div class="p-5">
                    @if($dummyMode)
                        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 dark:border-amber-500/30 dark:bg-amber-500/10">
                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-400">
                                Tanggal Transaksi (Mode Dummy)
                            </label>
                            <input
                                type="datetime-local"
                                wire:model.live="transactionDate"
                                class="h-9 w-full rounded-lg border border-amber-200 bg-white px-3 text-sm text-zinc-900 transition-colors focus:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-amber-500/30 dark:bg-zinc-800 dark:text-zinc-100"
                            >
                        </div>
                    @endif

                    {{-- Summary --}}
                    <div class="mb-4 space-y-2 text-sm">
                        <div class="flex items-center justify-between text-zinc-600 dark:text-zinc-400">
                            <span>Subtotal</span>
                            <span class="tabular-nums">Rp {{ number_format($subtotal, 0, ',', '.') }}</span>
                        </div>
                        @if ($discountTotal > 0)
                            <div class="flex items-center justify-between text-rose-600 dark:text-rose-400">
                                <span class="inline-flex items-center gap-1"><flux:icon.tag class="size-3.5" />Diskon</span>
                                <span class="tabular-nums">−Rp {{ number_format($discountTotal, 0, ',', '.') }}</span>
                            </div>
                        @endif
                        @if ($serviceFeeTotal > 0)
                            <div class="flex items-center justify-between text-zinc-600 dark:text-zinc-400">
                                <span class="inline-flex items-center gap-1"><flux:icon.wrench-screwdriver class="size-3.5" />Biaya Jasa</span>
                                <span class="tabular-nums">Rp {{ number_format($serviceFeeTotal, 0, ',', '.') }}</span>
                            </div>
                        @endif
                        <div class="flex items-end justify-between border-t border-dashed border-zinc-200 pt-3 dark:border-zinc-700">
                            <span class="text-xs font-medium uppercase tracking-wide text-zinc-500">Total Bayar</span>
                            <span class="text-2xl font-semibold tabular-nums tracking-tight text-zinc-900 dark:text-zinc-50">
                                Rp {{ number_format($grandTotal, 0, ',', '.') }}
                            </span>
                        </div>
                    </div>

                    {{-- Payment Method --}}
                    <div class="mb-4">
                        <label class="mb-2 block text-[11px] font-semibold uppercase tracking-wide text-zinc-500">Metode Pembayaran</label>
                        <div class="grid grid-cols-3 gap-2">
                            @foreach ([
                                ['key' => 'cash', 'label' => 'Tunai', 'icon' => 'banknotes'],
                                ['key' => 'qris', 'label' => 'QRIS',  'icon' => 'qr-code'],
                                ['key' => 'edc',  'label' => 'Kartu', 'icon' => 'credit-card'],
                            ] as $method)
                                @php $active = $paymentMethod === $method['key']; @endphp
                                <button
                                    type="button"
                                    wire:click="$set('paymentMethod', '{{ $method['key'] }}')"
                                    class="group flex flex-col items-center gap-1.5 rounded-xl border p-3 text-xs font-medium transition-all duration-200
                                        {{ $active
                                            ? 'border-brand-500 bg-brand-50 text-brand-700 shadow-sm ring-1 ring-brand-500/20 dark:border-brand-400 dark:bg-brand-500/15 dark:text-brand-300'
                                            : 'border-zinc-200 bg-white text-zinc-600 hover:border-zinc-300 hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-700 dark:text-zinc-300 dark:hover:border-zinc-500 dark:hover:bg-zinc-600' }}"
                                >
                                    <flux:icon :name="$method['icon']" class="size-5" />
                                    <span>{{ $method['label'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    {{-- Cash Payment Input --}}
                    @if ($paymentMethod === 'cash')
                        <div class="mb-4">
                            <label class="mb-2 block text-[11px] font-semibold uppercase tracking-wide text-zinc-500">Uang Diterima</label>
                            <div class="relative" x-data="moneyField('paidAmount', @js((int)($paidAmount ?? 0)))">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-sm font-medium text-zinc-500">Rp</span>
                                <input
                                    type="text"
                                    @input="handleInput($event)"
                                    placeholder="0"
                                    class="h-12 w-full rounded-xl border border-zinc-200 bg-white pl-10 pr-3 text-right text-lg font-semibold tabular-nums text-zinc-900 transition-colors focus:border-brand-400 focus:outline-none focus:ring-2 focus:ring-brand-500/20 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100"
                                >
                            </div>

                            {{-- Quick cash shortcut buttons --}}
                            @if ($grandTotal > 0)
                                @php
                                    $rounded = (int) (ceil($grandTotal / 1000) * 1000);
                                    $quickAmounts = collect([
                                        $rounded,
                                        (int) (ceil($grandTotal / 50000) * 50000),
                                        (int) (ceil($grandTotal / 100000) * 100000),
                                    ])->unique()->filter(fn ($v) => $v >= $grandTotal)->take(3)->values();
                                @endphp
                                @if ($quickAmounts->count() > 0)
                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        @foreach ($quickAmounts as $amt)
                                            <button
                                                type="button"
                                                wire:click="$set('paidAmount', {{ $amt }})"
                                                class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-[11px] font-medium text-zinc-600 transition-colors hover:border-brand-300 hover:bg-brand-50 hover:text-brand-700 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400 dark:hover:border-brand-500/40 dark:hover:bg-brand-500/10 dark:hover:text-brand-300"
                                            >
                                                {{ number_format($amt, 0, ',', '.') }}
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                            @endif

                            @if ($changeAmount > 0)
                                <div class="mt-3 rounded-xl border border-emerald-200 bg-gradient-to-br from-emerald-50 to-white p-3 text-center dark:border-emerald-500/30 dark:from-emerald-500/10 dark:to-transparent">
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Kembalian</div>
                                    <div class="mt-0.5 text-xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">
                                        Rp {{ number_format($changeAmount, 0, ',', '.') }}
                                    </div>
                                </div>
                            @elseif ($paidAmount !== null && $paidAmount < $grandTotal)
                                <div class="mt-3 flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300">
                                    <flux:icon.exclamation-circle class="size-4 shrink-0" />
                                    <span>Kurang <span class="font-semibold">Rp {{ number_format($grandTotal - $paidAmount, 0, ',', '.') }}</span></span>
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- Peringatan qty tidak valid --}}
                    @if ($this->hasInvalidQuantity)
                        <div class="mb-4 flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2.5 dark:border-rose-500/30 dark:bg-rose-500/10">
                            <flux:icon.exclamation-triangle class="mt-0.5 size-4 shrink-0 text-rose-500" />
                            <p class="text-xs text-rose-700 dark:text-rose-400">
                                Terdapat produk dengan jumlah melebihi stok. Kurangi jumlah di keranjang sebelum checkout.
                            </p>
                        </div>
                    @endif

                    {{-- Process Button --}}
                    <button
                        type="button"
                        wire:click="processTransaction"
                        wire:loading.attr="disabled"
                        wire:target="processTransaction"
                        @disabled(empty($cart) || $this->hasInvalidQuantity || ($paymentMethod === 'cash' && ($paidAmount === null || $paidAmount < $grandTotal)))
                        class="group relative flex w-full items-center justify-center gap-2 overflow-hidden rounded-xl bg-brand-600 px-4 py-3.5 text-sm font-semibold text-white shadow-lg shadow-brand-600/20 transition-all duration-200 hover:bg-brand-700 hover:shadow-xl hover:shadow-brand-600/30 active:scale-[0.98] disabled:cursor-not-allowed disabled:bg-zinc-300 disabled:text-zinc-500 disabled:shadow-none dark:bg-brand-500 dark:shadow-brand-500/20 dark:hover:bg-brand-400 dark:disabled:bg-zinc-800 dark:disabled:text-zinc-600"
                    >
                        <span wire:loading.remove wire:target="processTransaction" class="flex items-center gap-2">
                            <flux:icon.check-circle class="size-5" />
                            Bayar Rp {{ number_format($grandTotal, 0, ',', '.') }}
                        </span>
                        <span wire:loading wire:target="processTransaction" class="flex items-center gap-2">
                            <flux:icon.arrow-path class="size-5 animate-spin" />
                            Memproses...
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal Pilih Produk Berdasarkan Kategori --}}
    <flux:modal name="pilih-produk-kategori" class="w-[calc(100vw-0.75rem)] max-w-6xl overflow-hidden sm:w-[calc(100vw-2rem)]">
        <div class="flex max-h-[calc(100dvh-1rem)] min-w-0 flex-col gap-3 overflow-hidden sm:max-h-[calc(100vh-3rem)] sm:gap-4">
            <div class="flex shrink-0 flex-col gap-3 border-b border-zinc-200 pb-3 pr-8 dark:border-zinc-700 sm:flex-row sm:items-start sm:justify-between sm:pb-4 sm:pr-10">
                <div class="min-w-0">
                    <div class="mb-1 flex items-center gap-2">
                        <div class="flex size-9 items-center justify-center rounded-lg bg-brand-50 text-brand-600 ring-1 ring-brand-100 dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/20">
                            <flux:icon.squares-2x2 class="size-4" />
                        </div>
                        <div class="min-w-0">
                            <flux:heading size="lg">Pilih Produk per Kategori</flux:heading>
                            <flux:subheading>Pilih kategori atau cari semua produk, lalu konfirmasi sebelum masuk keranjang.</flux:subheading>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid min-h-0 min-w-0 flex-1 grid-rows-[auto_minmax(0,1fr)] gap-3 overflow-hidden lg:grid-cols-[17rem_minmax(0,1fr)] lg:grid-rows-none lg:gap-4">
                {{-- Category list --}}
                <div class="min-h-0 min-w-0 rounded-xl border border-zinc-200 bg-zinc-50 p-2 dark:border-zinc-700 dark:bg-zinc-900/60 lg:flex lg:flex-col">
                    <div class="mb-2 flex items-center justify-between gap-2 px-2">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-zinc-500">
                            Kategori
                        </div>
                        <div class="text-[11px] font-medium text-zinc-400">
                            {{ $this->categories->count() }} grup
                        </div>
                    </div>

                    <div class="lg:hidden">
                        <flux:select wire:model.live="categoryBrowserCategoryId" class="w-full">
                            @forelse ($this->categories as $category)
                                <option value="{{ $category->id }}">
                                    {{ $category->name }} ({{ $category->products_count }})
                                </option>
                            @empty
                                <option value="">Belum ada kategori</option>
                            @endforelse
                        </flux:select>
                    </div>

                    <div class="hidden lg:flex lg:min-h-0 lg:flex-1 lg:flex-col lg:space-y-1 lg:overflow-y-auto lg:pr-1">
                        @forelse ($this->categories as $category)
                            @php $activeCategory = (int) $categoryBrowserCategoryId === (int) $category->id; @endphp
                            <button
                                type="button"
                                wire:click="selectCategoryInBrowser({{ $category->id }})"
                                wire:loading.attr="disabled"
                                wire:target="selectCategoryInBrowser"
                                class="flex min-h-10 w-full min-w-0 items-center justify-between gap-3 rounded-lg px-3 py-2 text-left text-sm transition-colors
                                    {{ $activeCategory
                                        ? 'bg-white text-brand-700 shadow-sm ring-1 ring-brand-200 dark:bg-brand-500/15 dark:text-brand-300 dark:ring-brand-500/30'
                                        : 'text-zinc-600 hover:bg-white hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100' }}"
                            >
                                <span class="truncate font-medium">{{ $category->name }}</span>
                                <span class="shrink-0 rounded-full bg-zinc-100 px-2 py-0.5 text-[11px] font-semibold text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                                    {{ $category->products_count }}
                                </span>
                            </button>
                        @empty
                            <div class="rounded-lg border border-dashed border-zinc-200 px-3 py-8 text-center text-sm text-zinc-500 dark:border-zinc-700">
                                Belum ada kategori.
                            </div>
                        @endforelse
                    </div>
                </div>

                {{-- Product browser --}}
                <div class="flex min-h-0 min-w-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="shrink-0 border-b border-zinc-200 p-3 dark:border-zinc-700">
                        @php
                            $isGlobalCategorySearch = trim($categoryBrowserSearch) !== '';
                            $selectedCategory = $this->categories->firstWhere('id', $categoryBrowserCategoryId);
                        @endphp
                        <div class="mb-3 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <div class="text-xs font-medium uppercase tracking-wide text-zinc-500">
                                    {{ $isGlobalCategorySearch ? 'Mode pencarian' : 'Kategori aktif' }}
                                </div>
                                <div class="truncate text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                                    {{ $isGlobalCategorySearch ? 'Semua kategori' : ($selectedCategory?->name ?? 'Pilih kategori') }}
                                </div>
                            </div>
                            <div class="shrink-0 rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                                {{ $this->categoryBrowserProducts->count() }} produk tampil{{ $this->categoryBrowserProducts->count() >= 60 ? ' (maks.)' : '' }}
                            </div>
                        </div>

                        <flux:input
                            wire:model.live.debounce.300ms="categoryBrowserSearch"
                            placeholder="Cari produk dari semua kategori..."
                            autocomplete="off"
                        >
                            <x-slot name="leading">
                                <flux:icon.magnifying-glass class="size-4 text-zinc-400" />
                            </x-slot>
                        </flux:input>
                    </div>

                    <div class="min-h-0 flex-1 overflow-y-auto p-3">
                        @if (! $categoryBrowserCategoryId)
                            <div class="flex min-h-72 flex-col items-center justify-center rounded-xl border border-dashed border-zinc-200 text-center dark:border-zinc-700">
                                <flux:icon.tag class="size-10 text-zinc-300 dark:text-zinc-600" />
                                <p class="mt-3 text-sm font-medium text-zinc-700 dark:text-zinc-300">Pilih kategori terlebih dahulu</p>
                                <p class="mt-1 text-xs text-zinc-500">Daftar produk akan muncul setelah kategori dipilih.</p>
                            </div>
                        @elseif ($this->categoryBrowserProducts->isEmpty())
                            <div class="flex min-h-72 flex-col items-center justify-center rounded-xl border border-dashed border-zinc-200 text-center dark:border-zinc-700">
                                <flux:icon.magnifying-glass class="size-10 text-zinc-300 dark:text-zinc-600" />
                                <p class="mt-3 text-sm font-medium text-zinc-700 dark:text-zinc-300">Produk tidak ditemukan</p>
                                <p class="mt-1 text-xs text-zinc-500">Coba kata kunci lain atau pilih kategori berbeda.</p>
                            </div>
                        @else
                            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                @foreach ($this->categoryBrowserProducts as $product)
                                    @php $stock = $product->stock_quantity ?? 0; @endphp
                                    <button
                                        type="button"
                                        x-on:click="$dispatch('modal-close', { name: 'pilih-produk-kategori' }); $wire.selectProduct({{ $product->id }})"
                                        @disabled($stock <= 0)
                                        aria-label="Pilih produk {{ $product->name }}"
                                        class="group flex overflow-hidden rounded-xl border border-zinc-200 bg-white text-left shadow-sm transition-all hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md disabled:cursor-not-allowed disabled:opacity-50 dark:border-zinc-700 dark:bg-zinc-800 dark:hover:border-brand-500/50 sm:block"
                                    >
                                        <div class="relative h-28 w-24 shrink-0 bg-zinc-100 dark:bg-zinc-900 sm:aspect-[4/3] sm:h-auto sm:w-full">
                                            @if ($product->image)
                                                <img src="{{ Storage::url($product->image) }}" alt="{{ $product->name }}" class="h-full w-full object-cover">
                                            @else
                                                <div class="flex h-full w-full flex-col items-center justify-center gap-1 text-zinc-400">
                                                    <flux:icon.photo class="size-9" />
                                                    <span class="text-[11px]">Tanpa foto</span>
                                                </div>
                                            @endif
                                            @if ($stock <= 0)
                                                <div class="absolute inset-0 flex items-center justify-center bg-white/70 text-xs font-semibold uppercase tracking-wide text-rose-600 backdrop-blur-[1px] dark:bg-zinc-950/70 dark:text-rose-400">
                                                    Stok Habis
                                                </div>
                                            @endif
                                        </div>

                                        <div class="min-w-0 flex-1 space-y-2 p-3">
                                            <div>
                                                <div class="line-clamp-2 min-h-10 text-sm font-semibold leading-tight text-zinc-900 dark:text-zinc-100">
                                                    {{ $product->name }}
                                                </div>
                                                <div class="mt-1 font-mono text-[11px] text-zinc-500">{{ $product->sku }}</div>
                                            </div>

                                            <div class="flex items-end justify-between gap-2">
                                                <div class="text-sm font-bold tabular-nums text-brand-600 dark:text-brand-400">
                                                    Rp {{ number_format($product->price, 0, ',', '.') }}
                                                </div>
                                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold
                                                    {{ $stock <= 0
                                                        ? 'bg-rose-50 text-rose-600 ring-1 ring-rose-200 dark:bg-rose-500/10 dark:text-rose-400 dark:ring-rose-500/30'
                                                        : ($stock <= 5
                                                            ? 'bg-amber-50 text-amber-700 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-400 dark:ring-amber-500/30'
                                                            : 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:ring-emerald-500/30') }}">
                                                    {{ $stock <= 0 ? 'Habis' : 'Stok ' . $stock }}
                                                </span>
                                            </div>
                                        </div>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </flux:modal>

    {{-- Modal Konfirmasi Produk --}}
    <flux:modal name="konfirmasi-produk" class="max-w-sm">
        @if (!empty($previewProduct))
            <div class="space-y-5">
                {{-- Product image --}}
                <div class="overflow-hidden rounded-xl bg-zinc-100 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:ring-zinc-700">
                    @if (!empty($previewProduct['image']))
                        <img
                            src="{{ Storage::url($previewProduct['image']) }}"
                            alt="{{ $previewProduct['name'] }}"
                            class="h-60 w-full object-cover"
                        >
                    @else
                        <div class="flex h-60 w-full flex-col items-center justify-center gap-2">
                            <flux:icon.photo class="size-16 text-zinc-300 dark:text-zinc-600" />
                            <span class="text-xs text-zinc-400 dark:text-zinc-500">Tidak ada foto produk</span>
                        </div>
                    @endif
                </div>

                {{-- Product info --}}
                <div class="space-y-2 text-center">
                    <h3 class="text-lg font-semibold leading-tight text-zinc-900 dark:text-zinc-50">
                        {{ $previewProduct['name'] }}
                    </h3>
                    <p class="font-mono text-xs text-zinc-500">{{ $previewProduct['sku'] }}</p>
                    <p class="text-2xl font-bold tabular-nums text-brand-600 dark:text-brand-400">
                        Rp {{ number_format($previewProduct['price'], 0, ',', '.') }}
                    </p>
                    @if (!empty($previewProduct['min_sell_price']))
                        <p class="text-sm font-medium tabular-nums text-amber-600 dark:text-amber-400">
                            Min Jual: Rp {{ number_format($previewProduct['min_sell_price'], 0, ',', '.') }}
                        </p>
                    @endif
                    <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold
                        {{ $previewProduct['stock'] <= 0
                            ? 'bg-rose-50 text-rose-600 ring-1 ring-rose-200 dark:bg-rose-500/10 dark:text-rose-400 dark:ring-rose-500/30'
                            : ($previewProduct['stock'] <= 5
                                ? 'bg-amber-50 text-amber-700 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-400 dark:ring-amber-500/30'
                                : 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:ring-emerald-500/30') }}">
                        <span class="size-1.5 rounded-full {{ $previewProduct['stock'] <= 0 ? 'bg-rose-500' : ($previewProduct['stock'] <= 5 ? 'bg-amber-500' : 'bg-emerald-500') }}"></span>
                        @if ($previewProduct['stock'] <= 0)
                            Stok Habis
                        @else
                            Stok: {{ $previewProduct['stock'] }} unit
                        @endif
                    </span>
                </div>

                {{-- Action buttons --}}
                <div class="flex gap-2">
                    <flux:modal.close class="flex-1">
                        <flux:button variant="outline" class="w-full">Batal</flux:button>
                    </flux:modal.close>
                    <flux:button
                        type="button"
                        variant="primary"
                        class="flex-1"
                        :disabled="$previewProduct['stock'] <= 0"
                        x-on:click="$dispatch('modal-close', { name: 'konfirmasi-produk' }); $wire.addToCart({{ $previewProduct['id'] ?? 0 }})"
                    >
                        <flux:icon.shopping-cart class="size-4" />
                        Tambah ke Keranjang
                    </flux:button>
                </div>
            </div>
        @endif
    </flux:modal>

    {{-- Modal Tambah Jasa --}}
    <flux:modal name="tambah-jasa" class="max-w-md">
        <div class="space-y-5">
            <div>
                <div class="mb-1 flex items-center gap-2">
                    <div class="flex size-8 items-center justify-center rounded-lg bg-amber-100 text-amber-600 dark:bg-amber-500/20 dark:text-amber-400">
                        <flux:icon.wrench-screwdriver class="size-4" />
                    </div>
                    <flux:heading size="lg">Tambah Jasa</flux:heading>
                </div>
                <flux:subheading>Tambahkan jasa pemasangan atau servis</flux:subheading>
            </div>

            <div class="space-y-4">
                <flux:textarea
                    wire:model="serviceNote"
                    label="Deskripsi Jasa"
                    placeholder="Contoh: Pasang spion motor, Servis helm, dll"
                    rows="3"
                    required
                />

                <div
                    x-data
                    @input="
                        let r=$event.target.value.replace(/[^0-9]/g,'');
                        $event.target.value=r?r.replace(/\B(?=(\d{3})+(?!\d))/g,'.'):'';
                        $wire.set('serviceFee', parseInt(r) || null, false);
                    "
                >
                    <flux:input
                        type="text"
                        label="Biaya Jasa (Rp)"
                        placeholder="0"
                        required
                    >
                        <x-slot name="prefix">Rp</x-slot>
                    </flux:input>
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Batal</flux:button>
                </flux:modal.close>
                <flux:button
                    type="button"
                    variant="primary"
                    x-on:click="$dispatch('modal-close', { name: 'tambah-jasa' }); $wire.addServiceItem()"
                >
                    <flux:icon.plus class="size-4" />
                    Tambah ke Keranjang
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
