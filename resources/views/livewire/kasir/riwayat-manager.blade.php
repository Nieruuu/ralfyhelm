<?php

use App\Models\Store;
use App\Models\Transaction;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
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

    // Void transaction
    public ?int $voidTransactionId = null;
    public string $voidReason = '';

    // Delete transaction
    public ?int $deleteTransactionId = null;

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

    public function confirmVoid(int $transactionId): void
    {
        $transaction = Transaction::find($transactionId);

        if (!$transaction) {
            Flux::toast(variant: 'danger', text: 'Transaksi tidak ditemukan.');
            return;
        }

        if ($transaction->isVoided()) {
            Flux::toast(variant: 'warning', text: 'Transaksi ini sudah dibatalkan sebelumnya.');
            return;
        }

        // Only owner can void
        if (!auth()->user()->hasRole('owner')) {
            Flux::toast(variant: 'danger', text: 'Hanya owner yang dapat membatalkan transaksi.');
            return;
        }

        $this->voidTransactionId = $transactionId;
        $this->voidReason = '';
        $this->dispatch('modal-show', name: 'void-modal');
    }

    public function voidTransaction(): void
    {
        if (!$this->voidTransactionId) {
            return;
        }

        $this->validate([
            'voidReason' => 'required|string|min:5|max:500',
        ], [
            'voidReason.required' => 'Alasan pembatalan wajib diisi.',
            'voidReason.min' => 'Alasan minimal 5 karakter.',
        ]);

        $transaction = Transaction::with('items.product')->find($this->voidTransactionId);

        if (!$transaction || $transaction->isVoided()) {
            Flux::toast(variant: 'danger', text: 'Transaksi tidak valid atau sudah dibatalkan.');
            $this->dispatch('modal-close', name: 'void-modal');
            return;
        }

        DB::transaction(function () use ($transaction) {
            // 1. Update transaction status
            $transaction->update([
                'status' => 'voided',
                'void_reason' => $this->voidReason,
                'voided_by' => auth()->id(),
                'voided_at' => now(),
            ]);

            // 2. Restore stock for each item
            foreach ($transaction->items as $item) {
                if ($item->product_id && $item->product) {
                    $product = \App\Models\Product::find($item->product_id);
                    if ($product) {
                        $product->stock_quantity += $item->quantity;
                        $product->save();
                    }

                    // 3. Record stock movement
                    \App\Models\StockMovement::create([
                        'product_id' => $item->product_id,
                        'store_id' => $transaction->store_id,
                        'user_id' => auth()->id(),
                        'type' => 'adjustment',
                        'quantity' => $item->quantity,
                        'reference' => $transaction->invoice_number,
                        'note' => 'Pembatalan transaksi: ' . $this->voidReason,
                    ]);
                }
            }
        });

        Flux::toast(variant: 'success', text: 'Transaksi berhasil dibatalkan. Stok telah dikembalikan.');
        $this->voidTransactionId = null;
        $this->voidReason = '';
        $this->dispatch('modal-close', name: 'void-modal');
        unset($this->transactions);
    }

    public function confirmDelete(int $transactionId): void
    {
        $transaction = Transaction::find($transactionId);

        if (!$transaction) {
            Flux::toast(variant: 'danger', text: 'Transaksi tidak ditemukan.');
            return;
        }

        if (!$transaction->isVoided()) {
            Flux::toast(variant: 'danger', text: 'Hanya transaksi BATAL yang dapat dihapus permanen.');
            return;
        }

        if (!auth()->user()->hasRole('owner')) {
            Flux::toast(variant: 'danger', text: 'Hanya owner yang dapat menghapus transaksi permanen.');
            return;
        }

        $this->deleteTransactionId = $transactionId;
        $this->dispatch('modal-show', name: 'delete-modal');
    }

    public function deleteTransaction(): void
    {
        if (!$this->deleteTransactionId) {
            return;
        }

        $transaction = Transaction::find($this->deleteTransactionId);

        if (!$transaction || !$transaction->isVoided()) {
            Flux::toast(variant: 'danger', text: 'Transaksi tidak valid atau belum dibatalkan.');
            $this->dispatch('modal-close', name: 'delete-modal');
            return;
        }

        DB::transaction(function () use ($transaction) {
            // Hapus stock movements
            \App\Models\StockMovement::where('reference', $transaction->invoice_number)->delete();

            // Hapus items
            \App\Models\TransactionItem::where('transaction_id', $transaction->id)->delete();

            // Hapus transaksi
            $transaction->delete();
        });

        Flux::toast(variant: 'success', text: 'Transaksi berhasil dihapus permanen.');
        $this->deleteTransactionId = null;
        $this->dispatch('modal-close', name: 'delete-modal');
        unset($this->transactions);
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

        // Authorization: kasir hanya lihat transaksi sendiri, owner lihat semua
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
            'qris' => 'QRIS',
            'edc'  => 'Kartu',
            default => $method,
        };
    }

    public function getPaymentMethodIcon(string $method): string
    {
        return match ($method) {
            'cash' => 'banknotes',
            'qris' => 'qr-code',
            'edc'  => 'credit-card',
            default => 'credit-card',
        };
    }

    public function getStatusStyles(string $status): string
    {
        return match ($status) {
            'voided' => 'bg-rose-50 text-rose-700 ring-rose-200 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-500/30',
            default  => 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30',
        };
    }

    public function getStatusLabel(string $status): string
    {
        return match ($status) {
            'voided' => 'BATAL',
            default  => 'SUKSES',
        };
    }
}; ?>

<div>
    {{-- Filters --}}
    <div class="rh-card rh-animate-in mb-6 p-4">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
            {{-- Search --}}
            <div class="flex-1">
                <flux:input wire:model.live.debounce.300ms="search" placeholder="Cari invoice atau nama produk...">
                    <x-slot name="leading">
                        <flux:icon.magnifying-glass class="size-4 text-zinc-400" />
                    </x-slot>
                </flux:input>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row lg:items-center">
                <div class="relative w-full sm:w-44">
                    <flux:input
                        type="text"
                        icon="calendar-days"
                        placeholder="Dari tanggal"
                        value="{{ $filterDateFrom ? date('d/m/Y', strtotime($filterDateFrom)) : '' }}"
                        readonly
                        tabindex="-1"
                        aria-hidden="true"
                    />
                    <input
                        type="date"
                        wire:model.live="filterDateFrom"
                        aria-label="Dari tanggal"
                        class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                        style="z-index:10"
                        x-on:click="$el.showPicker()"
                    />
                </div>
                <div class="relative w-full sm:w-44">
                    <flux:input
                        type="text"
                        icon="calendar-days"
                        placeholder="Sampai tanggal"
                        value="{{ $filterDateTo ? date('d/m/Y', strtotime($filterDateTo)) : '' }}"
                        readonly
                        tabindex="-1"
                        aria-hidden="true"
                    />
                    <input
                        type="date"
                        wire:model.live="filterDateTo"
                        aria-label="Sampai tanggal"
                        class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                        style="z-index:10"
                        x-on:click="$el.showPicker()"
                    />
                </div>
                <div class="w-full sm:w-44">
                    <flux:select wire:model.live="filterPaymentMethod">
                        <option value="">Semua Metode</option>
                        <option value="cash">Tunai</option>
                        <option value="qris">QRIS</option>
                        <option value="edc">Kartu</option>
                    </flux:select>
                </div>

                @if ($search || $filterDateFrom || $filterDateTo || $filterPaymentMethod)
                    <button
                        type="button"
                        wire:click="clearFilters"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs font-medium text-zinc-600 transition-colors hover:border-rose-200 hover:bg-rose-50 hover:text-rose-600 dark:border-zinc-700 dark:bg-zinc-900/60 dark:text-zinc-400 dark:hover:border-rose-500/30 dark:hover:bg-rose-500/10 dark:hover:text-rose-400"
                    >
                        <flux:icon.x-mark class="size-3.5" />
                        Reset
                    </button>
                @endif
            </div>
        </div>
    </div>

    {{-- Desktop Table --}}
    <div class="rh-card rh-animate-in hidden overflow-hidden lg:block" style="animation-delay:60ms">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 bg-zinc-50/60 text-left text-[11px] font-semibold uppercase tracking-wider text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900/40 dark:text-zinc-400">
                        <th class="px-5 py-3">Invoice</th>
                        <th class="px-5 py-3">Tanggal</th>
                        <th class="px-5 py-3">Cabang</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3">Metode</th>
                        <th class="px-5 py-3 text-right">Total</th>
                        <th class="px-5 py-3">Kasir</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @forelse ($this->transactions as $transaction)
                        @php
                            $methodStyles = match ($transaction->payment_method) {
                                'cash'  => 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30',
                                'qris'  => 'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-500/10 dark:text-violet-300 dark:ring-violet-500/30',
                                'edc'   => 'bg-blue-50 text-blue-700 ring-blue-200 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/30',
                                default => 'bg-zinc-100 text-zinc-700 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:ring-zinc-700',
                            };
                            $statusStyles = $this->getStatusStyles($transaction->status);
                        @endphp
                        <tr class="group transition-colors hover:bg-brand-50/40 dark:hover:bg-brand-500/5" wire:key="tx-{{ $transaction->id }}">
                            <td class="px-5 py-3">
                                <code class="rounded-md bg-zinc-100 px-2 py-1 font-mono text-[11px] font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $transaction->invoice_number }}</code>
                            </td>
                            <td class="px-5 py-3">
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $transaction->created_at->format('d M Y') }}</div>
                                <div class="text-xs text-zinc-500">{{ $transaction->created_at->format('H:i') }} · {{ $transaction->created_at->diffForHumans() }}</div>
                            </td>
                            <td class="px-5 py-3 text-zinc-700 dark:text-zinc-300">{{ $transaction->store->name }}</td>
                            <td class="px-5 py-3">
                                <span class="rh-chip {{ $statusStyles }}">
                                    {{ $this->getStatusLabel($transaction->status) }}
                                </span>
                            </td>
                            <td class="px-5 py-3">
                                <span class="rh-chip {{ $methodStyles }}">
                                    <flux:icon :name="$this->getPaymentMethodIcon($transaction->payment_method)" class="size-3.5" />
                                    {{ $this->getPaymentMethodLabel($transaction->payment_method) }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-right">
                                <span class="font-semibold tabular-nums {{ $transaction->isVoided() ? 'text-rose-600 line-through decoration-2 dark:text-rose-400' : 'text-zinc-900 dark:text-zinc-100' }}">Rp {{ number_format($transaction->grand_total, 0, ',', '.') }}</span>
                            </td>
                            <td class="px-5 py-3 text-zinc-700 dark:text-zinc-300">{{ $transaction->user->name }}</td>
                            <td class="px-5 py-3 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button
                                        type="button"
                                        x-on:click="$dispatch('modal-show', { name: 'receipt-modal' }); $wire.showReceipt({{ $transaction->id }})"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-700 transition-all hover:border-brand-300 hover:bg-brand-50 hover:text-brand-700 dark:border-zinc-700 dark:bg-zinc-900/60 dark:text-zinc-300 dark:hover:border-brand-500/40 dark:hover:bg-brand-500/10 dark:hover:text-brand-300"
                                    >
                                        <flux:icon.printer class="size-3.5" />
                                        Struk
                                    </button>
                                    @if (!$transaction->isVoided() && auth()->user()->hasRole('owner'))
                                        <button
                                            type="button"
                                            x-on:click="$wire.confirmVoid({{ $transaction->id }})"
                                            class="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-white px-2.5 py-1.5 text-xs font-medium text-rose-600 transition-all hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700 dark:border-rose-500/30 dark:bg-zinc-900/60 dark:text-rose-400 dark:hover:bg-rose-500/10"
                                        >
                                            <flux:icon.trash class="size-3.5" />
                                            Batal
                                        </button>
                                    @endif
                                    @if ($transaction->isVoided() && auth()->user()->hasRole('owner'))
                                        <button
                                            type="button"
                                            x-on:click="$wire.confirmDelete({{ $transaction->id }})"
                                            class="inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-white px-2.5 py-1.5 text-xs font-medium text-red-600 transition-all hover:border-red-300 hover:bg-red-50 hover:text-red-700 dark:border-red-500/30 dark:bg-zinc-900/60 dark:text-red-400 dark:hover:bg-red-500/10"
                                        >
                                            <flux:icon.trash class="size-3.5" />
                                            Hapus
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-16 text-center">
                                <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-zinc-100 text-zinc-400 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-500 dark:ring-zinc-700">
                                    <flux:icon.inbox class="size-6" />
                                </div>
                                <p class="mt-3 text-sm font-medium text-zinc-700 dark:text-zinc-300">
                                    @if ($search || $filterDateFrom || $filterDateTo || $filterPaymentMethod)
                                        Tidak ada transaksi yang cocok
                                    @else
                                        Belum ada transaksi
                                    @endif
                                </p>
                                <p class="mt-1 text-xs text-zinc-500">
                                    @if ($search || $filterDateFrom || $filterDateTo || $filterPaymentMethod)
                                        Coba ubah atau reset filter di atas
                                    @else
                                        Buka menu POS untuk membuat transaksi pertama
                                    @endif
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Mobile Cards --}}
    <div class="space-y-3 lg:hidden">
        @forelse ($this->transactions as $transaction)
            @php
                $methodStyles = match ($transaction->payment_method) {
                    'cash'     => 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30',
                    'transfer' => 'bg-brand-50 text-brand-700 ring-brand-200 dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/30',
                    'qris'     => 'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-500/10 dark:text-violet-300 dark:ring-violet-500/30',
                    default    => 'bg-zinc-100 text-zinc-700 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:ring-zinc-700',
                };
                $statusStyles = $this->getStatusStyles($transaction->status);
            @endphp
            <div class="rh-card rh-animate-in p-4 {{ $transaction->isVoided() ? 'opacity-75' : '' }}" wire:key="m-tx-{{ $transaction->id }}">
                <div class="mb-3 flex items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <code class="rounded-md bg-zinc-100 px-2 py-0.5 font-mono text-[11px] font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $transaction->invoice_number }}</code>
                            <span class="rh-chip {{ $statusStyles }}">
                                {{ $this->getStatusLabel($transaction->status) }}
                            </span>
                        </div>
                        <div class="mt-1.5 text-xs text-zinc-500">
                            {{ $transaction->created_at->format('d M Y · H:i') }}
                        </div>
                    </div>
                    <span class="rh-chip shrink-0 {{ $methodStyles }}">
                        <flux:icon :name="$this->getPaymentMethodIcon($transaction->payment_method)" class="size-3.5" />
                        {{ $this->getPaymentMethodLabel($transaction->payment_method) }}
                    </span>
                </div>
                <div class="flex items-end justify-between gap-3 border-t border-dashed border-zinc-200 pt-3 dark:border-zinc-700">
                    <div class="min-w-0 text-xs text-zinc-500">
                        <div class="truncate">{{ $transaction->store->name }}</div>
                        <div class="mt-0.5 truncate">Kasir: {{ $transaction->user->name }}</div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="text-base font-semibold tabular-nums {{ $transaction->isVoided() ? 'text-rose-600 line-through decoration-2 dark:text-rose-400' : 'text-zinc-900 dark:text-zinc-100' }}">
                            Rp {{ number_format($transaction->grand_total, 0, ',', '.') }}
                        </span>
                        <button
                            type="button"
                            x-on:click="$dispatch('modal-show', { name: 'receipt-modal' }); $wire.showReceipt({{ $transaction->id }})"
                            class="inline-flex size-9 items-center justify-center rounded-lg bg-brand-600 text-white shadow-sm shadow-brand-600/20 transition-all hover:bg-brand-700 active:scale-95 dark:bg-brand-500 dark:shadow-brand-500/20 dark:hover:bg-brand-400"
                            aria-label="Cetak struk"
                        >
                            <flux:icon.printer class="size-4" />
                        </button>
                        @if (!$transaction->isVoided() && auth()->user()->hasRole('owner'))
                            <button
                                type="button"
                                x-on:click="$wire.confirmVoid({{ $transaction->id }})"
                                class="inline-flex size-9 items-center justify-center rounded-lg border border-rose-200 bg-white text-rose-600 transition-all hover:bg-rose-50 dark:border-rose-500/30 dark:bg-zinc-900 dark:text-rose-400"
                                aria-label="Batalkan transaksi"
                            >
                                <flux:icon.trash class="size-4" />
                            </button>
                        @endif
                        @if ($transaction->isVoided() && auth()->user()->hasRole('owner'))
                            <button
                                type="button"
                                x-on:click="$wire.confirmDelete({{ $transaction->id }})"
                                class="inline-flex size-9 items-center justify-center rounded-lg border border-red-200 bg-white text-red-600 transition-all hover:bg-red-50 dark:border-red-500/30 dark:bg-zinc-900 dark:text-red-400"
                                aria-label="Hapus permanen transaksi"
                            >
                                <flux:icon.trash class="size-4" />
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="rh-card flex flex-col items-center justify-center px-6 py-14 text-center">
                <div class="flex size-14 items-center justify-center rounded-full bg-zinc-100 text-zinc-400 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-500 dark:ring-zinc-700">
                    <flux:icon.inbox class="size-6" />
                </div>
                <p class="mt-3 text-sm font-medium text-zinc-700 dark:text-zinc-300">
                    @if ($search || $filterDateFrom || $filterDateTo || $filterPaymentMethod)
                        Tidak ada transaksi cocok
                    @else
                        Belum ada transaksi
                    @endif
                </p>
            </div>
        @endforelse
    </div>

    <div class="mt-4">
        {{ $this->transactions->links() }}
    </div>

    {{-- Receipt Modal --}}
    @if ($this->selectedTransaction)
        <flux:modal name="receipt-modal" class="max-w-sm w-[calc(100%-2rem)] mx-4">
            <div class="mb-3 flex items-center gap-2">
                <div class="flex size-9 items-center justify-center rounded-lg bg-brand-50 text-brand-600 ring-1 ring-inset ring-brand-100 dark:bg-brand-500/10 dark:text-brand-300 dark:ring-brand-500/20">
                    <flux:icon.receipt-refund class="size-4" />
                </div>
                <div>
                    <div class="text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">Preview Struk</div>
                    <div class="text-[11px] text-zinc-500">Tampilan thermal printer 80mm</div>
                </div>
            </div>
            <div id="receipt-content" class="bg-white text-black p-6 font-mono text-sm rounded-lg ring-1 ring-zinc-200 shadow-inner">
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
                        @php $isService = is_null($item->product_id); @endphp
                        <div class="mb-2">
                            @if ($isService)
                                {{-- Service Item --}}
                                <div class="font-medium">{{ $item->service_note ?? 'Jasa' }}</div>
                                <div class="flex justify-between text-xs">
                                    <span>Jasa Pemasangan</span>
                                    <span>Rp {{ number_format($item->service_fee * $item->quantity, 0, ',', '.') }}</span>
                                </div>
                            @else
                                {{-- Product Item --}}
                                <div class="font-medium">{{ $item->product->name ?? 'Produk' }}</div>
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

                @if ($this->selectedTransaction->isVoided())
                    {{-- Void Stamp --}}
                    <div class="text-center border-2 border-rose-600 border-dashed py-3 mb-4">
                        <p class="text-lg font-bold text-rose-600 tracking-widest">BATAL / VOID</p>
                        <p class="text-xs text-rose-600 mt-1">{{ $this->selectedTransaction->voided_at->format('d/m/Y H:i') }}</p>
                        <p class="text-xs text-rose-600">Oleh: {{ $this->selectedTransaction->voidedBy->name ?? '-' }}</p>
                        <p class="text-xs text-rose-600 mt-1">{{ $this->selectedTransaction->void_reason }}</p>
                    </div>
                @endif

                {{-- Footer --}}
                <div class="text-center border-t border-black pt-4">
                    @if ($this->selectedTransaction->isVoided())
                        <p class="text-xs">Transaksi ini telah dibatalkan</p>
                        <p class="text-xs">Stok telah dikembalikan ke inventory</p>
                    @else
                        <p class="text-xs">Terima kasih telah berbelanja</p>
                        <p class="text-xs">Barang yang sudah dibeli tidak dapat ditukar/dikembalikan</p>
                    @endif
                </div>
            </div>

            {{-- Actions --}}
            <div class="mt-4 flex justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">Tutup</flux:button>
                </flux:modal.close>
                <button
                    type="button"
                    x-on:click="window.raflyPrintReceipt()"
                    class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm shadow-brand-600/20 transition-all hover:bg-brand-700 hover:shadow-md hover:shadow-brand-600/30 active:scale-[0.98] dark:bg-brand-500 dark:shadow-brand-500/20 dark:hover:bg-brand-400"
                >
                    <flux:icon.printer class="size-4" />
                    Cetak Struk
                </button>
            </div>
        </flux:modal>
    @endif

    {{-- Print via hidden iframe (bypass modal/dialog rendering quirks) --}}
    @script
    <script>
        window.raflyPrintReceipt = function () {
            const content = document.getElementById('receipt-content');
            if (!content) {
                console.error('[raflyPrintReceipt] #receipt-content not found in DOM');
                alert('Struk belum siap. Silakan tutup dan buka kembali preview.');
                return;
            }

            // Fresh iframe setiap call untuk hindari state lama
            const existing = document.getElementById('rafly-print-frame');
            if (existing) existing.remove();

            const iframe = document.createElement('iframe');
            iframe.id = 'rafly-print-frame';
            iframe.setAttribute('aria-hidden', 'true');
            iframe.style.cssText = 'position:fixed;right:-9999px;bottom:-9999px;width:320px;height:600px;border:0;';

            // Attach onload SEBELUM set srcdoc supaya event pasti tertangkap
            iframe.onload = function () {
                setTimeout(function () {
                    try {
                        iframe.contentWindow.focus();
                        iframe.contentWindow.print();
                    } catch (e) {
                        console.error('[raflyPrintReceipt] Print failed:', e);
                        alert('Gagal membuka dialog print: ' + e.message);
                    }
                }, 150);
            };

            const styleTags = Array.from(
                document.querySelectorAll('link[rel="stylesheet"], style')
            ).map(function (el) { return el.outerHTML; }).join('');

            const html =
                '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Struk</title>' +
                styleTags +
                '<style>' +
                '@page { margin: 0; size: 80mm auto; }' +
                'html, body { margin: 0; padding: 0; background: #fff !important; color: #000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }' +
                'body { padding: 4mm; font-family: "Courier New", ui-monospace, monospace; font-size: 11px; line-height: 1.4; width: 80mm; }' +
                '#receipt-content { padding: 0 !important; background: #fff !important; color: #000 !important; box-shadow: none !important; border: none !important; max-width: none !important; width: 100% !important; display: block !important; }' +
                '#receipt-content * { color: #000 !important; visibility: visible !important; }' +
                '</style></head><body>' +
                content.outerHTML +
                '</body></html>';

            iframe.srcdoc = html;
            document.body.appendChild(iframe);
        };
    </script>
    @endscript

    {{-- Void Confirmation Modal --}}
    <flux:modal name="void-modal" class="max-w-md w-[calc(100%-2rem)] mx-4">
        <div class="mb-4 flex items-center gap-2">
            <div class="flex size-9 items-center justify-center rounded-lg bg-rose-50 text-rose-600 ring-1 ring-inset ring-rose-100 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-500/20">
                <flux:icon.trash class="size-4" />
            </div>
            <div>
                <div class="text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">Batalkan Transaksi</div>
                <div class="text-[11px] text-zinc-500">Tindakan ini tidak dapat diurungkan</div>
            </div>
        </div>

        <div class="space-y-4">
            <div class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/20">
                <div class="flex items-start gap-2">
                    <flux:icon.exclamation-triangle class="size-4 shrink-0 mt-0.5" />
                    <div>
                        <p class="font-medium">Perhatian</p>
                        <p class="mt-0.5 text-xs">Stok produk akan dikembalikan ke inventory. Pastikan alasan pembatalan tercatat dengan jelas.</p>
                    </div>
                </div>
            </div>

            <flux:textarea
                wire:model="voidReason"
                label="Alasan Pembatalan"
                placeholder="Contoh: Salah input produk, customer batal, dll..."
                rows="3"
                required
            />
            @error('voidReason')
                <p class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
            @enderror
        </div>

        <div class="mt-5 flex justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
            <flux:modal.close>
                <flux:button variant="ghost" type="button">Batal</flux:button>
            </flux:modal.close>
            <flux:button
                variant="danger"
                type="button"
                wire:click="voidTransaction"
            >
                <div class="flex items-center gap-2">
                    <flux:icon.trash class="size-4" />
                    <span>Konfirmasi Batalkan</span>
                </div>
            </flux:button>
        </div>
    </flux:modal>

    {{-- Delete Confirmation Modal --}}
    <flux:modal name="delete-modal" class="max-w-md w-[calc(100%-2rem)] mx-4">
        <div class="mb-4 flex items-center gap-2">
            <div class="flex size-9 items-center justify-center rounded-lg bg-red-50 text-red-600 ring-1 ring-inset ring-red-100 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/20">
                <flux:icon.trash class="size-4" />
            </div>
            <div>
                <div class="text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">Hapus Permanen Transaksi</div>
                <div class="text-[11px] text-zinc-500">Tindakan ini tidak dapat diurungkan</div>
            </div>
        </div>

        <div class="space-y-4">
            <div class="rounded-lg bg-red-50 p-3 text-sm text-red-800 ring-1 ring-red-200 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/20">
                <div class="flex items-start gap-2">
                    <flux:icon.exclamation-triangle class="size-4 shrink-0 mt-0.5" />
                    <div>
                        <p class="font-medium">Perhatian</p>
                        <p class="mt-0.5 text-xs">Anda akan menghapus transaksi ini beserta catatan riwayat stok perubahannya secara permanen dari database. Gunakan hanya jika Anda ingin membersihkan data dummy.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-5 flex justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
            <flux:modal.close>
                <flux:button variant="ghost" type="button">Batal</flux:button>
            </flux:modal.close>
            <flux:button
                variant="danger"
                type="button"
                wire:click="deleteTransaction"
            >
                <div class="flex items-center gap-2">
                    <flux:icon.trash class="size-4" />
                    <span>Ya, Hapus Permanen</span>
                </div>
            </flux:button>
        </div>
    </flux:modal>
</div>
