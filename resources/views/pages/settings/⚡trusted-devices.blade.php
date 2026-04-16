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
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading class="sr-only">Perangkat Terpercaya</flux:heading>

    <x-pages::settings.layout
        heading="Perangkat Terpercaya"
        subheading="Device yang tidak perlu OTP saat login"
    >
        <div class="mt-6 space-y-6">
            @if ($devices->count() > 1)
                <div class="flex justify-end">
                    <flux:button
                        variant="danger"
                        wire:click="confirmRevokeAll"
                    >
                        Logout dari semua perangkat lain
                    </flux:button>
                </div>
            @endif

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Perangkat</flux:table.column>
                    <flux:table.column>IP Address</flux:table.column>
                    <flux:table.column>Terakhir Digunakan</flux:table.column>
                    <flux:table.column class="w-24">Aksi</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($devices as $device)
                        <flux:table.row :key="$device->id">
                            <flux:table.cell>
                                <div class="flex items-center gap-2">
                                    <span>{{ $device->user_agent ?? 'Unknown' }}</span>
                                    @if ($device->id === $currentDeviceId)
                                        <flux:badge size="sm" color="green">Perangkat ini</flux:badge>
                                    @endif
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $device->ip_address ?? '-' }}</flux:table.cell>
                            <flux:table.cell>
                                {{ $device->last_used_at?->diffForHumans() ?? '-' }}
                            </flux:table.cell>
                            <flux:table.cell>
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
                                    <span class="text-sm text-zinc-400">-</span>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="4" class="py-8 text-center">
                                Belum ada perangkat terpercaya.
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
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
