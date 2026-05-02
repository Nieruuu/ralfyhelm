<?php

use Flux\Flux;
use App\Services\TrustedDeviceService;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

new #[Layout('layouts.auth.simple')] #[Title('Aktifkan 2FA')] class extends Component {
    #[Locked]
    public string $qrCodeSvg = '';

    #[Locked]
    public string $manualSetupKey = '';

    #[Locked]
    public array $recoveryCodes = [];

    public int $step = 1;

    #[Validate('required|string|size:6|regex:/^[0-9]+$/', onUpdate: false)]
    public string $code = '';

    public bool $trustDevice = true;

    public function mount(EnableTwoFactorAuthentication $enableTwoFactorAuthentication): void
    {
        $user = auth()->user();

        if (!is_null($user->two_factor_confirmed_at)) {
            redirect()->route('dashboard');
            return;
        }

        if (is_null($user->two_factor_secret)) {
            $enableTwoFactorAuthentication($user);
        }

        $this->loadSetupData();
    }

    private function loadSetupData(): void
    {
        $user = auth()->user()?->fresh();

        try {
            if (!$user || !$user->two_factor_secret) {
                throw new \Exception('Two-factor setup secret is not available.');
            }

            $this->qrCodeSvg = $user->twoFactorQrCodeSvg();
            $this->manualSetupKey = decrypt($user->two_factor_secret);
        } catch (\Exception) {
            $this->addError('setupData', 'Gagal memuat data setup. Silakan refresh halaman.');
        }
    }

    public function goToVerify(): void
    {
        $this->step = 2;
        $this->resetErrorBag();
    }

    public function backToQr(): void
    {
        $this->step = 1;
        $this->code = '';
        $this->resetErrorBag();
    }

    public function confirm(
        ConfirmTwoFactorAuthentication $confirmTwoFactorAuthentication,
        TrustedDeviceService $trustedDeviceService,
    ): void
    {
        $this->validate();

        try {
            $confirmTwoFactorAuthentication(auth()->user(), $this->code);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->addError('code', 'Kode tidak valid. Coba lagi.');
            return;
        }

        $user = auth()->user()->fresh();

        if ($this->trustDevice && ! $trustedDeviceService->validateCookie($user, request())) {
            $trustedDeviceService->issue($user, request());
        }

        if ($user->two_factor_recovery_codes) {
            $this->recoveryCodes = json_decode(decrypt($user->two_factor_recovery_codes), true);
        }

        $this->step = 3;
        Flux::toast(variant: 'success', text: '2FA berhasil diaktifkan.');
    }

    public function finish()
    {
        return redirect()->route('dashboard');
    }
}; ?>

<div class="flex flex-col gap-6">
    <div class="text-center space-y-2">
        <flux:heading size="xl">Aktifkan 2FA Wajib</flux:heading>
        <flux:subheading>
            Untuk keamanan akun, Anda harus mengaktifkan two-factor authentication sebelum melanjutkan.
        </flux:subheading>
    </div>

    {{-- Step indicator --}}
    <div class="flex items-center justify-center gap-2 text-xs">
        @foreach (['QR Code', 'Verifikasi', 'Recovery Codes'] as $i => $label)
            @php $idx = $i + 1; @endphp
            <div class="flex items-center gap-2">
                <div class="flex size-6 items-center justify-center rounded-full text-[11px] font-semibold
                    {{ $step >= $idx ? 'bg-amber-500 text-white' : 'bg-zinc-200 text-zinc-500 dark:bg-zinc-700' }}">
                    {{ $idx }}
                </div>
                <span class="{{ $step === $idx ? 'font-medium text-zinc-900 dark:text-zinc-100' : 'text-zinc-500' }}">
                    {{ $label }}
                </span>
            </div>
            @if (!$loop->last)
                <div class="h-px w-6 bg-zinc-300 dark:bg-zinc-600"></div>
            @endif
        @endforeach
    </div>

    {{-- Step 1: QR Code --}}
    @if ($step === 1)
        <div class="space-y-5">
            <flux:callout icon="information-circle">
                Scan QR code di bawah dengan aplikasi authenticator (Google Authenticator, Authy, 1Password, atau Microsoft Authenticator).
            </flux:callout>

            @error('setupData')
                <flux:callout variant="danger" icon="x-circle" heading="{{ $message }}"/>
            @enderror

            <div class="flex justify-center">
                <div class="relative w-64 overflow-hidden border rounded-lg border-zinc-200 dark:border-zinc-700 aspect-square">
                    @empty($qrCodeSvg)
                        <div class="absolute inset-0 flex items-center justify-center bg-white dark:bg-zinc-800 animate-pulse">
                            <flux:icon.loading/>
                        </div>
                    @else
                        <div class="flex items-center justify-center h-full p-4 bg-white">
                            {!! $qrCodeSvg !!}
                        </div>
                    @endempty
                </div>
            </div>

            @if ($manualSetupKey)
                <div class="space-y-2">
                    <flux:text variant="subtle" class="text-center text-xs">
                        Atau masukkan kunci ini secara manual:
                    </flux:text>
                    <div class="font-mono text-xs text-center break-all rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 dark:border-zinc-700 dark:bg-zinc-800">
                        {{ $manualSetupKey }}
                    </div>
                </div>
            @endif

            <flux:button variant="primary" class="w-full" wire:click="goToVerify" :disabled="empty($qrCodeSvg)">
                Sudah Discan, Lanjut Verifikasi
            </flux:button>
        </div>
    @endif

    {{-- Step 2: Verify code --}}
    @if ($step === 2)
        <div class="space-y-5">
            <flux:callout icon="key">
                Masukkan kode 6 digit yang muncul di aplikasi authenticator Anda.
            </flux:callout>

            <form wire:submit="confirm" class="space-y-5">
                <div class="flex justify-center">
                    <flux:otp
                        wire:model="code"
                        length="6"
                        name="code"
                        label="OTP Code"
                        label:sr-only
                        class="mx-auto"
                    />
                </div>

                @error('code')
                    <flux:text color="red" class="text-center">{{ $message }}</flux:text>
                @enderror

                <label class="flex items-start justify-center gap-2 cursor-pointer">
                    <input
                        type="checkbox"
                        wire:model="trustDevice"
                        class="mt-0.5 rounded border-zinc-300 text-indigo-600 shadow-sm focus:ring-indigo-500 dark:border-zinc-600 dark:bg-zinc-800"
                    />
                    <span class="text-sm text-zinc-600 dark:text-zinc-400">
                        Percayai perangkat ini (tidak perlu OTP lagi di device ini)
                    </span>
                </label>

                <div class="flex items-center gap-3">
                    <flux:button type="button" variant="outline" class="flex-1" wire:click="backToQr">
                        Kembali
                    </flux:button>
                    <flux:button type="submit" variant="primary" class="flex-1" x-bind:disabled="$wire.code.length < 6">
                        Verifikasi
                    </flux:button>
                </div>
            </form>
        </div>
    @endif

    {{-- Step 3: Recovery codes --}}
    @if ($step === 3)
        <div class="space-y-5">
            <flux:callout variant="warning" icon="exclamation-triangle" heading="Simpan kode recovery ini!">
                Tulis di tempat aman atau simpan di password manager. Kode ini hanya ditampilkan SEKALI.
                Jika Anda kehilangan akses ke authenticator app, gunakan kode ini untuk login.
            </flux:callout>

            <div class="grid grid-cols-2 gap-2 p-4 font-mono text-sm rounded-lg bg-zinc-100 dark:bg-zinc-800">
                @foreach ($recoveryCodes as $rc)
                    <div class="select-all rounded bg-white px-2 py-1.5 text-center text-xs dark:bg-zinc-900">
                        {{ $rc }}
                    </div>
                @endforeach
            </div>

            <flux:button variant="primary" class="w-full" wire:click="finish">
                Saya Sudah Mencatat, Lanjutkan
            </flux:button>
        </div>
    @endif

    <form method="POST" action="{{ route('logout') }}" class="text-center">
        @csrf
        <button type="submit" class="text-xs text-zinc-500 underline hover:text-zinc-700 dark:hover:text-zinc-300">
            Logout
        </button>
    </form>
</div>
