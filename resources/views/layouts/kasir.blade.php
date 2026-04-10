<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:header container class="border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.toggle class="lg:hidden mr-2" icon="bars-2" inset="left" />

            <flux:brand name="Rafly Helm — Kasir" href="{{ route('kasir.pos') }}" wire:navigate>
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
            </flux:navbar>

            <flux:spacer />

            {{-- Tombol Kembali ke Dashboard (hanya untuk Admin) --}}
            @if(auth()->user()->hasRole(['admin', 'owner']))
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
                <flux:text class="max-lg:hidden text-sm text-zinc-500 dark:text-zinc-400">
                    {{ auth()->user()->store?->name ?? '-' }}
                </flux:text>
            </flux:navbar>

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
                    @if(auth()->user()->hasRole(['admin', 'owner']))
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
        <flux:sidebar collapsible="mobile" sticky class="lg:hidden border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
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
                @if(auth()->user()->hasRole(['admin', 'owner']))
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
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:text class="px-4 text-xs text-zinc-400">
                {{ auth()->user()->store?->name ?? '-' }}
            </flux:text>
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
