<?php

use App\Models\Category;
use App\Models\Product;
use Flux\Flux;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;
    use WithFileUploads;

    public string $search = '';
    public ?int $filterCategory = null;
    public string $filterStatus = 'active'; // active, deleted, all

    // Form fields
    public ?int $editingId = null;
    public string $name = '';
    public ?int $category_id = null;
    public string $sku = '';
    public ?float $price = null;
    public ?float $cost_price = null;
    public ?float $min_sell_price = null;
    public string $description = '';
    public $image = null;
    public ?string $existingImage = null;
    public bool $removeExistingImage = false;

    public ?int $deletingId = null;
    public string $deletingName = '';

    public function updatedPrice($value): void
    {
        if ($value !== null && $value !== '') {
            $this->price = floatval(str_replace('.', '', $value));
        }
    }

    public function updatedCostPrice($value): void
    {
        if ($value !== null && $value !== '') {
            $this->cost_price = floatval(str_replace('.', '', $value));
        }
    }

    public function updatedMinSellPrice($value): void
    {
        if ($value !== null && $value !== '') {
            $this->min_sell_price = floatval(str_replace('.', '', $value));
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterCategory(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function products()
    {
        $query = Product::query()
            ->when($this->search, fn ($q) => $q->where(function ($query) {
                $query->where('name', 'like', "%{$this->search}%")
                    ->orWhere('sku', 'like', "%{$this->search}%");
            }))
            ->when($this->filterCategory, fn ($q) => $q->where('category_id', $this->filterCategory))
            ->with('category');
        
        // Handle soft delete filter
        match ($this->filterStatus) {
            'deleted' => $query->onlyTrashed(),
            'all' => $query->withTrashed(),
            default => $query, // active only
        };
        
        return $query->orderBy('name')->paginate(15);
    }

    #[Computed]
    public function categories()
    {
        return Category::orderBy('name')->get();
    }

    public function updatedImage(): void
    {
        // Auto-resize image if larger than 800px
        if ($this->image) {
            try {
                $path = $this->image->getRealPath();
                $resized = $this->resizeImage($path, 800, 800);

                if (! $resized) {
                    // Resize unsupported or failed — keep original file
                    \Log::warning('Product image resize skipped', ['path' => $path]);
                }
            } catch (\Throwable $e) {
                // Reset image so wire:loading state is cleared and user can retry
                $this->image = null;
                \Log::warning('Product image resize failed', ['error' => $e->getMessage()]);
                Flux::toast(variant: 'warning', text: 'Gagal memproses gambar. Pastikan format JPG/PNG/WebP dan resolusi tidak terlalu besar (maks 60MP).');
            }
        }
    }

    /**
     * Resize image using GD library. Returns true on success, false on skip/failure.
     */
    private function resizeImage(string $path, int $maxWidth, int $maxHeight): bool
    {
        $info = @getimagesize($path);
        if (! $info) {
            return false;
        }

        [$origWidth, $origHeight, $type] = $info;

        // Only handle supported image types. WebP is only added when the GD
        // build actually supports it (the container may be compiled without it),
        // otherwise we skip instead of hitting an undefined-function fatal.
        $supported = [IMAGETYPE_JPEG, IMAGETYPE_PNG];
        if (function_exists('imagecreatefromwebp')) {
            $supported[] = IMAGETYPE_WEBP;
        }
        if (! in_array($type, $supported, true)) {
            return false;
        }

        // Guard against OOM / decompression bombs. GD decodes a JPEG into a raw
        // truecolor bitmap of width*height*~4 bytes regardless of how small the
        // (compressed) file is, so a 48MP phone photo needs ~200MB+ of RAM. Reject
        // absurd resolutions before touching GD, then make sure the per-request
        // memory_limit has enough head-room for the decode step.
        $pixels = $origWidth * $origHeight;
        if ($pixels > 60_000_000) { // 60 MP hard ceiling
            throw new \RuntimeException('Image resolution too large');
        }
        $this->ensureMemoryForImage($pixels);

        // Calculate new dimensions
        $ratio = min($maxWidth / $origWidth, $maxHeight / $origHeight);

        if ($ratio >= 1) {
            return true; // Image is already small enough
        }

        $newWidth = (int) ($origWidth * $ratio);
        $newHeight = (int) ($origHeight * $ratio);

        // Create source image
        $srcImage = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG  => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };

        if (! $srcImage) {
            return false;
        }

        // Create destination image
        $dstImage = imagecreatetruecolor($newWidth, $newHeight);
        if (! $dstImage) {
            imagedestroy($srcImage);
            return false;
        }

        // Preserve transparency for PNG and WebP
        if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_WEBP) {
            imagealphablending($dstImage, false);
            imagesavealpha($dstImage, true);
            $transparent = imagecolorallocatealpha($dstImage, 255, 255, 255, 127);
            imagefilledrectangle($dstImage, 0, 0, $newWidth, $newHeight, $transparent);
        }

        // Resize
        $resized = imagecopyresampled(
            $dstImage, $srcImage,
            0, 0, 0, 0,
            $newWidth, $newHeight,
            $origWidth, $origHeight
        );

        if (! $resized) {
            imagedestroy($srcImage);
            imagedestroy($dstImage);
            return false;
        }

        // Save
        $saved = match ($type) {
            IMAGETYPE_JPEG => @imagejpeg($dstImage, $path, 85),
            IMAGETYPE_PNG  => @imagepng($dstImage, $path, 8),
            IMAGETYPE_WEBP => @imagewebp($dstImage, $path, 85),
            default => false,
        };

        imagedestroy($srcImage);
        imagedestroy($dstImage);

        return (bool) $saved;
    }

    /**
     * Make sure the per-request memory_limit can hold the decoded bitmap.
     * Raises the limit only when needed (never lowers it) and caps the bump
     * so a hostile upload can't exhaust the host.
     */
    private function ensureMemoryForImage(int $pixels): void
    {
        $current = $this->parseIniBytes((string) ini_get('memory_limit'));
        if ($current === -1) {
            return; // already unlimited
        }

        // ~4 bytes/pixel for the truecolor bitmap + GD/PHP overhead, on top of
        // what this request already uses.
        $needed = memory_get_usage(true) + (int) ($pixels * 4 * 1.8) + 48 * 1024 * 1024;

        if ($needed > $current) {
            $ceiling = 768 * 1024 * 1024;
            @ini_set('memory_limit', (string) min($needed, $ceiling));
        }
    }

    /**
     * Parse a php.ini shorthand byte value (e.g. "512M", "1G") to bytes.
     * Returns -1 for unlimited.
     */
    private function parseIniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }

        $unit = strtolower($value[strlen($value) - 1]);
        $number = (int) $value;

        return match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => (int) $value,
        };
    }

    public function generateSku(): string
    {
        $prefix = 'PRD';
        $timestamp = now()->format('Ymd');
        $random = strtoupper(substr(uniqid(), -4));
        
        do {
            $sku = "{$prefix}-{$timestamp}-{$random}";
        } while (Product::where('sku', $sku)->exists());
        
        return $sku;
    }

    public function create(): void
    {
        $this->resetForm();
        $this->sku = $this->generateSku();
        $this->dispatch('modal-show', name: 'produk-form');
    }

    public function edit(int $id): void
    {
        $product = Product::findOrFail($id);

        $this->editingId = $product->id;
        $this->name = $product->name;
        $this->category_id = $product->category_id;
        $this->sku = $product->sku;
        $this->price = $product->price;
        $this->cost_price = $product->cost_price;
        $this->min_sell_price = $product->min_sell_price;
        $this->description = $product->description ?? '';
        $this->existingImage = $product->image;
        $this->removeExistingImage = false;
        $this->dispatch('modal-show', name: 'produk-form');
    }

    public function removeImage(): void
    {
        if ($this->image) {
            // Cancel new upload
            $this->image = null;
        } elseif ($this->existingImage && !$this->removeExistingImage) {
            // Mark existing image for removal
            $this->removeExistingImage = true;
        } elseif ($this->removeExistingImage) {
            // Restore existing image
            $this->removeExistingImage = false;
        }
    }

    public function save(): void
    {
        $rules = [
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
            'sku' => 'required|string|max:50|unique:products,sku,' . $this->editingId,
            'price' => 'required|numeric|min:0|gte:cost_price',
            'cost_price' => 'required|numeric|min:0',
            'min_sell_price' => 'required|numeric|min:0|gte:cost_price|lte:price',
            'description' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,webp|max:2048', // max 2MB, format jpg/png/webp
        ];

        $messages = [
            'price.gte' => 'Harga jual tidak boleh lebih kecil dari harga modal.',
            'min_sell_price.gte' => 'Harga jual minimum tidak boleh lebih kecil dari harga modal.',
            'min_sell_price.lte' => 'Harga jual minimum tidak boleh lebih besar dari harga jual.',
            'price.required' => 'Harga jual wajib diisi.',
            'cost_price.required' => 'Harga modal wajib diisi.',
            'min_sell_price.required' => 'Harga jual minimum wajib diisi.',
            'name.required' => 'Nama produk wajib diisi.',
            'category_id.required' => 'Kategori wajib dipilih.',
            'sku.required' => 'SKU wajib diisi.',
            'sku.unique' => 'SKU sudah dipakai produk lain.',
            'image.image' => 'File yang diupload harus berupa gambar.',
            'image.mimes' => 'Format gambar harus JPG, PNG, atau WebP.',
            'image.max' => 'Ukuran gambar maksimal 2MB.',
        ];

        $validated = $this->validate($rules, $messages);

        // Handle image upload/removal
        if ($this->image) {
            // Delete old image if exists
            if ($this->editingId && $this->existingImage) {
                Storage::disk('public')->delete($this->existingImage);
            }
            
            $validated['image'] = $this->image->store('products', 'public');
        } elseif ($this->editingId && $this->removeExistingImage && $this->existingImage) {
            // Remove existing image
            Storage::disk('public')->delete($this->existingImage);
            $validated['image'] = null;
        } elseif (!$this->editingId) {
            unset($validated['image']);
        } else {
            // Keep existing image
            unset($validated['image']);
        }

        if ($this->editingId) {
            $product = Product::findOrFail($this->editingId);
            $product->update($validated);
            Flux::toast(variant: 'success', text: 'Produk berhasil diupdate.');
        } else {
            Product::create($validated);
            Flux::toast(variant: 'success', text: 'Produk berhasil ditambahkan.');
        }

        $this->dispatch('modal-close', name: 'produk-form');
        $this->resetForm();
        unset($this->products);
    }

    public function confirmDelete(int $id): void
    {
        $product = Product::findOrFail($id);
        $this->deletingId = $product->id;
        $this->deletingName = $product->name;
    }

    public function delete(): void
    {
        $product = Product::findOrFail($this->deletingId);

        // Prevent deleting products that still have inventory
        if ($product->stock_quantity > 0) {
            Flux::toast(variant: 'danger', text: "Produk \"{$product->name}\" tidak bisa dihapus karena masih memiliki stok. Habiskan atau sesuaikan stok terlebih dahulu.");
            $this->dispatch('modal-close', name: 'produk-delete');
            return;
        }

        // Soft delete: product hilang dari daftar tapi tetap ada di riwayat transaksi & log stok
        $product->delete();

        Flux::toast(variant: 'success', text: 'Produk berhasil dihapus.');
        $this->dispatch('modal-close', name: 'produk-delete');
        $this->deletingId = null;
        $this->deletingName = '';
        unset($this->products);
    }

    public function restore(int $id): void
    {
        $product = Product::onlyTrashed()->findOrFail($id);
        $product->restore();
        
        Flux::toast(variant: 'success', text: "Produk \"{$product->name}\" berhasil dikembalikan.");
        unset($this->products);
    }

    public function forceDelete(int $id): void
    {
        $product = Product::onlyTrashed()->findOrFail($id);
        
        // Prevent force delete if product has stock or transaction history
        if ($product->stock_quantity > 0) {
            Flux::toast(variant: 'danger', text: 'Produk tidak bisa dihapus permanen karena masih memiliki stok.');
            return;
        }
        
        if ($product->transactionItems()->count() > 0) {
            Flux::toast(variant: 'danger', text: 'Produk tidak bisa dihapus permanen karena memiliki riwayat transaksi.');
            return;
        }
        
        $productName = $product->name;
        
        // Delete image if exists
        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }
        
        $product->forceDelete();
        
        Flux::toast(variant: 'success', text: "Produk \"{$productName}\" berhasil dihapus permanen.");
        unset($this->products);
    }

    public function regenerateSku(): void
    {
        $this->sku = $this->generateSku();
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->category_id = null;
        $this->sku = '';
        $this->price = null;
        $this->cost_price = null;
        $this->min_sell_price = null;
        $this->description = '';
        $this->image = null;
        $this->existingImage = null;
        $this->removeExistingImage = false;
        $this->resetValidation();
    }
}; ?>

<div>
    {{-- Header + Search + Filter + Add Button --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col sm:flex-row gap-4 flex-1 max-w-3xl">
            {{-- Search --}}
            <div class="flex-1">
                <flux:input wire:model.live.debounce.300ms="search" placeholder="Cari produk (nama/SKU)...">
                    <x-slot name="leading">
                        <flux:icon.magnifying-glass class="size-4 text-zinc-400" />
                    </x-slot>
                </flux:input>
            </div>
            
            {{-- Filter Kategori --}}
            <div class="w-full sm:w-48">
                <flux:select wire:model.live="filterCategory">
                    <option value="">Semua Kategori</option>
                    @foreach ($this->categories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </flux:select>
            </div>
            
            {{-- Filter Status --}}
            <div class="w-full sm:w-40">
                <flux:select wire:model.live="filterStatus">
                    <option value="active">Aktif</option>
                    <option value="deleted">Terhapus</option>
                    <option value="all">Semua</option>
                </flux:select>
            </div>
        </div>
        
        {{-- Add Button --}}
        @if ($filterStatus !== 'deleted')
            <flux:button variant="primary" wire:click="create">
                <div class="flex items-center gap-2">
                    <flux:icon.plus class="size-4" />
                    <span>Tambah Produk</span>
                </div>
            </flux:button>
        @endif
    </div>

    {{-- Desktop Table --}}
    <div class="hidden lg:block mt-6">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Gambar</flux:table.column>
                <flux:table.column>SKU</flux:table.column>
                <flux:table.column>Nama</flux:table.column>
                <flux:table.column>Kategori</flux:table.column>
                <flux:table.column>Harga Jual</flux:table.column>
                <flux:table.column>Stok Total</flux:table.column>
                <flux:table.column class="w-24">Aksi</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->products as $product)
                    <flux:table.row :key="$product->id">
                        {{-- Gambar --}}
                        <flux:table.cell>
                            @if ($product->image)
                                <img src="{{ Storage::url($product->image) }}" alt="{{ $product->name }}" class="w-12 h-12 object-cover rounded-lg">
                            @else
                                <div class="w-12 h-12 bg-zinc-200 dark:bg-zinc-700 rounded-lg flex items-center justify-center">
                                    <flux:icon.photo class="size-6 text-zinc-400" />
                                </div>
                            @endif
                        </flux:table.cell>
                        
                        {{-- SKU --}}
                        <flux:table.cell>
                            <code class="text-xs bg-zinc-100 dark:bg-zinc-800 px-2 py-1 rounded">{{ $product->sku }}</code>
                        </flux:table.cell>
                        
                        {{-- Nama --}}
                        <flux:table.cell class="font-medium">
                            {{ $product->name }}
                            @if ($product->deleted_at)
                                <flux:badge size="sm" color="red" variant="pill" class="ml-2">Terhapus</flux:badge>
                            @endif
                        </flux:table.cell>
                        
                        {{-- Kategori --}}
                        <flux:table.cell>
                            <flux:badge size="sm" variant="pill" color="zinc">{{ $product->category->name }}</flux:badge>
                        </flux:table.cell>
                        
                        {{-- Harga Jual --}}
                        <flux:table.cell>
                            <span class="font-medium">Rp {{ number_format($product->price, 0, ',', '.') }}</span>
                        </flux:table.cell>
                        
                        {{-- Stok Total --}}
                        <flux:table.cell>
                            @php
                                $totalStock = $product->stock_quantity ?? 0;
                                $stockColor = $totalStock <= 5 ? 'red' : ($totalStock <= 10 ? 'yellow' : 'green');
                            @endphp
                            <flux:badge size="sm" variant="pill" :color="$stockColor">
                                {{ $totalStock }}
                            </flux:badge>
                        </flux:table.cell>
                        
                        {{-- Aksi --}}
                        <flux:table.cell>
                            <div class="flex items-center gap-1">
                                @if ($product->deleted_at)
                                    {{-- Deleted product actions --}}
                                    <flux:button 
                                        variant="ghost" 
                                        size="sm"
                                        class="text-green-500 hover:text-green-700"
                                        wire:click="restore({{ $product->id }})"
                                        wire:confirm="Yakin ingin mengembalikan produk ini?"
                                    >
                                        <flux:icon.arrow-uturn-left class="size-4" />
                                    </flux:button>
                                    <flux:button 
                                        variant="ghost" 
                                        size="sm"
                                        class="text-red-500 hover:text-red-700"
                                        wire:click="forceDelete({{ $product->id }})"
                                        wire:confirm="PERMANEN: Yakin ingin menghapus produk ini secara permanen? Data tidak bisa dikembalikan."
                                    >
                                        <flux:icon.trash class="size-4" />
                                    </flux:button>
                                @else
                                    {{-- Active product actions --}}
                                    <flux:button
                                        variant="ghost"
                                        size="sm"
                                        wire:click="edit({{ $product->id }})"
                                    >
                                        <flux:icon.pencil class="size-4" />
                                    </flux:button>
                                    <flux:button 
                                        variant="ghost" 
                                        size="sm"
                                        class="text-red-500 hover:text-red-700"
                                        x-on:click="$dispatch('modal-show', { name: 'produk-delete' }); $wire.confirmDelete({{ $product->id }})"
                                    >
                                        <flux:icon.trash class="size-4" />
                                    </flux:button>
                                @endif
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="7" class="text-center text-zinc-500 py-8">
                            @if ($search || $filterCategory)
                                Tidak ada produk yang cocok dengan filter
                            @elseif ($filterStatus === 'deleted')
                                Tidak ada produk yang terhapus.
                            @elseif ($filterStatus === 'all')
                                Belum ada produk.
                            @else
                                Belum ada produk aktif. Klik "Tambah Produk" untuk memulai.
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        <div class="mt-4">
            {{ $this->products->links() }}
        </div>
    </div>

    {{-- Mobile Card View --}}
    <div class="lg:hidden mt-6 space-y-3">
        @forelse ($this->products as $product)
            @php
                $totalStock = $product->total_stock ?? 0;
                $stockColor = $totalStock <= 5 ? 'red' : ($totalStock <= 10 ? 'yellow' : 'green');
            @endphp
            <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700 p-4 shadow-sm">
                {{-- Header: Gambar & Nama --}}
                <div class="flex items-start gap-3 mb-3">
                    @if ($product->image)
                        <img src="{{ Storage::url($product->image) }}" alt="{{ $product->name }}" class="w-14 h-14 object-cover rounded-lg shrink-0">
                    @else
                        <div class="w-14 h-14 bg-zinc-200 dark:bg-zinc-700 rounded-lg flex items-center justify-center shrink-0">
                            <flux:icon.photo class="size-6 text-zinc-400" />
                        </div>
                    @endif
                    <div class="flex-1 min-w-0">
                        <div class="font-semibold text-zinc-900 dark:text-white truncate">{{ $product->name }}</div>
                        <div class="text-xs text-zinc-500">{{ $product->sku }}</div>
                        @if ($product->deleted_at)
                            <flux:badge size="sm" color="red" variant="pill" class="mt-1">Terhapus</flux:badge>
                        @endif
                    </div>
                </div>

                {{-- Info Grid --}}
                <div class="grid grid-cols-2 gap-3 text-sm mb-3">
                    <div>
                        <div class="text-xs text-zinc-400">Kategori</div>
                        <flux:badge size="sm" variant="pill" color="zinc">{{ $product->category->name }}</flux:badge>
                    </div>
                    <div>
                        <div class="text-xs text-zinc-400">Harga</div>
                        <div class="font-semibold">Rp {{ number_format($product->price, 0, ',', '.') }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-zinc-400">Stok</div>
                        <flux:badge size="sm" variant="pill" :color="$stockColor">{{ $totalStock }}</flux:badge>
                    </div>
                </div>

                {{-- Actions --}}
                <div class="flex justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800">
                    @if ($product->deleted_at)
                        <flux:button 
                            variant="ghost" 
                            size="sm"
                            class="text-green-600"
                            wire:click="restore({{ $product->id }})"
                            wire:confirm="Yakin ingin mengembalikan produk ini?"
                        >
                            <flux:icon.arrow-uturn-left class="size-4" />
                            Kembalikan
                        </flux:button>
                        <flux:button 
                            variant="ghost" 
                            size="sm"
                            class="text-red-600"
                            wire:click="forceDelete({{ $product->id }})"
                            wire:confirm="Hapus permanen?"
                        >
                            <flux:icon.trash class="size-4" />
                            Hapus
                        </flux:button>
                    @else
                        <flux:button
                            variant="ghost"
                            size="sm"
                            wire:click="edit({{ $product->id }})"
                        >
                            <flux:icon.pencil class="size-4" />
                            Edit
                        </flux:button>
                        <flux:button 
                            variant="ghost" 
                            size="sm"
                            class="text-red-600"
                            x-on:click="$dispatch('modal-show', { name: 'produk-delete' }); $wire.confirmDelete({{ $product->id }})"
                        >
                            <flux:icon.trash class="size-4" />
                            Hapus
                        </flux:button>
                    @endif
                </div>
            </div>
        @empty
            <div class="text-center py-8 text-zinc-500">
                @if ($search || $filterCategory)
                    Tidak ada produk yang cocok dengan filter
                @elseif ($filterStatus === 'deleted')
                    Tidak ada produk yang terhapus.
                @elseif ($filterStatus === 'all')
                    Belum ada produk.
                @else
                    Belum ada produk aktif.
                @endif
            </div>
        @endforelse
        
        <div class="mt-4">
            {{ $this->products->links() }}
        </div>
    </div>

    {{-- Create/Edit Modal --}}
    <flux:modal name="produk-form" class="max-w-2xl">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Edit Produk' : 'Tambah Produk' }}</flux:heading>
                <flux:subheading>{{ $editingId ? 'Ubah data produk' : 'Isi data produk baru' }}</flux:subheading>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                {{-- Nama Produk --}}
                <flux:input 
                    wire:model="name" 
                    label="Nama Produk" 
                    placeholder="Contoh: Helm Full Face AGV K1"
                    required 
                />

                {{-- SKU --}}
                <div class="flex gap-2 items-end">
                    <div class="flex-1">
                        <flux:input 
                            wire:model="sku" 
                            label="SKU" 
                            placeholder="Auto-generate"
                            readonly
                        />
                    </div>
                    @if (!$editingId)
                        <flux:button type="button" variant="ghost" size="sm" wire:click="regenerateSku">
                            <flux:icon.arrow-path class="size-4" />
                        </flux:button>
                    @endif
                </div>

                {{-- Kategori --}}
                <flux:select wire:model="category_id" label="Kategori" required>
                    <option value="">Pilih Kategori</option>
                    @foreach ($this->categories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </flux:select>

                {{-- Harga Jual --}}
                <div
                    x-data="moneyField('price', @js((int)($price ?? 0)), true)"
                    @input="handleInput($event)"
                >
                    <flux:input
                        name="price"
                        type="text"
                        label="Harga Jual"
                        placeholder="0"
                        required
                    />
                    @error('price') <div class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</div> @enderror
                </div>

                {{-- Harga Modal (Cost) --}}
                <div
                    x-data="moneyField('cost_price', @js((int)($cost_price ?? 0)), true)"
                    @input="handleInput($event)"
                >
                    <flux:input
                        name="cost_price"
                        type="text"
                        label="Harga Modal"
                        placeholder="0"
                        required
                    />
                    @error('cost_price') <div class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</div> @enderror
                </div>

                {{-- Harga Jual Minimum --}}
                <div
                    x-data="moneyField('min_sell_price', @js((int)($min_sell_price ?? 0)), true)"
                    @input="handleInput($event)"
                    class="md:col-span-2"
                >
                    <flux:input
                        name="min_sell_price"
                        type="text"
                        label="Harga Jual Minimum"
                        description="Batas bawah harga setelah diskon. Kasir tidak bisa menjual di bawah angka ini. Disarankan = harga modal + margin minimum (mis. 15%)."
                        placeholder="0"
                        required
                    />
                    @error('min_sell_price') <div class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</div> @enderror
                </div>

                {{-- Gambar --}}
                <div class="md:col-span-2">
                    <flux:field>
                        <flux:label>Gambar Produk (Max 2MB, Auto-resize ke max 800px)</flux:label>
                        
                        <div class="mt-2">
                            {{-- Preview Area --}}
                            @if ($image || ($existingImage && !$removeExistingImage))
                                <div class="relative inline-block">
                                    @if ($image)
                                        <img src="{{ $image->temporaryUrl() }}" class="w-32 h-32 object-cover rounded-lg border-2 border-dashed border-zinc-300 dark:border-zinc-600">
                                    @else
                                        <img src="{{ Storage::url($existingImage) }}" class="w-32 h-32 object-cover rounded-lg border-2 border-dashed border-zinc-300 dark:border-zinc-600">
                                    @endif
                                    
                                    {{-- Tombol Hapus --}}
                                    <button 
                                        type="button" 
                                        wire:click="removeImage"
                                        class="absolute -top-2 -right-2 bg-red-500 hover:bg-red-600 text-white rounded-full p-1.5 shadow-lg transition-colors"
                                        title="Hapus gambar"
                                    >
                                        <flux:icon.x-mark class="size-4" />
                                    </button>
                                    
                                    {{-- Label Status --}}
                                    @if ($image)
                                        <span class="absolute -bottom-2 left-1/2 -translate-x-1/2 bg-blue-500 text-white text-xs px-2 py-0.5 rounded-full">Baru</span>
                                    @elseif ($removeExistingImage)
                                        <span class="absolute -bottom-2 left-1/2 -translate-x-1/2 bg-red-500 text-white text-xs px-2 py-0.5 rounded-full">Akan dihapus</span>
                                    @endif
                                </div>
                            @else
                                {{-- Upload Area --}}
                                <div class="flex items-center gap-4" x-data="imageUploader('image', 800)">
                                    <div class="w-32 h-32 bg-zinc-100 dark:bg-zinc-800 rounded-lg border-2 border-dashed border-zinc-300 dark:border-zinc-600 flex flex-col items-center justify-center text-zinc-400">
                                        <flux:icon.photo class="size-8 mb-2" />
                                        <span class="text-xs">Belum ada foto</span>
                                    </div>

                                    <div class="flex-1">
                                        <input
                                            type="file"
                                            x-ref="input"
                                            @change="handleFile($event)"
                                            accept="image/jpeg,image/png,image/webp"
                                            class="block w-full text-sm text-zinc-500
                                                file:mr-4 file:py-2.5 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold
                                                file:bg-blue-600 file:text-white hover:file:bg-blue-700
                                                dark:file:bg-blue-500 dark:hover:file:bg-blue-600
                                                cursor-pointer"
                                        >
                                        <p class="mt-2 text-xs text-zinc-500">
                                            Format: JPG, PNG, WebP. Dikecilkan otomatis di perangkat ke maks 800px sebelum diupload.
                                        </p>
                                        <flux:error name="image" />

                                        <div x-show="processing" class="mt-2 text-sm text-blue-500 flex items-center gap-2">
                                            <flux:icon.loading class="size-4 animate-spin" />
                                            <span x-text="statusText">Memproses gambar...</span>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </flux:field>
                </div>

                {{-- Deskripsi --}}
                <div class="md:col-span-2">
                    <flux:textarea 
                        wire:model="description" 
                        label="Deskripsi" 
                        placeholder="Deskripsi produk (opsional)"
                        rows="3" 
                    />
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">Batal</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">
                    {{ $editingId ? 'Update' : 'Simpan' }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Delete Confirmation Modal --}}
    <flux:modal name="produk-delete" class="max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Hapus Produk</flux:heading>
                <flux:subheading>
                    Apakah Anda yakin ingin menghapus produk <strong>"{{ $deletingName }}"</strong>?
                    Produk yang memiliki stok tidak bisa dihapus.
                </flux:subheading>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">Batal</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="delete">Hapus</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
