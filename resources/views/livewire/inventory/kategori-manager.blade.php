<?php

use App\Models\Category;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public string $search = '';

    // Form fields
    public ?int $editingId = null;
    public string $name = '';
    public string $description = '';

    public ?int $deletingId = null;
    public string $deletingName = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function categories()
    {
        return Category::query()
            ->when($this->search, fn ($q) => $q->where('name', 'like', "%{$this->search}%"))
            ->withCount('products')
            ->orderBy('name')
            ->paginate(10);
    }

    public function create(): void
    {
        $this->resetForm();
    }

    public function edit(int $id): void
    {
        $category = Category::findOrFail($id);
        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->description = $category->description ?? '';
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => 'required|string|max:100|unique:categories,name,' . $this->editingId,
            'description' => 'nullable|string',
        ]);

        if ($this->editingId) {
            Category::findOrFail($this->editingId)->update($validated);
            Flux::toast(variant: 'success', text: 'Kategori berhasil diupdate.');
        } else {
            Category::create($validated);
            Flux::toast(variant: 'success', text: 'Kategori berhasil ditambahkan.');
        }

        $this->dispatch('modal-close', name: 'kategori-form');
        $this->resetForm();
        unset($this->categories);
    }

    public function confirmDelete(int $id): void
    {
        $category = Category::findOrFail($id);
        $this->deletingId = $category->id;
        $this->deletingName = $category->name;
    }

    public function delete(): void
    {
        $category = Category::withCount('products')->findOrFail($this->deletingId);

        if ($category->products_count > 0) {
            Flux::toast(variant: 'danger', text: "Kategori \"{$category->name}\" tidak bisa dihapus karena masih memiliki {$category->products_count} produk.");
            $this->dispatch('modal-close', name: 'kategori-delete');
            return;
        }

        $category->delete();
        Flux::toast(variant: 'success', text: 'Kategori berhasil dihapus.');
        $this->dispatch('modal-close', name: 'kategori-delete');
        $this->deletingId = null;
        $this->deletingName = '';
        unset($this->categories);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->description = '';
        $this->resetValidation();
    }
}; ?>

<div>
    {{-- Header + Search + Add Button --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex-1 max-w-sm">
            <flux:input wire:model.live.debounce.300ms="search" placeholder="Cari kategori...">
                <x-slot name="leading">
                    <flux:icon.magnifying-glass class="size-4 text-zinc-400" />
                </x-slot>
            </flux:input>
        </div>
        <flux:button variant="primary" x-on:click="$dispatch('modal-show', { name: 'kategori-form' }); $wire.create()">
            <div class="flex items-center gap-2">
                <flux:icon.plus class="size-4" />
                <span>Tambah Kategori</span>
            </div>
        </flux:button>
    </div>

    {{-- Desktop Table --}}
    <div class="hidden lg:block mt-6">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Nama</flux:table.column>
                <flux:table.column>Deskripsi</flux:table.column>
                <flux:table.column>Jumlah Produk</flux:table.column>
                <flux:table.column class="w-32">Aksi</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->categories as $category)
                    <flux:table.row :key="$category->id">
                        <flux:table.cell class="font-medium">{{ $category->name }}</flux:table.cell>
                        <flux:table.cell class="text-zinc-500 dark:text-zinc-400">{{ $category->description ?? '-' }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" variant="pill">{{ $category->products_count }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex items-center gap-2">
                                <flux:button 
                                    variant="ghost" 
                                    size="sm" 
                                    x-on:click="$dispatch('modal-show', { name: 'kategori-form' }); $wire.edit({{ $category->id }})"
                                >
                                    <flux:icon.pencil class="size-4" />
                                </flux:button>
                                <flux:button 
                                    variant="ghost" 
                                    size="sm" 
                                    class="text-red-500 hover:text-red-700"
                                    x-on:click="$dispatch('modal-show', { name: 'kategori-delete' }); $wire.confirmDelete({{ $category->id }})"
                                >
                                    <flux:icon.trash class="size-4" />
                                </flux:button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="4" class="text-center text-zinc-500 py-8">
                            @if ($search)
                                Tidak ada kategori yang cocok dengan "{{ $search }}"
                            @else
                                Belum ada kategori. Klik "Tambah Kategori" untuk memulai.
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        <div class="mt-4">
            {{ $this->categories->links() }}
        </div>
    </div>

    {{-- Mobile Card View --}}
    <div class="lg:hidden mt-6 space-y-3">
        @forelse ($this->categories as $category)
            <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700 p-4 shadow-sm">
                {{-- Header: Nama & Badge --}}
                <div class="flex items-center justify-between mb-2">
                    <div class="font-semibold text-zinc-900 dark:text-white">{{ $category->name }}</div>
                    <flux:badge size="sm" variant="pill" color="blue">{{ $category->products_count }} Produk</flux:badge>
                </div>

                {{-- Deskripsi --}}
                <div class="text-sm text-zinc-500 dark:text-zinc-400 mb-3">
                    {{ $category->description ?? 'Tidak ada deskripsi' }}
                </div>

                {{-- Actions --}}
                <div class="flex justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800">
                    <flux:button 
                        variant="ghost" 
                        size="sm"
                        x-on:click="$dispatch('modal-show', { name: 'kategori-form' }); $wire.edit({{ $category->id }})"
                    >
                        <flux:icon.pencil class="size-4" />
                        Edit
                    </flux:button>
                    <flux:button 
                        variant="ghost" 
                        size="sm"
                        class="text-red-600"
                        x-on:click="$dispatch('modal-show', { name: 'kategori-delete' }); $wire.confirmDelete({{ $category->id }})"
                    >
                        <flux:icon.trash class="size-4" />
                        Hapus
                    </flux:button>
                </div>
            </div>
        @empty
            <div class="text-center py-8 text-zinc-500">
                @if ($search)
                    Tidak ada kategori yang cocok dengan "{{ $search }}"
                @else
                    Belum ada kategori.
                @endif
            </div>
        @endforelse

        <div class="mt-4">
            {{ $this->categories->links() }}
        </div>
    </div>

    {{-- Create/Edit Modal --}}
    <flux:modal name="kategori-form" class="max-w-lg">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Edit Kategori' : 'Tambah Kategori' }}</flux:heading>
                <flux:subheading>{{ $editingId ? 'Ubah data kategori' : 'Isi data kategori baru' }}</flux:subheading>
            </div>

            <flux:input wire:model="name" label="Nama Kategori" placeholder="Contoh: Helm Full Face" required />
            <flux:textarea wire:model="description" label="Deskripsi" placeholder="Deskripsi kategori (opsional)" rows="3" />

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
    <flux:modal name="kategori-delete" class="max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Hapus Kategori</flux:heading>
                <flux:subheading>
                    Apakah Anda yakin ingin menghapus kategori <strong>"{{ $deletingName }}"</strong>?
                    Kategori yang memiliki produk tidak bisa dihapus.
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
