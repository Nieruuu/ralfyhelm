<?php

use App\Services\TrustedDeviceService;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Perangkat Terpercaya')] class extends Component {
    public \Illuminate\Database\Eloquent\Collection $devices;

    public ?int $currentDeviceId = null;

    public ?int $confirmRevokeId = null;

    public function mount(TrustedDeviceService $service): void
    {
        $this->refreshDevices($service);
    }

    private function refreshDevices(TrustedDeviceService $service): void
    {
        $this->devices = Auth::user()->trustedDevices()->orderByDesc('last_used_at')->get();
        $this->currentDeviceId = $service->currentDeviceId();
    }

    public function confirmRevoke(int $id): void
    {
        $this->confirmRevokeId = $id;
        $this->dispatch('modal-show', name: 'confirm-revoke');
    }

    public function revoke(TrustedDeviceService $service): void
    {
        if ($this->confirmRevokeId === null) {
            return;
        }

        $service->revoke($this->confirmRevokeId, Auth::user());

        $this->confirmRevokeId = null;
        $this->dispatch('modal-close', name: 'confirm-revoke');
        $this->refreshDevices($service);

        Flux::toast(variant: 'success', text: 'Perangkat berhasil dicabut.');
    }

    public function confirmRevokeAll(): void
    {
        $this->dispatch('modal-show', name: 'confirm-revoke-all');
    }

    public function revokeAll(TrustedDeviceService $service): void
    {
        $service->revokeAllExceptCurrent(Auth::user());

        $this->dispatch('modal-close', name: 'confirm-revoke-all');
        $this->refreshDevices($service);

        Flux::toast(variant: 'success', text: 'Semua perangkat lain berhasil dicabut.');
    }

    public function parseUserAgent(string $ua): string
    {
        $browser = 'Browser';
        $os = '';

        if (str_contains($ua, 'Edg/') || str_contains($ua, 'Edge/')) {
            $browser = 'Edge';
        } elseif (str_contains($ua, 'Chrome/')) {
            $browser = 'Chrome';
        } elseif (str_contains($ua, 'Firefox/')) {
            $browser = 'Firefox';
        } elseif (str_contains($ua, 'Safari/') && str_contains($ua, 'Version/')) {
            $browser = 'Safari';
        }

        if (str_contains($ua, 'iPhone')) {
            $os = 'iPhone';
        } elseif (str_contains($ua, 'iPad')) {
            $os = 'iPad';
        } elseif (str_contains($ua, 'Android')) {
            $os = 'Android';
        } elseif (str_contains($ua, 'Windows')) {
            $os = 'Windows';
        } elseif (str_contains($ua, 'Macintosh')) {
            $os = 'macOS';
        } elseif (str_contains($ua, 'Linux')) {
            $os = 'Linux';
        }

        return $os ? "{$browser} · {$os}" : $browser;
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading class="sr-only">Perangkat Terpercaya</flux:heading>

    <x-pages::settings.layout
        heading="Perangkat Terpercaya"
        subheading="Device yang tidak perlu OTP saat login"
        :wide="true"
    >
        <div class="mt-6 space-y-4">
            @if ($devices->count() > 1)
                <div class="flex justify-end">
                    <flux:button variant="danger" wire:click="confirmRevokeAll">
                        Logout dari semua perangkat lain
                    </flux:button>
                </div>
            @endif

            @if ($devices->isEmpty())
                <div class="rounded-xl border border-zinc-200 bg-white py-12 text-center dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:icon.device-phone-mobile class="mx-auto mb-3 size-10 text-zinc-300 dark:text-zinc-600" />
                    <p class="text-sm font-medium text-zinc-500">Belum ada perangkat terpercaya.</p>
                </div>
            @else
                {{-- Desktop Table --}}
                <div class="hidden overflow-hidden rounded-xl border border-zinc-200 sm:block dark:border-zinc-700">
                    <table class="w-full text-sm">
                        <thead class="border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800/60">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-zinc-500">Perangkat</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-zinc-500">IP Address</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-zinc-500">Terakhir Digunakan</th>
                                <th class="w-28 px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-zinc-500">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 bg-white dark:divide-zinc-800 dark:bg-zinc-900">
                            @foreach ($devices as $device)
                                <tr class="transition-colors hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-2">
                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-center gap-2">
                                                    <span class="text-sm font-medium text-zinc-900 dark:text-zinc-100 whitespace-nowrap">
                                                        {{ $this->parseUserAgent($device->user_agent ?? '') }}
                                                    </span>
                                                    @if ($device->id === $currentDeviceId)
                                                        <flux:badge size="sm" color="green">Perangkat ini</flux:badge>
                                                    @endif
                                                </div>
                                                <p class="mt-0.5 max-w-sm truncate font-mono text-[11px] text-zinc-400">
                                                    {{ $device->user_agent ?? 'Unknown' }}
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 font-mono text-xs text-zinc-600 dark:text-zinc-400">
                                        {{ $device->ip_address ?? '-' }}
                                    </td>
                                    <td class="px-4 py-3 text-xs text-zinc-500">
                                        {{ $device->last_used_at?->diffForHumans() ?? '-' }}
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        @if ($device->id !== $currentDeviceId)
                                            <flux:button
                                                variant="ghost"
                                                size="sm"
                                                class="text-red-500 hover:text-red-700"
                                                x-on:click="$dispatch('modal-show', { name: 'confirm-revoke' }); $wire.confirmRevoke({{ $device->id }})"
                                            >
                                                Cabut
                                            </flux:button>
                                        @else
                                            <span class="text-sm text-zinc-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile Cards --}}
                <div class="space-y-3 sm:hidden">
                    @foreach ($devices as $device)
                        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900
                            {{ $device->id === $currentDeviceId ? 'ring-1 ring-blue-200 dark:ring-blue-500/30' : '' }}">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                                        {{ $this->parseUserAgent($device->user_agent ?? '') }}
                                    </p>
                                    <p class="mt-0.5 truncate font-mono text-[11px] text-zinc-400">
                                        {{ $device->user_agent ?? 'Unknown' }}
                                    </p>
                                </div>
                                @if ($device->id === $currentDeviceId)
                                    <flux:badge size="sm" color="green" class="shrink-0">Perangkat ini</flux:badge>
                                @endif
                            </div>

                            <div class="mt-3 space-y-1.5 text-xs text-zinc-500">
                                <div class="flex items-center gap-1.5">
                                    <flux:icon.globe-alt class="size-3.5 shrink-0 text-zinc-400" />
                                    <span class="font-mono">{{ $device->ip_address ?? '-' }}</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <flux:icon.clock class="size-3.5 shrink-0 text-zinc-400" />
                                    <span>{{ $device->last_used_at?->diffForHumans() ?? '-' }}</span>
                                </div>
                            </div>

                            @if ($device->id !== $currentDeviceId)
                                <div class="mt-3 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                                    <flux:button
                                        variant="ghost"
                                        size="sm"
                                        class="text-red-500 hover:text-red-700"
                                        x-on:click="$dispatch('modal-show', { name: 'confirm-revoke' }); $wire.confirmRevoke({{ $device->id }})"
                                    >
                                        <flux:icon.x-circle class="size-4" />
                                        Cabut Kepercayaan
                                    </flux:button>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </x-pages::settings.layout>

    {{-- Confirm revoke single --}}
    <flux:modal name="confirm-revoke" class="max-w-sm">
        <div class="space-y-4">
            <flux:heading size="lg">Cabut Kepercayaan?</flux:heading>
            <flux:text>
                Perangkat ini akan kembali diminta OTP saat login berikutnya.
            </flux:text>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">Batal</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="revoke">Cabut</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Confirm revoke all --}}
    <flux:modal name="confirm-revoke-all" class="max-w-sm">
        <div class="space-y-4">
            <flux:heading size="lg">Logout Semua Perangkat Lain?</flux:heading>
            <flux:text>
                Semua sesi aktif di perangkat lain akan dihapus dan mereka harus login ulang dengan OTP.
            </flux:text>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">Batal</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="revokeAll">Logout semua</flux:button>
            </div>
        </div>
    </flux:modal>
</section>
