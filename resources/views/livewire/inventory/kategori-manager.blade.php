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

    public bool $showModal = false;
    public bool $showDeleteModal = false;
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
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $category = Category::findOrFail($id);
        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->description = $category->description ?? '';
        $this->showModal = true;
    }

    public function save(): void
    {
        $rules = [
            'name' => 'required|string|max:100|unique:categories,name,' . $this->editingId,
            'description' => 'nullable|string',
        ];

        $validated = $this->validate($rules);

        if ($this->editingId) {
            $category = Category::findOrFail($this->editingId);
            $category->update($validated);
            Flux::toast(variant: 'success', text: 'Kategori berhasil diupdate.');
        } else {
            Category::create($validated);
            Flux::toast(variant: 'success', text: 'Kategori berhasil ditambahkan.');
        }

        $this->showModal = false;
        $this->resetForm();
        unset($this->categories);
    }

    public function confirmDelete(int $id): void
    {
        $category = Category::findOrFail($id);
        $this->deletingId = $category->id;
        $this->deletingName = $category->name;
        $this->showDeleteModal = true;
    }

    public function delete(): void
    {
        $category = Category::withCount('products')->findOrFail($this->deletingId);

        if ($category->products_count > 0) {
            Flux::toast(variant: 'danger', text: "Kategori \"{$category->name}\" tidak bisa dihapus karena masih memiliki {$category->products_count} produk.");
            $this->showDeleteModal = false;
            return;
        }

        $category->delete();
        Flux::toast(variant: 'success', text: 'Kategori berhasil dihapus.');
        $this->showDeleteModal = false;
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
            <flux:input wire:model.live.debounce.300ms="search" placeholder="Cari kategori..." icon="magnifying-glass" />
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">
            Tambah Kategori
        </flux:button>
    </div>

    {{-- Table --}}
    <div class="mt-6">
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
                            <div class="flex items-center gap-1">
                                <flux:button variant="ghost" size="sm" icon="pencil" wire:click="edit({{ $category->id }})" />
                                <flux:button variant="ghost" size="sm" icon="trash" wire:click="confirmDelete({{ $category->id }})" class="text-red-500 hover:text-red-700" />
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

    {{-- Create/Edit Modal --}}
    <flux:modal name="kategori-form" :show="$showModal" class="max-w-lg" @close="$set('showModal', false)">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Edit Kategori' : 'Tambah Kategori' }}</flux:heading>
                <flux:subheading>{{ $editingId ? 'Ubah data kategori' : 'Isi data kategori baru' }}</flux:subheading>
            </div>

            <flux:input wire:model="name" label="Nama Kategori" placeholder="Contoh: Helm Full Face" required />
            <flux:textarea wire:model="description" label="Deskripsi" placeholder="Deskripsi kategori (opsional)" rows="3" />

            <div class="flex justify-end gap-2">
                <flux:button variant="ghost" wire:click="$set('showModal', false)">Batal</flux:button>
                <flux:button variant="primary" type="submit">
                    {{ $editingId ? 'Update' : 'Simpan' }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Delete Confirmation Modal --}}
    <flux:modal name="kategori-delete" :show="$showDeleteModal" class="max-w-md" @close="$set('showDeleteModal', false)">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Hapus Kategori</flux:heading>
                <flux:subheading>
                    Apakah Anda yakin ingin menghapus kategori <strong>"{{ $deletingName }}"</strong>?
                    Kategori yang memiliki produk tidak bisa dihapus.
                </flux:subheading>
            </div>

            <div class="flex justify-end gap-2">
                <flux:button variant="ghost" wire:click="$set('showDeleteModal', false)">Batal</flux:button>
                <flux:button variant="danger" wire:click="delete">Hapus</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
