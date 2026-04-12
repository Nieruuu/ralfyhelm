<x-layouts::kasir :title="__('Kasir - Riwayat Transaksi')">
    <div class="rh-page-bg -m-6 p-6 lg:-m-8 lg:p-8">
        {{-- Back to dashboard --}}
        @if (auth()->user()->hasAnyRole(['admin', 'owner']))
            <div class="mb-4">
                <a href="{{ route('inventory.dashboard') }}" wire:navigate class="inline-flex items-center gap-1.5 text-sm text-zinc-500 transition-colors hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100">
                    <flux:icon.arrow-left class="size-4" />
                    Kembali ke Dashboard
                </a>
            </div>
        @endif

        <div class="rh-animate-in mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <div class="flex items-center gap-2 text-xs font-medium uppercase tracking-wider text-brand-600 dark:text-brand-400">
                    <span class="size-1.5 rounded-full bg-brand-500"></span>
                    Rafly Helm · Riwayat
                </div>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-50 sm:text-3xl">
                    Riwayat Transaksi
                </h1>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                    @if (auth()->user()->hasRole('kasir'))
                        Lihat dan cetak ulang struk transaksi Anda.
                    @else
                        Lihat, filter, dan cetak ulang semua struk transaksi dari seluruh cabang.
                    @endif
                </p>
            </div>
            <flux:button :href="route('kasir.pos')" wire:navigate variant="primary" icon="shopping-cart" size="sm">
                Buka POS
            </flux:button>
        </div>

        <livewire:kasir.riwayat-manager />
    </div>
</x-layouts::kasir>
