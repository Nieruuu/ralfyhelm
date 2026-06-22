<?php

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Single domain: raflyhelm.rafuri.com
| - /          -> Redirect to login or dashboard
| - /login     -> Login page
| - /pos       -> POS/Kasir (kasir, owner)
| - /inventory -> Inventory panel (owner only)
|
*/

Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/two-factor-required', 'pages::auth.two-factor-required')
        ->name('two-factor.required');
});

Route::middleware(['auth', 'verified', '2fa.enrolled'])->group(function () {
    Route::get('/dashboard', function () {
        $user = Auth::user();

        if ($user->hasRole('owner')) {
            return redirect()->route('inventory.dashboard');
        }

        return redirect()->route('kasir.pos');
    })->name('dashboard');

    Route::prefix('pos')->name('kasir.')->group(function () {
        Route::get('/', function () {
            if (! Auth::user()->hasAnyRole(['kasir', 'owner'])) {
                abort(403, 'Unauthorized');
            }

            return view('pages.kasir.pos');
        })->name('pos');

        Route::get('/riwayat', function () {
            if (! Auth::user()->hasAnyRole(['kasir', 'owner'])) {
                abort(403, 'Unauthorized');
            }

            return view('pages.kasir.riwayat');
        })->name('riwayat');
    });

    $ownerGate = function () {
        if (! Auth::user()->hasRole('owner')) {
            throw new HttpResponseException(
                redirect()->route('kasir.pos')
                    ->with('error', 'Anda tidak memiliki akses ke halaman inventory.')
            );
        }
    };

    Route::prefix('inventory')->name('inventory.')->group(function () use ($ownerGate) {
        Route::get('/', function () use ($ownerGate) { $ownerGate(); return view('pages.inventory.dashboard'); })->name('dashboard');
        Route::get('/produk', function () use ($ownerGate) { $ownerGate(); return view('pages.inventory.produk'); })->name('produk');
        Route::get('/kategori', function () use ($ownerGate) { $ownerGate(); return view('pages.inventory.kategori'); })->name('kategori');
        Route::get('/stok-masuk', function () use ($ownerGate) { $ownerGate(); return view('pages.inventory.stok-masuk'); })->name('stok-masuk');
        Route::get('/stok-keluar', function () use ($ownerGate) { $ownerGate(); return view('pages.inventory.stok-keluar'); })->name('stok-keluar');
        Route::get('/pergerakan-stok', function () use ($ownerGate) { $ownerGate(); return view('pages.inventory.pergerakan-stok'); })->name('pergerakan-stok');
        Route::get('/pengguna', function () use ($ownerGate) { $ownerGate(); return view('pages.inventory.pengguna'); })->name('pengguna');
        Route::get('/riwayat-laba', function () use ($ownerGate) { $ownerGate(); return view('pages.inventory.riwayat-laba'); })->name('riwayat-laba');
        Route::get('/pengaturan', function () use ($ownerGate) { $ownerGate(); return view('pages.inventory.pengaturan'); })->name('pengaturan');
    });
});

require __DIR__ . '/settings.php';
