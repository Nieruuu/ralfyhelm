<?php

use App\Models\Setting;
use Flux\Flux;
use Livewire\Component;

new class extends Component {
    // Store settings
    public string $storeName = '';
    public string $storeAddress = '';
    public string $storePhone = '';
    public string $receiptFooter = '';

    // System Settings
    public bool $dummyMode = false;

    public function mount(): void
    {
        $this->loadSettings();
    }

    public function loadSettings(): void
    {
        $this->storeName = Setting::get('store_name', 'Rafly Helm');
        $this->storeAddress = Setting::get('store_address', '');
        $this->storePhone = Setting::get('store_phone', '');
        $this->receiptFooter = Setting::get('receipt_footer', 'Terima kasih telah berbelanja');
        $this->dummyMode = Setting::get('dummy_mode', 'false') === 'true';
    }

    public function save(): void
    {
        $validated = $this->validate([
            'storeName' => 'required|string|max:255',
            'storeAddress' => 'nullable|string|max:500',
            'storePhone' => 'nullable|string|max:20',
            'receiptFooter' => 'nullable|string|max:200',
            'dummyMode' => 'boolean',
        ]);

        Setting::set('store_name', $this->storeName);
        Setting::set('store_address', $this->storeAddress);
        Setting::set('store_phone', $this->storePhone);
        Setting::set('receipt_footer', $this->receiptFooter);
        Setting::set('dummy_mode', $this->dummyMode ? 'true' : 'false');

        Flux::toast(variant: 'success', text: 'Pengaturan berhasil disimpan.');
    }
}; ?>

<div class="max-w-2xl">
    <flux:card>
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Pengaturan Toko</flux:heading>
                <flux:subheading>Kelola informasi toko dan struk</flux:subheading>
            </div>

            <form wire:submit="save" class="space-y-4">
                {{-- Store Name --}}
                <flux:input
                    wire:model="storeName"
                    label="Nama Toko"
                    placeholder="Nama toko Anda"
                    required
                />

                {{-- Store Address --}}
                <flux:textarea
                    wire:model="storeAddress"
                    label="Alamat Toko"
                    placeholder="Alamat lengkap toko"
                    rows="3"
                />

                {{-- Store Phone --}}
                <flux:input
                    wire:model="storePhone"
                    label="Nomor Telepon"
                    placeholder="Contoh: 0812-3456-7890"
                />

                {{-- Receipt Footer --}}
                <flux:textarea
                    wire:model="receiptFooter"
                    label="Footer Struk"
                    placeholder="Teks yang muncul di bagian bawah struk"
                    rows="2"
                />
                <p class="text-xs text-zinc-500">Teks ini akan muncul di bagian bawah setiap struk penjualan.</p>

                {{-- Dummy Mode --}}
                <div class="pt-2 border-t dark:border-zinc-700">
                    <flux:switch wire:model="dummyMode" label="Mode Data Dummy" description="Aktifkan input tanggal transaksi di kasir untuk keperluan testing atau presentasi (memungkinkan tanggal mundur)." />
                </div>

                {{-- Preview --}}
                <div class="bg-zinc-50 dark:bg-zinc-800 p-4 rounded-lg border dark:border-zinc-700">
                    <flux:label>Preview Struk</flux:label>
                    <div class="mt-2 p-4 bg-white text-black font-mono text-xs border rounded" style="width: 280px;">
                        <div class="text-center font-bold text-sm">{{ $storeName ?: 'Nama Toko' }}</div>
                        @if ($storeAddress)
                            <div class="text-center">{{ $storeAddress }}</div>
                        @endif
                        @if ($storePhone)
                            <div class="text-center">Telp: {{ $storePhone }}</div>
                        @endif
                        <div class="border-t border-black my-2"></div>
                        <div class="text-center">...</div>
                        <div class="border-t border-black my-2"></div>
                        <div class="text-center">{{ $receiptFooter ?: 'Terima kasih telah berbelanja' }}</div>
                    </div>
                </div>

                <div class="flex justify-end pt-4 border-t dark:border-zinc-700">
                    <flux:button type="submit" variant="primary">
                        <flux:icon.check class="size-4 mr-2" />
                        Simpan Pengaturan
                    </flux:button>
                </div>
            </form>
        </div>
    </flux:card>
</div>
