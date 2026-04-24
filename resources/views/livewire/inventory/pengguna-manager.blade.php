<?php

use App\Models\Store;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

new class extends Component {
    use WithPagination;

    public string $search = '';
    public ?string $filterRole = null;

    // Form fields
    public ?int $editingId = null;
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public string $role = 'kasir';
    public ?int $store_id = null;

    public ?int $deletingId = null;
    public string $deletingName = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterRole(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function users()
    {
        return User::query()
            ->with(['roles', 'store'])
            ->when($this->search, fn ($q) => $q->where(function ($query) {
                $query->where('name', 'like', "%{$this->search}%")
                    ->orWhere('email', 'like', "%{$this->search}%");
            }))
            ->when($this->filterRole, fn ($q) => $q->whereHas('roles', function ($query) {
                $query->where('name', $this->filterRole);
            }))
            ->orderBy('name')
            ->paginate(15);
    }

    #[Computed]
    public function roles()
    {
        return Role::where('guard_name', 'web')->orderBy('name')->get();
    }

    #[Computed]
    public function stores()
    {
        return Store::orderBy('name')->get(['id', 'name']);
    }

    public function create(): void
    {
        $this->resetForm();
        $this->role = 'kasir';
    }

    public function edit(int $id): void
    {
        $user = User::with('roles')->findOrFail($id);

        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->password_confirmation = '';
        $this->role = $user->getRoleNames()->first() ?? 'kasir';
        $this->store_id = $user->store_id;
    }

    public function save(): void
    {
        $rules = [
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->editingId),
            ],
            'role' => ['required', Rule::in(['admin', 'kasir', 'owner'])],
            'store_id' => [
                Rule::requiredIf(fn () => $this->role === 'kasir'),
                'nullable',
                'exists:stores,id',
            ],
            'password' => [
                $this->editingId ? 'nullable' : 'required',
                'string',
                'min:8',
                'confirmed',
            ],
        ];

        $messages = [
            'store_id.required' => 'Cabang wajib dipilih untuk role kasir.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ];

        $validated = $this->validate($rules, $messages);

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'store_id' => $validated['store_id'] ?? null,
        ];

        if (!empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        if ($this->editingId) {
            $user = User::findOrFail($this->editingId);

            // Prevent demoting the last admin/owner
            if ($user->hasRole(['admin', 'owner']) && $this->role === 'kasir') {
                $remainingAdmins = User::role(['admin', 'owner'])
                    ->where('id', '!=', $user->id)
                    ->count();

                if ($remainingAdmins === 0) {
                    Flux::toast(variant: 'danger', text: 'Tidak bisa menurunkan role: ini adalah admin/owner terakhir.');
                    return;
                }
            }

            $user->update($data);
            $user->syncRoles([$this->role]);

            Flux::toast(variant: 'success', text: 'Pengguna berhasil diupdate.');
        } else {
            $data['password'] = Hash::make($validated['password']);
            $data['email_verified_at'] = now();

            $user = User::create($data);
            $user->assignRole($this->role);

            Flux::toast(variant: 'success', text: 'Pengguna berhasil ditambahkan.');
        }

        $this->dispatch('modal-close', name: 'pengguna-form');
        $this->resetForm();
        unset($this->users);
    }

    public function confirmDelete(int $id): void
    {
        $user = User::findOrFail($id);
        $this->deletingId = $user->id;
        $this->deletingName = $user->name;
    }

    public function delete(): void
    {
        $user = User::findOrFail($this->deletingId);

        // Prevent self-delete
        if ($user->id === auth()->id()) {
            Flux::toast(variant: 'danger', text: 'Tidak bisa menghapus akun Anda sendiri.');
            $this->dispatch('modal-close', name: 'pengguna-delete');
            return;
        }

        // Prevent deleting the last admin/owner
        if ($user->hasRole(['admin', 'owner'])) {
            $remainingAdmins = User::role(['admin', 'owner'])
                ->where('id', '!=', $user->id)
                ->count();

            if ($remainingAdmins === 0) {
                Flux::toast(variant: 'danger', text: 'Tidak bisa menghapus admin/owner terakhir.');
                $this->dispatch('modal-close', name: 'pengguna-delete');
                return;
            }
        }

        // Prevent deleting user with existing transactions (audit trail integrity)
        if ($user->transactions()->exists()) {
            Flux::toast(variant: 'danger', text: "Tidak bisa menghapus \"{$user->name}\" karena memiliki riwayat transaksi.");
            $this->dispatch('modal-close', name: 'pengguna-delete');
            return;
        }

        $user->delete();

        Flux::toast(variant: 'success', text: 'Pengguna berhasil dihapus.');
        $this->dispatch('modal-close', name: 'pengguna-delete');
        $this->deletingId = null;
        $this->deletingName = '';
        unset($this->users);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->email = '';
        $this->password = '';
        $this->password_confirmation = '';
        $this->role = 'kasir';
        $this->store_id = null;
        $this->resetValidation();
    }

    public function getRoleColor(string $role): string
    {
        return match ($role) {
            'owner' => 'purple',
            'admin' => 'blue',
            'kasir' => 'green',
            default => 'zinc',
        };
    }

    public function getRoleLabel(string $role): string
    {
        return match ($role) {
            'owner' => 'Owner',
            'admin' => 'Admin',
            'kasir' => 'Kasir',
            default => ucfirst($role),
        };
    }
}; ?>

<div>
    {{-- Header + Search + Filter + Add Button --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col sm:flex-row gap-4 flex-1 max-w-2xl">
            {{-- Search --}}
            <div class="flex-1">
                <flux:input wire:model.live.debounce.300ms="search" placeholder="Cari pengguna (nama/email)...">
                    <x-slot name="leading">
                        <flux:icon.magnifying-glass class="size-4 text-zinc-400" />
                    </x-slot>
                </flux:input>
            </div>

            {{-- Filter Role --}}
            <div class="w-full sm:w-48">
                <flux:select wire:model.live="filterRole" placeholder="Semua Role">
                    <option value="">Semua Role</option>
                    @foreach ($this->roles as $r)
                        <option value="{{ $r->name }}">{{ $this->getRoleLabel($r->name) }}</option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        {{-- Add Button --}}
        <flux:button variant="primary" x-on:click="$dispatch('modal-show', { name: 'pengguna-form' }); $wire.create()">
            <div class="flex items-center gap-2">
                <flux:icon.plus class="size-4" />
                <span>Tambah Pengguna</span>
            </div>
        </flux:button>
    </div>

    {{-- Table --}}
    <div class="mt-6">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Nama</flux:table.column>
                <flux:table.column>Email</flux:table.column>
                <flux:table.column>Role</flux:table.column>
                <flux:table.column>Cabang</flux:table.column>
                <flux:table.column>Dibuat</flux:table.column>
                <flux:table.column class="w-24">Aksi</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->users as $user)
                    <flux:table.row :key="$user->id">
                        {{-- Nama --}}
                        <flux:table.cell>
                            <div class="flex items-center gap-2">
                                <div class="w-8 h-8 rounded-full bg-zinc-200 dark:bg-zinc-700 flex items-center justify-center text-xs font-medium">
                                    {{ $user->initials() }}
                                </div>
                                <div>
                                    <div class="font-medium">{{ $user->name }}</div>
                                    @if ($user->id === auth()->id())
                                        <div class="text-xs text-blue-500">(Anda)</div>
                                    @endif
                                </div>
                            </div>
                        </flux:table.cell>

                        {{-- Email --}}
                        <flux:table.cell>
                            <span class="text-sm">{{ $user->email }}</span>
                        </flux:table.cell>

                        {{-- Role --}}
                        <flux:table.cell>
                            @php $userRole = $user->getRoleNames()->first(); @endphp
                            @if ($userRole)
                                <flux:badge size="sm" variant="pill" :color="$this->getRoleColor($userRole)">
                                    {{ $this->getRoleLabel($userRole) }}
                                </flux:badge>
                            @else
                                <span class="text-xs text-zinc-400">-</span>
                            @endif
                        </flux:table.cell>

                        {{-- Cabang --}}
                        <flux:table.cell>
                            <span class="text-sm">{{ $user->store?->name ?? '-' }}</span>
                        </flux:table.cell>

                        {{-- Created --}}
                        <flux:table.cell>
                            <div class="text-xs text-zinc-500">{{ $user->created_at->format('d M Y') }}</div>
                        </flux:table.cell>

                        {{-- Aksi --}}
                        <flux:table.cell>
                            <div class="flex items-center gap-1">
                                <flux:button
                                    variant="ghost"
                                    size="sm"
                                    x-on:click="$dispatch('modal-show', { name: 'pengguna-form' }); $wire.edit({{ $user->id }})"
                                >
                                    <flux:icon.pencil class="size-4" />
                                </flux:button>
                                @if ($user->id !== auth()->id())
                                    <flux:button
                                        variant="ghost"
                                        size="sm"
                                        class="text-red-500 hover:text-red-700"
                                        x-on:click="$dispatch('modal-show', { name: 'pengguna-delete' }); $wire.confirmDelete({{ $user->id }})"
                                    >
                                        <flux:icon.trash class="size-4" />
                                    </flux:button>
                                @endif
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6" class="text-center text-zinc-500 py-8">
                            @if ($search || $filterRole)
                                Tidak ada pengguna yang cocok dengan filter
                            @else
                                Belum ada pengguna. Klik "Tambah Pengguna" untuk memulai.
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        <div class="mt-4">
            {{ $this->users->links() }}
        </div>
    </div>

    {{-- Create/Edit Modal --}}
    <flux:modal name="pengguna-form" class="max-w-xl" wire:key="pengguna-form-{{ $editingId ?? 'create' }}">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Edit Pengguna' : 'Tambah Pengguna' }}</flux:heading>
                <flux:subheading>
                    {{ $editingId ? 'Ubah data pengguna. Kosongkan password jika tidak ingin diubah.' : 'Isi data pengguna baru.' }}
                </flux:subheading>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                {{-- Nama --}}
                <div class="md:col-span-2">
                    <flux:input
                        wire:model="name"
                        label="Nama Lengkap"
                        placeholder="Contoh: Budi Santoso"
                        required
                    />
                </div>

                {{-- Email --}}
                <div class="md:col-span-2">
                    <flux:input
                        wire:model="email"
                        type="email"
                        label="Email"
                        placeholder="contoh@email.com"
                        required
                    />
                </div>

                {{-- Role --}}
                <flux:select wire:model.live="role" label="Role" required>
                    @foreach ($this->roles as $r)
                        <option value="{{ $r->name }}">{{ $this->getRoleLabel($r->name) }}</option>
                    @endforeach
                </flux:select>

                {{-- Cabang --}}
                <flux:select wire:model="store_id" label="Cabang {{ $role === 'kasir' ? '*' : '(Opsional)' }}">
                    <option value="">-- Pilih Cabang --</option>
                    @foreach ($this->stores as $store)
                        <option value="{{ $store->id }}">{{ $store->name }}</option>
                    @endforeach
                </flux:select>

                {{-- Password --}}
                <flux:input
                    wire:model="password"
                    type="password"
                    label="Password {{ $editingId ? '(Kosongkan jika tidak diubah)' : '' }}"
                    placeholder="Minimal 8 karakter"
                    :required="!$editingId"
                />

                {{-- Password Confirmation --}}
                <flux:input
                    wire:model="password_confirmation"
                    type="password"
                    label="Konfirmasi Password"
                    placeholder="Ulangi password"
                    :required="!$editingId"
                />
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
    <flux:modal name="pengguna-delete" class="max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Hapus Pengguna</flux:heading>
                <flux:subheading>
                    Apakah Anda yakin ingin menghapus pengguna <strong>"{{ $deletingName }}"</strong>?
                    Pengguna yang memiliki riwayat transaksi tidak bisa dihapus untuk menjaga audit trail.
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
