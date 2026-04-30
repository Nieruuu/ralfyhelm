@props([
    'sidebar' => false,
])

@if ($sidebar)
    <flux:sidebar.brand name="Rafly Helm" {{ $attributes }}>
        <x-slot name="logo"
            class="flex aspect-square size-12 items-center justify-center rounded-md bg-transparent text-accent-foreground">
            <x-app-logo-icon class="size-9" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand name="Rafly Helm" {{ $attributes }}>
        <x-slot name="logo"
            class="flex aspect-square size-12 items-center justify-center rounded-md bg-transparent text-accent-foreground">
            <x-app-logo-icon class="size-9" />
        </x-slot>
    </flux:brand>
@endif
