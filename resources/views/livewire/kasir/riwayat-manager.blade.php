<?php

use App\Models\Store;
use App\Models\Transaction;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public string $search = '';
    public ?string $filterDateFrom = null;
    public ?string $filterDateTo = null;
    public ?string $filterPaymentMethod = null;

    // Selected transaction for receipt
    public ?int $selectedTransactionId = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedFilterDateTo(): void
    {
        $this->resetPage();
    }

    public function updatedFilterPaymentMethod(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->filterDateFrom = null;
        $this->filterDateTo = null;
        $this->filterPaymentMethod = null;
        $this->resetPage();
    }

    #[Computed]
    public function transactions()
    {
        $query = Transaction::query()
            ->with(['store', 'user', 'items.product'])
            ->when($this->search, fn ($q) => $q->where(function ($query) {
                $query->where('invoice_number', 'like', "%{$this->search}%")
                    ->orWhereHas('items.product', function ($pq) {
                        $pq->where('name', 'like', "%{$this->search}%");
                    });
            }))
            ->when($this->filterDateFrom, fn ($q) => $q->whereDate('created_at', '>=', $this->filterDateFrom))
            ->when($this->filterDateTo, fn ($q) => $q->whereDate('created_at', '<=', $this->filterDateTo))
            ->when($this->filterPaymentMethod, fn ($q) => $q->where('payment_method', $this->filterPaymentMethod));

        // Authorization: Kasir hanya lihat transaksi sendiri, Admin lihat semua
        if (auth()->user()->hasRole('kasir')) {
            $query->where('user_id', auth()->id());
        }

        return $query->orderBy('created_at', 'desc')->paginate(20);
    }

    #[Computed]
    public function selectedTransaction()
    {
        if (!$this->selectedTransactionId) return null;

        $transaction = Transaction::with(['store', 'user', 'items.product'])
            ->find($this->selectedTransactionId);

        // Authorization check
        if ($transaction && auth()->user()->hasRole('kasir') && $transaction->user_id !== auth()->id()) {
            return null;
        }

        return $transaction;
    }

    #[Computed]
    public function storeSettings()
    {
        return [
            'name' => \App\Models\Setting::get('store_name', 'Rafly Helm'),
            'address' => \App\Models\Setting::get('store_address', ''),
            'phone' => \App\Models\Setting::get('store_phone', ''),
        ];
    }

    public function showReceipt(int $transactionId): void
    {
        $transaction = Transaction::find($transactionId);

        // Authorization: kasir hanya bisa lihat transaksi sendiri
        if (auth()->user()->hasRole('kasir') && $transaction->user_id !== auth()->id()) {
            Flux::toast(variant: 'danger', text: 'Anda tidak memiliki akses ke transaksi ini!');
            return;
        }

        $this->selectedTransactionId = $transactionId;
        $this->dispatch('modal-show', name: 'receipt-modal');
    }

    public function printReceipt(): void
    {
        $this->dispatch('print-receipt');
    }

    public function getPaymentMethodLabel(string $method): string
    {
        return match ($method) {
            'cash' => 'Tunai',
            'transfer' => 'Transfer',
            'qris' => 'QRIS',
            default => $method,
        };
    }

    public function getPaymentMethodIcon(string $method): string
    {
        return match ($method) {
            'cash' => 'banknotes',
            'transfer' => 'building-library',
            'qris' => 'qr-code',
            default => 'credit-card',
        };
    }
}; ?>

<div>
    {{-- Filters --}}
    <flux:card class="mb-6">
        <div class="flex flex-col sm:flex-row gap-4">
            {{-- Search --}}
            <div class="flex-1">
                <flux:input wire:model.live.debounce.300ms="search" placeholder="Cari invoice/produk...">
                    <x-slot name="leading">
                        <flux:icon.magnifying-glass class="size-4 text-zinc-400" />
                    </x-slot>
                </flux:input>
            </div>

            {{-- Filter Date From --}}
            <div class="w-full sm:w-40">
                <flux:input wire:model.live="filterDateFrom" type="date" placeholder="Dari" />
            </div>

            {{-- Filter Date To --}}
            <div class="w-full sm:w-40">
                <flux:input wire:model.live="filterDateTo" type="date" placeholder="Sampai" />
            </div>

            {{-- Filter Payment Method --}}
            <div class="w-full sm:w-40">
                <flux:select wire:model.live="filterPaymentMethod">
                    <option value="">Semua Metode</option>
                    <option value="cash">Tunai</option>
                    <option value="transfer">Transfer</option>
                    <option value="qris">QRIS</option>
                </flux:select>
            </div>

            {{-- Clear Filters --}}
            <div>
                <flux:button type="button" variant="ghost" size="sm" wire:click="clearFilters">
                    <flux:icon.x-mark class="size-4" />
                </flux:button>
            </div>
        </div>
    </flux:card>

    {{-- Table --}}
    <flux:table>
        <flux:table.columns>
            <flux:table.column>Invoice</flux:table.column>
            <flux:table.column>Tanggal</flux:table.column>
            <flux:table.column>Cabang</flux:table.column>
            <flux:table.column>Metode</flux:table.column>
            <flux:table.column>Total</flux:table.column>
            <flux:table.column>Kasir</flux:table.column>
            <flux:table.column class="w-24">Aksi</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->transactions as $transaction)
                <flux:table.row :key="$transaction->id">
                    {{-- Invoice --}}
                    <flux:table.cell>
                        <code class="text-xs bg-zinc-100 dark:bg-zinc-800 px-2 py-1 rounded">{{ $transaction->invoice_number }}</code>
                    </flux:table.cell>

                    {{-- Tanggal --}}
                    <flux:table.cell>
                        <div class="text-sm">{{ $transaction->created_at->format('d M Y') }}</div>
                        <div class="text-xs text-zinc-500">{{ $transaction->created_at->format('H:i') }}</div>
                    </flux:table.cell>

                    {{-- Cabang --}}
                    <flux:table.cell>{{ $transaction->store->name }}</flux:table.cell>

                    {{-- Metode --}}
                    <flux:table.cell>
                        <div class="flex items-center gap-2">
                            <flux:icon :name="$this->getPaymentMethodIcon($transaction->payment_method)" class="size-4" />
                            <span>{{ $this->getPaymentMethodLabel($transaction->payment_method) }}</span>
                        </div>
                    </flux:table.cell>

                    {{-- Total --}}
                    <flux:table.cell>
                        <span class="font-medium">Rp {{ number_format($transaction->grand_total, 0, ',', '.') }}</span>
                    </flux:table.cell>

                    {{-- Kasir --}}
                    <flux:table.cell>{{ $transaction->user->name }}</flux:table.cell>

                    {{-- Aksi --}}
                    <flux:table.cell>
                        <flux:button
                            variant="ghost"
                            size="sm"
                            x-on:click="$dispatch('modal-show', { name: 'receipt-modal' }); $wire.showReceipt({{ $transaction->id }})"
                        >
                            <flux:icon.printer class="size-4" />
                        </flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7" class="text-center text-zinc-500 py-8">
                        @if ($search || $filterDateFrom || $filterDateTo || $filterPaymentMethod)
                            Tidak ada transaksi yang cocok dengan filter
                        @else
                            Belum ada transaksi. Silakan buat transaksi di menu POS.
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <div class="mt-4">
        {{ $this->transactions->links() }}
    </div>

    {{-- Receipt Modal --}}
    @if ($this->selectedTransaction)
        <flux:modal name="receipt-modal" class="max-w-sm w-[calc(100%-2rem)] mx-4">
            <div id="receipt-content" class="bg-white text-black p-6 font-mono text-sm">
                {{-- Header Toko --}}
                <div class="text-center mb-4">
                    <h2 class="font-bold text-lg">{{ $this->storeSettings['name'] }}</h2>
                    @if ($this->storeSettings['address'])
                        <p class="text-xs">{{ $this->storeSettings['address'] }}</p>
                    @endif
                    @if ($this->storeSettings['phone'])
                        <p class="text-xs">Telp: {{ $this->storeSettings['phone'] }}</p>
                    @endif
                </div>

                <div class="border-t border-b border-black py-2 mb-4">
                    <div class="flex justify-between">
                        <span>No. Invoice:</span>
                        <span>{{ $this->selectedTransaction->invoice_number }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Tanggal:</span>
                        <span>{{ $this->selectedTransaction->created_at->format('d/m/Y H:i') }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Kasir:</span>
                        <span>{{ $this->selectedTransaction->user->name }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Cabang:</span>
                        <span>{{ $this->selectedTransaction->store->name }}</span>
                    </div>
                </div>

                {{-- Items --}}
                <div class="mb-4">
                    @foreach ($this->selectedTransaction->items as $item)
                        <div class="mb-2">
                            <div class="font-medium">{{ $item->product->name }}</div>
                            <div class="flex justify-between text-xs">
                                <span>{{ $item->quantity }} x Rp {{ number_format($item->unit_price, 0, ',', '.') }}</span>
                                <span>Rp {{ number_format($item->unit_price * $item->quantity, 0, ',', '.') }}</span>
                            </div>
                            @if ($item->discount_amount > 0)
                                <div class="flex justify-between text-xs text-red-600">
                                    <span>Diskon:</span>
                                    <span>-Rp {{ number_format($item->discount_amount * $item->quantity, 0, ',', '.') }}</span>
                                </div>
                            @endif
                            @if ($item->service_fee > 0)
                                <div class="flex justify-between text-xs">
                                    <span>Biaya Jasa:</span>
                                    <span>Rp {{ number_format($item->service_fee * $item->quantity, 0, ',', '.') }}</span>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                {{-- Summary --}}
                <div class="border-t border-black pt-2 mb-4">
                    <div class="flex justify-between">
                        <span>Subtotal:</span>
                        <span>Rp {{ number_format($this->selectedTransaction->subtotal, 0, ',', '.') }}</span>
                    </div>
                    @if ($this->selectedTransaction->discount_total > 0)
                        <div class="flex justify-between">
                            <span>Total Diskon:</span>
                            <span>-Rp {{ number_format($this->selectedTransaction->discount_total, 0, ',', '.') }}</span>
                        </div>
                    @endif
                    @if ($this->selectedTransaction->service_fee_total > 0)
                        <div class="flex justify-between">
                            <span>Total Biaya Jasa:</span>
                            <span>Rp {{ number_format($this->selectedTransaction->service_fee_total, 0, ',', '.') }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between font-bold text-base border-t border-black pt-1 mt-1">
                        <span>TOTAL:</span>
                        <span>Rp {{ number_format($this->selectedTransaction->grand_total, 0, ',', '.') }}</span>
                    </div>
                </div>

                {{-- Payment Info --}}
                <div class="mb-4">
                    <div class="flex justify-between">
                        <span>Metode:</span>
                        <span>{{ $this->getPaymentMethodLabel($this->selectedTransaction->payment_method) }}</span>
                    </div>
                    @if ($this->selectedTransaction->payment_method === 'cash')
                        <div class="flex justify-between">
                            <span>Bayar:</span>
                            <span>Rp {{ number_format($this->selectedTransaction->paid_amount, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span>Kembalian:</span>
                            <span>Rp {{ number_format($this->selectedTransaction->change_amount, 0, ',', '.') }}</span>
                        </div>
                    @endif
                </div>

                {{-- Footer --}}
                <div class="text-center border-t border-black pt-4">
                    <p class="text-xs">Terima kasih telah berbelanja</p>
                    <p class="text-xs">Barang yang sudah dibeli tidak dapat ditukar/dikembalikan</p>
                </div>
            </div>

            {{-- Print Button --}}
            <div class="flex justify-end gap-2 mt-4 pt-4 border-t dark:border-zinc-700">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">Tutup</flux:button>
                </flux:modal.close>
                <flux:button type="button" variant="primary" x-on:click="window.print()">
                    <div class="flex items-center gap-2">
                        <flux:icon.printer class="size-4" />
                        <span>Print Struk</span>
                    </div>
                </flux:button>
            </div>
        </flux:modal>
    @endif

    {{-- Print Styles --}}
    <style>
        @media print {
            body * {
                visibility: hidden;
            }
            #receipt-content,
            #receipt-content * {
                visibility: visible;
            }
            #receipt-content {
                position: absolute;
                left: 50%;
                top: 0;
                transform: translateX(-50%);
                width: 80mm;
                padding: 0;
            }
            /* Hide modal backdrop */
            [data-flux-modal] > *:not(dialog),
            dialog::backdrop {
                display: none !important;
            }
            dialog {
                position: static !important;
                padding: 0 !important;
                box-shadow: none !important;
            }
        }
    </style>
</div>
