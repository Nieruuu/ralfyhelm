<x-layouts::inventory :title="__('Inventory - Kelola Pengguna')">
    <div class="mb-4">
        <a href="{{ route('inventory.dashboard') }}" wire:navigate class="inline-flex items-center gap-1.5 text-sm text-zinc-500 transition-colors hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100">
            <flux:icon.arrow-left class="size-4" />
            Kembali ke Dashboard
        </a>
    </div>
    <flux:heading size="xl">Kelola Pengguna</flux:heading>
    <flux:subheading>Tambah, edit, dan hapus akun admin, owner, dan kasir</flux:subheading>

    <div class="mt-6">
        <livewire:inventory.pengguna-manager />
    </div>
</x-layouts::inventory>
