<x-layouts::inventory :title="__('Inventory - Stok Keluar')">
    <div class="mb-4">
        <a href="{{ route('inventory.dashboard') }}" wire:navigate class="inline-flex items-center gap-1.5 text-sm text-zinc-500 transition-colors hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100">
            <flux:icon.arrow-left class="size-4" />
            Kembali ke Dashboard
        </a>
    </div>
    <flux:heading size="xl">Stok Keluar</flux:heading>
    <flux:subheading>Catat pengurangan stok di luar penjualan (rusak, hilang, retur supplier, dsb.)</flux:subheading>

    <div class="mt-6">
        <livewire:inventory.stok-keluar-manager />
    </div>
</x-layouts::inventory>
