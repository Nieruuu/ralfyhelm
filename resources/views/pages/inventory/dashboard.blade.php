<x-layouts::inventory :title="__('Inventory - Dashboard')">
    <div class="rh-page-bg -m-6 p-6 lg:-m-8 lg:p-8">
        {{-- Page header --}}
        <div class="rh-animate-in mb-6">
            <div class="flex items-center gap-2 text-xs font-medium uppercase tracking-wider text-brand-600 dark:text-brand-400">
                <span class="size-1.5 rounded-full bg-brand-500"></span>
                Rafly Helm · Inventory
            </div>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">
                Selamat datang, {{ explode(' ', auth()->user()->name)[0] }}
            </h1>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                Ringkasan aktivitas toko hari ini, {{ now()->translatedFormat('l d F Y') }}.
            </p>
        </div>

        {{-- Menu Cepat --}}
        <div class="rh-animate-in mb-8" style="animation-delay:40ms">
            <h2 class="mb-3 text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Menu Cepat</h2>
            <div class="grid grid-cols-3 gap-2 sm:grid-cols-3 md:grid-cols-3 lg:grid-cols-9">
                <a href="{{ route('kasir.pos') }}" wire:navigate
                   class="group flex flex-col items-center gap-2 rounded-xl border border-zinc-200 bg-white p-3 text-center transition-all hover:border-blue-300 hover:shadow-md dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-blue-500/40">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-blue-50 text-blue-600 ring-1 ring-blue-100 transition-transform group-hover:scale-110 dark:bg-blue-500/10 dark:text-blue-400 dark:ring-blue-500/20">
                        <flux:icon.shopping-cart class="size-5" />
                    </div>
                    <span class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Buka Kasir</span>
                </a>

                <a href="{{ route('inventory.produk') }}" wire:navigate
                   class="group flex flex-col items-center gap-2 rounded-xl border border-zinc-200 bg-white p-3 text-center transition-all hover:border-violet-300 hover:shadow-md dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-violet-500/40">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-violet-50 text-violet-600 ring-1 ring-violet-100 transition-transform group-hover:scale-110 dark:bg-violet-500/10 dark:text-violet-400 dark:ring-violet-500/20">
                        <flux:icon.cube class="size-5" />
                    </div>
                    <span class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Produk</span>
                </a>

                <a href="{{ route('inventory.kategori') }}" wire:navigate
                   class="group flex flex-col items-center gap-2 rounded-xl border border-zinc-200 bg-white p-3 text-center transition-all hover:border-amber-300 hover:shadow-md dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-amber-500/40">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-amber-50 text-amber-600 ring-1 ring-amber-100 transition-transform group-hover:scale-110 dark:bg-amber-500/10 dark:text-amber-400 dark:ring-amber-500/20">
                        <flux:icon.tag class="size-5" />
                    </div>
                    <span class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Kategori</span>
                </a>

                <a href="{{ route('inventory.stok-masuk') }}" wire:navigate
                   class="group flex flex-col items-center gap-2 rounded-xl border border-zinc-200 bg-white p-3 text-center transition-all hover:border-emerald-300 hover:shadow-md dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-emerald-500/40">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 ring-1 ring-emerald-100 transition-transform group-hover:scale-110 dark:bg-emerald-500/10 dark:text-emerald-400 dark:ring-emerald-500/20">
                        <flux:icon.archive-box-arrow-down class="size-5" />
                    </div>
                    <span class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Stok Masuk</span>
                </a>

                <a href="{{ route('inventory.stok-keluar') }}" wire:navigate
                   class="group flex flex-col items-center gap-2 rounded-xl border border-zinc-200 bg-white p-3 text-center transition-all hover:border-orange-300 hover:shadow-md dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-orange-500/40">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-orange-50 text-orange-600 ring-1 ring-orange-100 transition-transform group-hover:scale-110 dark:bg-orange-500/10 dark:text-orange-400 dark:ring-orange-500/20">
                        <flux:icon.archive-box-x-mark class="size-5" />
                    </div>
                    <span class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Stok Keluar</span>
                </a>

                <a href="{{ route('inventory.pergerakan-stok') }}" wire:navigate
                   class="group flex flex-col items-center gap-2 rounded-xl border border-zinc-200 bg-white p-3 text-center transition-all hover:border-rose-300 hover:shadow-md dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-rose-500/40">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-rose-50 text-rose-600 ring-1 ring-rose-100 transition-transform group-hover:scale-110 dark:bg-rose-500/10 dark:text-rose-400 dark:ring-rose-500/20">
                        <flux:icon.arrows-right-left class="size-5" />
                    </div>
                    <span class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Pergerakan Stok</span>
                </a>

                <a href="{{ route('kasir.riwayat') }}" wire:navigate
                   class="group flex flex-col items-center gap-2 rounded-xl border border-zinc-200 bg-white p-3 text-center transition-all hover:border-cyan-300 hover:shadow-md dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-cyan-500/40">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-cyan-50 text-cyan-600 ring-1 ring-cyan-100 transition-transform group-hover:scale-110 dark:bg-cyan-500/10 dark:text-cyan-400 dark:ring-cyan-500/20">
                        <flux:icon.clock class="size-5" />
                    </div>
                    <span class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Riwayat</span>
                </a>

                <a href="{{ route('inventory.pengguna') }}" wire:navigate
                   class="group flex flex-col items-center gap-2 rounded-xl border border-zinc-200 bg-white p-3 text-center transition-all hover:border-indigo-300 hover:shadow-md dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-indigo-500/40">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 ring-1 ring-indigo-100 transition-transform group-hover:scale-110 dark:bg-indigo-500/10 dark:text-indigo-400 dark:ring-indigo-500/20">
                        <flux:icon.users class="size-5" />
                    </div>
                    <span class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Pengguna</span>
                </a>

                <a href="{{ route('inventory.pengaturan') }}" wire:navigate
                   class="group flex flex-col items-center gap-2 rounded-xl border border-zinc-200 bg-white p-3 text-center transition-all hover:border-slate-300 hover:shadow-md dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-slate-500/40">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-slate-50 text-slate-600 ring-1 ring-slate-100 transition-transform group-hover:scale-110 dark:bg-slate-500/10 dark:text-slate-400 dark:ring-slate-500/20">
                        <flux:icon.cog-6-tooth class="size-5" />
                    </div>
                    <span class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Pengaturan</span>
                </a>
            </div>
        </div>

        <livewire:inventory.dashboard-manager />
    </div>
</x-layouts::inventory>
