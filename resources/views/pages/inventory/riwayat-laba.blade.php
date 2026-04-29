<x-layouts::inventory :title="__('Riwayat Laba & Omset')">
    <div class="rh-page-bg -m-6 p-6 lg:-m-8 lg:p-8">
        {{-- Back to dashboard --}}
        <div class="rh-animate-in mb-4">
            <a href="{{ route('inventory.dashboard') }}" wire:navigate class="inline-flex items-center gap-1.5 text-sm text-zinc-500 transition-colors hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100">
                <flux:icon.arrow-left class="size-4" />
                Kembali ke Dashboard
            </a>
        </div>

        {{-- Page header --}}
        <div class="rh-animate-in mb-6">
            <div class="flex items-center gap-2 text-xs font-medium uppercase tracking-wider text-brand-600 dark:text-brand-400">
                <span class="size-1.5 rounded-full bg-brand-500"></span>
                Rafly Helm · Inventory
            </div>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">
                Riwayat Laba & Omset
            </h1>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                Rekap penjualan dan keuntungan per periode.
            </p>
        </div>

        <livewire:inventory.riwayat-laba-manager />
    </div>
</x-layouts::inventory>
