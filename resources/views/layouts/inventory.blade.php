<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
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
                    <flux:sidebar.item icon="arrows-right-left" :href="route('inventory.pergerakan-stok')" :current="request()->routeIs('inventory.pergerakan-stok')" wire:navigate>
                        Pergerakan Stok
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

            <!-- User info di sidebar desktop -->
            <flux:sidebar.nav>
                <flux:text class="px-2 text-xs text-zinc-400">
                    {{ auth()->user()->getRoleNames()->first() ?? '-' }} &middot; {{ auth()->user()->store?->name ?? '-' }}
                </flux:text>
            </flux:sidebar.nav>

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

            <flux:text class="text-xs text-zinc-400 mr-2">
                {{ auth()->user()->store?->name ?? '-' }}
            </flux:text>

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
