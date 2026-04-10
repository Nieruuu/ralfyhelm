<x-layouts::inventory :title="__('Inventory - Log Stok')">
    <flux:heading size="xl">Log Pergerakan Stok</flux:heading>
    <flux:subheading>Riwayat semua transaksi stok masuk, keluar, dan penyesuaian</flux:subheading>

    <div class="mt-6">
        <livewire:inventory.log-stok-manager />
    </div>
</x-layouts::inventory>
