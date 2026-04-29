<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100 antialiased">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <flux:sidebar.brand name="Rafly Helm" href="{{ route('inventory.dashboard') }}" wire:navigate>
                    <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-accent-content text-accent-foreground">
                        <x-app-logo-icon class="size-5 fill-current text-white dark:text-black" />
                    </x-slot>
                </flux:sidebar.brand>
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group heading="Menu Utama" class="grid">
                    <flux:sidebar.item icon="home" :href="route('inventory.dashboard')" :current="request()->routeIs('inventory.dashboard')" wire:navigate>
                        Dashboard
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="shopping-cart" :href="route('kasir.pos')" :current="request()->routeIs('kasir.*')" wire:navigate>
                        Kasir (POS)
                    </flux:sidebar.item>
                </flux:sidebar.group>

                <flux:sidebar.group heading="Inventory" class="grid">
                    <flux:sidebar.item icon="cube" :href="route('inventory.produk')" :current="request()->routeIs('inventory.produk')" wire:navigate>
                        Produk
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="tag" :href="route('inventory.kategori')" :current="request()->routeIs('inventory.kategori')" wire:navigate>
                        Kategori
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="archive-box-arrow-down" :href="route('inventory.stok-masuk')" :current="request()->routeIs('inventory.stok-masuk')" wire:navigate>
                        Stok Masuk
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="archive-box-x-mark" :href="route('inventory.stok-keluar')" :current="request()->routeIs('inventory.stok-keluar')" wire:navigate>
                        Stok Keluar
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="arrows-right-left" :href="route('inventory.pergerakan-stok')" :current="request()->routeIs('inventory.pergerakan-stok')" wire:navigate>
                        Pergerakan Stok
                    </flux:sidebar.item>
                </flux:sidebar.group>

                <flux:sidebar.group heading="Laporan" class="grid">
                    <flux:sidebar.item icon="chart-bar" :href="route('inventory.riwayat-laba')" :current="request()->routeIs('inventory.riwayat-laba')" wire:navigate>
                        Riwayat Laba & Omset
                    </flux:sidebar.item>
                </flux:sidebar.group>

                <flux:sidebar.group heading="Pengaturan" class="grid">
                    <flux:sidebar.item icon="users" :href="route('inventory.pengguna')" :current="request()->routeIs('inventory.pengguna')" wire:navigate>
                        Kelola Pengguna
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="cog-6-tooth" :href="route('inventory.pengaturan')" :current="request()->routeIs('inventory.pengaturan')" wire:navigate>
                        Pengaturan Toko
                    </flux:sidebar.item>
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />

            <!-- Theme toggle + user info di sidebar desktop -->
            <div class="mx-2 mb-2 flex items-center justify-between gap-2 rounded-xl border border-zinc-200/80 bg-white/60 px-2.5 py-2 dark:border-zinc-800 dark:bg-zinc-900/40">
                <div class="min-w-0 flex-1">
                    <div class="truncate text-xs font-medium text-zinc-700 dark:text-zinc-300">
                        {{ ucfirst(auth()->user()->getRoleNames()->first() ?? '-') }}
                    </div>
                    <div class="truncate text-[11px] text-zinc-500 dark:text-zinc-500">
                        {{ auth()->user()->store?->name ?? 'Semua Cabang' }}
                    </div>
                </div>
                <button
                    type="button"
                    x-data
                    x-on:click="$flux.appearance = $flux.appearance === 'dark' ? 'light' : 'dark'"
                    class="flex size-7 items-center justify-center rounded-md text-zinc-500 transition-colors hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                    aria-label="Ubah tema"
                >
                    <flux:icon.sun class="size-4 dark:hidden" />
                    <flux:icon.moon class="hidden size-4 dark:block" />
                </button>
            </div>

            <flux:dropdown position="bottom" align="start">
                <flux:sidebar.profile
                    :name="auth()->user()->name"
                    :initials="auth()->user()->initials()"
                    icon:trailing="chevrons-up-down"
                />

                <flux:menu>
                    <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                        <flux:avatar :name="auth()->user()->name" :initials="auth()->user()->initials()" />
                        <div class="grid flex-1 text-start text-sm leading-tight">
                            <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                            <flux:subheading class="truncate">{{ auth()->user()->email }}</flux:subheading>
                        </div>
                    </div>

                    <flux:menu.separator />

                    <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                        {{ __('Settings') }}
                    </flux:menu.item>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer">
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:text class="text-xs text-zinc-500 dark:text-zinc-400 mr-2">
                {{ auth()->user()->store?->name ?? '-' }}
            </flux:text>

            <button
                type="button"
                x-data
                x-on:click="$flux.appearance = $flux.appearance === 'dark' ? 'light' : 'dark'"
                class="mr-1 flex size-8 items-center justify-center rounded-md text-zinc-500 transition-colors hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                aria-label="Ubah tema"
            >
                <flux:icon.sun class="size-4 dark:hidden" />
                <flux:icon.moon class="hidden size-4 dark:block" />
            </button>

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                        <flux:avatar :name="auth()->user()->name" :initials="auth()->user()->initials()" />
                        <div class="grid flex-1 text-start text-sm leading-tight">
                            <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                            <flux:subheading class="truncate">{{ auth()->user()->email }}</flux:subheading>
                        </div>
                    </div>

                    <flux:menu.separator />

                    <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                        {{ __('Settings') }}
                    </flux:menu.item>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer">
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        <flux:main>
            {{ $slot }}
        </flux:main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
