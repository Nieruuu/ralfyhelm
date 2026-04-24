<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Single domain: raflyhelm.rafuri.com
| - /       → Redirect to login or dashboard
| - /login  → Login page
| - /pos    → POS/Kasir (kasir, admin, owner)
| - /admin  → Admin panel (admin, owner only)
|
*/

// Redirect root to login or dashboard
Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->route('dashboard');
    }
    return redirect()->route('login');
})->name('home');

// Forced 2FA enrollment page (auth required, but NOT 2fa.enrolled — would loop)
Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/two-factor-required', 'pages::auth.two-factor-required')
        ->name('two-factor.required');
});

// Authenticated routes (semua wajib 2FA terpasang)
Route::middleware(['auth', 'verified', '2fa.enrolled'])->group(function () {

    // Dashboard redirect based on role
    Route::get('/dashboard', function () {
        $user = Auth::user();

        if ($user->hasAnyRole(['admin', 'owner'])) {
            return redirect()->route('inventory.dashboard');
        }

        return redirect()->route('kasir.pos');
    })->name('dashboard');

    // POS Routes (kasir, admin, owner)
    Route::prefix('pos')->name('kasir.')->group(function () {
        Route::get('/', function () {
            if (!Auth::user()->hasAnyRole(['kasir', 'admin', 'owner'])) {
                abort(403, 'Unauthorized');
            }
            return view('pages.kasir.pos');
        })->name('pos');

        Route::get('/riwayat', function () {
            if (!Auth::user()->hasAnyRole(['kasir', 'admin', 'owner'])) {
                abort(403, 'Unauthorized');
            }
            return view('pages.kasir.riwayat');
        })->name('riwayat');

        Route::get('/transfer-stok', function () {
            if (!Auth::user()->hasAnyRole(['kasir', 'admin', 'owner'])) {
                abort(403, 'Unauthorized');
            }
            return view('pages.kasir.transfer-stok');
        })->name('transfer-stok');
    });

    // Admin Routes (admin, owner only)
    $adminGate = function () {
        if (!Auth::user()->hasAnyRole(['admin', 'owner'])) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(
                redirect()->route('kasir.pos')
                    ->with('error', 'Anda tidak memiliki akses ke halaman admin.')
            );
        }
    };

    Route::prefix('admin')->name('inventory.')->group(function () use ($adminGate) {
        Route::get('/', function () use ($adminGate) { $adminGate(); return view('pages.inventory.dashboard'); })->name('dashboard');
        Route::get('/produk', function () use ($adminGate) { $adminGate(); return view('pages.inventory.produk'); })->name('produk');
        Route::get('/kategori', function () use ($adminGate) { $adminGate(); return view('pages.inventory.kategori'); })->name('kategori');
        Route::get('/stok-masuk', function () use ($adminGate) { $adminGate(); return view('pages.inventory.stok-masuk'); })->name('stok-masuk');
        Route::get('/stok-keluar', function () use ($adminGate) { $adminGate(); return view('pages.inventory.stok-keluar'); })->name('stok-keluar');
        Route::get('/pergerakan-stok', function () use ($adminGate) { $adminGate(); return view('pages.inventory.pergerakan-stok'); })->name('pergerakan-stok');
        Route::get('/transfer-stok', function () use ($adminGate) { $adminGate(); return view('pages.inventory.transfer-stok'); })->name('transfer-stok');
        Route::get('/pengguna', function () use ($adminGate) { $adminGate(); return view('pages.inventory.pengguna'); })->name('pengguna');
        Route::get('/pengaturan', function () use ($adminGate) { $adminGate(); return view('pages.inventory.pengaturan'); })->name('pengaturan');
    });
});

require __DIR__.'/settings.php';
