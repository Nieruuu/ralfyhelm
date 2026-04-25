<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100 antialiased">
        <flux:header container class="sticky top-0 z-30 border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.toggle class="lg:hidden mr-2" icon="bars-2" inset="left" />

            {{-- Quick nav mobile: toggle cepat Transaksi / Riwayat (hanya tampil di < lg) --}}
            <div class="lg:hidden mr-2 flex items-center gap-0.5 rounded-lg bg-zinc-100 p-0.5 dark:bg-zinc-800">
                <a href="{{ route('kasir.pos') }}" wire:navigate
                   aria-label="Transaksi"
                   @class([
                       'flex size-8 items-center justify-center rounded-md transition-colors',
                       'bg-white text-blue-600 shadow-sm dark:bg-zinc-900 dark:text-blue-400' => request()->routeIs('kasir.pos'),
                       'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100' => ! request()->routeIs('kasir.pos'),
                   ])>
                    <flux:icon.shopping-cart class="size-4" />
                </a>
                <a href="{{ route('kasir.riwayat') }}" wire:navigate
                   aria-label="Riwayat"
                   @class([
                       'flex size-8 items-center justify-center rounded-md transition-colors',
                       'bg-white text-blue-600 shadow-sm dark:bg-zinc-900 dark:text-blue-400' => request()->routeIs('kasir.riwayat'),
                       'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100' => ! request()->routeIs('kasir.riwayat'),
                   ])>
                    <flux:icon.clock class="size-4" />
                </a>
                <a href="{{ route('kasir.transfer-stok') }}" wire:navigate
                   aria-label="Transfer Stok"
                   @class([
                       'flex size-8 items-center justify-center rounded-md transition-colors',
                       'bg-white text-blue-600 shadow-sm dark:bg-zinc-900 dark:text-blue-400' => request()->routeIs('kasir.transfer-stok'),
                       'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100' => ! request()->routeIs('kasir.transfer-stok'),
                   ])>
                    <flux:icon.arrow-right-circle class="size-4" />
                </a>
            </div>

            <flux:brand name="Rafly Helm — Kasir" href="{{ route('kasir.pos') }}" wire:navigate class="max-lg:[&>div:last-child]:hidden">
                <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-accent-content text-accent-foreground">
                    <x-app-logo-icon class="size-5 fill-current text-white dark:text-black" />
                </x-slot>
            </flux:brand>

            <flux:navbar class="-mb-px max-lg:hidden">
                <flux:navbar.item icon="shopping-cart" :href="route('kasir.pos')" :current="request()->routeIs('kasir.pos')" wire:navigate>
                    Transaksi
                </flux:navbar.item>
                <flux:navbar.item icon="clock" :href="route('kasir.riwayat')" :current="request()->routeIs('kasir.riwayat')" wire:navigate>
                    Riwayat
                </flux:navbar.item>
                <flux:navbar.item icon="arrow-right-circle" :href="route('kasir.transfer-stok')" :current="request()->routeIs('kasir.transfer-stok')" wire:navigate>
                    Transfer Stok
                </flux:navbar.item>
            </flux:navbar>

            <flux:spacer />

            {{-- Tombol Kembali ke Dashboard (hanya untuk Admin) --}}
            @if(in_array(auth()->user()->getRoleNames()->first(), ['admin', 'owner']))
                <flux:navbar class="me-1.5 space-x-0.5 rtl:space-x-reverse py-0! max-lg:hidden">
                    <flux:button 
                        variant="ghost" 
                        size="sm" 
                        :href="route('inventory.dashboard')" 
                        wire:navigate
                        class="flex items-center gap-2"
                    >
                        <flux:icon.arrow-left class="size-4" />
                        <span>Ke Dashboard</span>
                    </flux:button>
                </flux:navbar>
            @endif

            <flux:navbar class="me-1.5 space-x-0.5 rtl:space-x-reverse py-0!">
                <span class="max-lg:hidden hidden sm:inline-flex items-center gap-1.5 rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-medium text-zinc-700 ring-1 ring-inset ring-zinc-200 dark:bg-zinc-800/60 dark:text-zinc-300 dark:ring-zinc-700">
                    <flux:icon.building-storefront class="size-3.5" />
                    {{ auth()->user()->store?->name ?? '-' }}
                </span>
            </flux:navbar>

            {{-- Theme toggle --}}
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

            <!-- Desktop User Menu -->
            <flux:dropdown position="bottom" align="end">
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

                    {{-- Menu Dashboard (hanya untuk Admin) --}}
                    @if(in_array(auth()->user()->getRoleNames()->first(), ['admin', 'owner']))
                        <flux:menu.item :href="route('inventory.dashboard')" icon="home" wire:navigate>
                            Dashboard Inventory
                        </flux:menu.item>
                    @endif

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

        <!-- Mobile Menu -->
        <flux:sidebar collapsible="mobile" sticky class="lg:hidden border-e border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <flux:sidebar.brand name="Rafly Helm — Kasir" href="{{ route('kasir.pos') }}" wire:navigate>
                    <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-accent-content text-accent-foreground">
                        <x-app-logo-icon class="size-5 fill-current text-white dark:text-black" />
                    </x-slot>
                </flux:sidebar.brand>
                <flux:sidebar.collapse class="in-data-flux-sidebar-on-desktop:not-in-data-flux-sidebar-collapsed-desktop:-mr-2" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                {{-- Menu Dashboard (hanya untuk Admin) --}}
                @if(in_array(auth()->user()->getRoleNames()->first(), ['admin', 'owner']))
                    <flux:sidebar.group heading="Admin">
                        <flux:sidebar.item icon="arrow-left" :href="route('inventory.dashboard')" wire:navigate>
                            Kembali ke Dashboard
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif

                <flux:sidebar.group heading="Menu Kasir">
                    <flux:sidebar.item icon="shopping-cart" :href="route('kasir.pos')" :current="request()->routeIs('kasir.pos')" wire:navigate>
                        Transaksi
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="clock" :href="route('kasir.riwayat')" :current="request()->routeIs('kasir.riwayat')" wire:navigate>
                        Riwayat
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="arrow-right-circle" :href="route('kasir.transfer-stok')" :current="request()->routeIs('kasir.transfer-stok')" wire:navigate>
                        Transfer Stok
                    </flux:sidebar.item>
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />

            <div class="mx-3 mb-3 rounded-xl border border-zinc-200/80 bg-white/60 p-3 dark:border-zinc-800 dark:bg-zinc-900/40">
                <div class="flex items-center gap-2 text-xs font-medium text-zinc-700 dark:text-zinc-300">
                    <flux:icon.building-storefront class="size-4 text-blue-600 dark:text-blue-400" />
                    <span class="truncate">{{ auth()->user()->store?->name ?? '-' }}</span>
                </div>
                <div class="mt-0.5 text-[11px] text-zinc-500">{{ ucfirst(auth()->user()->getRoleNames()->first() ?? '-') }} · {{ auth()->user()->name }}</div>
            </div>
        </flux:sidebar>

        <flux:main container>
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
