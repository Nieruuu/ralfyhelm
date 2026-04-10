<x-layouts::inventory :title="__('Inventory - Dashboard')">
    <flux:heading size="xl">Dashboard</flux:heading>
    <flux:subheading>Ringkasan aktivitas toko hari ini</flux:subheading>

    <div class="mt-6">
        <livewire:inventory.dashboard-manager />
    </div>
</x-layouts::inventory>
