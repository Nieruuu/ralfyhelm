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

    // Form fields
    public ?int $editingId = null;
    public string $name = '';
    public ?int $category_id = null;
    public string $sku = '';
    public ?float $price = null;
    public ?float $cost_price = null;
    public string $description = '';
    public $image = null;
    public ?string $existingImage = null;
    public bool $removeExistingImage = false;

    public ?int $deletingId = null;
    public string $deletingName = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterCategory(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function products()
    {
        return Product::query()
            ->when($this->search, fn ($q) => $q->where(function ($query) {
                $query->where('name', 'like', "%{$this->search}%")
                    ->orWhere('sku', 'like', "%{$this->search}%");
            }))
            ->when($this->filterCategory, fn ($q) => $q->where('category_id', $this->filterCategory))
            ->with(['category', 'productStocks.store'])
            ->withSum('productStocks as total_stock', 'quantity')
            ->orderBy('name')
            ->paginate(15);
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
                $this->resizeImage($path, 800, 800);
            } catch (\Exception $e) {
                // If resize fails, continue with original
            }
        }
    }

    /**
     * Resize image using GD library
     */
    private function resizeImage(string $path, int $maxWidth, int $maxHeight): void
    {
        $info = getimagesize($path);
        if (!$info) return;

        list($origWidth, $origHeight, $type) = $info;

        // Calculate new dimensions
        $ratio = min($maxWidth / $origWidth, $maxHeight / $origHeight);
        
        if ($ratio >= 1) return; // Image is already small enough

        $newWidth = (int)($origWidth * $ratio);
        $newHeight = (int)($origHeight * $ratio);

        // Create source image
        switch ($type) {
            case IMAGETYPE_JPEG:
                $srcImage = imagecreatefromjpeg($path);
                break;
            case IMAGETYPE_PNG:
                $srcImage = imagecreatefrompng($path);
                imagealphablending($srcImage, true);
                imagesavealpha($srcImage, true);
                break;
            case IMAGETYPE_WEBP:
                $srcImage = imagecreatefromwebp($path);
                break;
            default:
                return;
        }

        if (!$srcImage) return;

        // Create destination image
        $dstImage = imagecreatetruecolor($newWidth, $newHeight);

        // Preserve transparency for PNG
        if ($type == IMAGETYPE_PNG) {
            imagealphablending($dstImage, false);
            imagesavealpha($dstImage, true);
            $transparent = imagecolorallocatealpha($dstImage, 255, 255, 255, 127);
            imagefilledrectangle($dstImage, 0, 0, $newWidth, $newHeight, $transparent);
        }

        // Resize
        imagecopyresampled(
            $dstImage, $srcImage,
            0, 0, 0, 0,
            $newWidth, $newHeight,
            $origWidth, $origHeight
        );

        // Save
        switch ($type) {
            case IMAGETYPE_JPEG:
                imagejpeg($dstImage, $path, 85);
                break;
            case IMAGETYPE_PNG:
                imagepng($dstImage, $path, 8);
                break;
            case IMAGETYPE_WEBP:
                imagewebp($dstImage, $path, 85);
                break;
        }

        imagedestroy($srcImage);
        imagedestroy($dstImage);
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
    }

    public function edit(int $id): void
    {
        $product = Product::with('productStocks')->findOrFail($id);
        
        $this->editingId = $product->id;
        $this->name = $product->name;
        $this->category_id = $product->category_id;
        $this->sku = $product->sku;
        $this->price = $product->price;
        $this->cost_price = $product->cost_price;
        $this->description = $product->description ?? '';
        $this->existingImage = $product->image;
        $this->removeExistingImage = false;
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
            'price' => 'required|numeric|min:0',
            'cost_price' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
            'image' => 'nullable|image|max:2048', // max 2MB
        ];

        $validated = $this->validate($rules);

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
        $product = Product::withSum('productStocks as total_stock', 'quantity')->findOrFail($id);
        $this->deletingId = $product->id;
        $this->deletingName = $product->name;
    }

    public function delete(): void
    {
        $product = Product::withSum('productStocks as total_stock', 'quantity')->findOrFail($this->deletingId);

        // Check if product has stock
        if ($product->total_stock > 0) {
            Flux::toast(variant: 'danger', text: "Produk \"{$product->name}\" tidak bisa dihapus karena masih memiliki stok.");
            $this->dispatch('modal-close', name: 'produk-delete');
            return;
        }

        // Delete image if exists
        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }

        $product->delete();
        Flux::toast(variant: 'success', text: 'Produk berhasil dihapus.');
        $this->dispatch('modal-close', name: 'produk-delete');
        $this->deletingId = null;
        $this->deletingName = '';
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
            <div class="w-full sm:w-64">
                <flux:select wire:model.live="filterCategory" placeholder="Semua Kategori">
                    <option value="">Semua Kategori</option>
                    @foreach ($this->categories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </flux:select>
            </div>
        </div>
        
        {{-- Add Button --}}
        <flux:button variant="primary" x-on:click="$dispatch('modal-show', { name: 'produk-form' }); $wire.create()">
            <div class="flex items-center gap-2">
                <flux:icon.plus class="size-4" />
                <span>Tambah Produk</span>
            </div>
        </flux:button>
    </div>

    {{-- Table --}}
    <div class="mt-6">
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
                        <flux:table.cell class="font-medium">{{ $product->name }}</flux:table.cell>
                        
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
                                $totalStock = $product->total_stock ?? 0;
                                $stockColor = $totalStock <= 5 ? 'red' : ($totalStock <= 10 ? 'yellow' : 'green');
                            @endphp
                            <flux:badge size="sm" variant="pill" :color="$stockColor">
                                {{ $totalStock }}
                            </flux:badge>
                        </flux:table.cell>
                        
                        {{-- Aksi --}}
                        <flux:table.cell>
                            <div class="flex items-center gap-1">
                                <flux:button 
                                    variant="ghost" 
                                    size="sm"
                                    x-on:click="$dispatch('modal-show', { name: 'produk-form' }); $wire.edit({{ $product->id }})"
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
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="7" class="text-center text-zinc-500 py-8">
                            @if ($search || $filterCategory)
                                Tidak ada produk yang cocok dengan filter
                            @else
                                Belum ada produk. Klik "Tambah Produk" untuk memulai.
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
                <flux:input 
                    wire:model="price" 
                    type="number"
                    label="Harga Jual" 
                    placeholder="0"
                    min="0"
                    required 
                />

                {{-- Harga Modal (Cost) --}}
                <flux:input 
                    wire:model="cost_price" 
                    type="number"
                    label="Harga Modal (Opsional)" 
                    placeholder="0"
                    min="0"
                />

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
                                <div class="flex items-center gap-4">
                                    <div class="w-32 h-32 bg-zinc-100 dark:bg-zinc-800 rounded-lg border-2 border-dashed border-zinc-300 dark:border-zinc-600 flex flex-col items-center justify-center text-zinc-400">
                                        <flux:icon.photo class="size-8 mb-2" />
                                        <span class="text-xs">Belum ada foto</span>
                                    </div>
                                    
                                    <div class="flex-1">
                                        <input 
                                            type="file" 
                                            wire:model="image"
                                            accept="image/jpeg,image/png,image/webp"
                                            class="block w-full text-sm text-zinc-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-zinc-100 file:text-zinc-700 hover:file:bg-zinc-200 dark:file:bg-zinc-800 dark:file:text-zinc-300 cursor-pointer"
                                        >
                                        <p class="mt-2 text-xs text-zinc-500">
                                            Format: JPG, PNG, WebP. Max 2MB. Auto-resize ke 800px.
                                        </p>
                                        <flux:error name="image" />
                                        
                                        <div wire:loading wire:target="image" class="mt-2 text-sm text-blue-500 flex items-center gap-2">
                                            <flux:icon.loading class="size-4 animate-spin" />
                                            Mengupload dan resize gambar...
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
