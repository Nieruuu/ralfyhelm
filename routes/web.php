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

// Authenticated routes
Route::middleware(['auth', 'verified'])->group(function () {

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
    });

    // Admin Routes (admin, owner only)
    Route::prefix('admin')->name('inventory.')->middleware(function ($request, $next) {
        if (!Auth::user()->hasAnyRole(['admin', 'owner'])) {
            return redirect()->route('kasir.pos')
                ->with('error', 'Anda tidak memiliki akses ke halaman admin.');
        }
        return $next($request);
    })->group(function () {
        Route::get('/', fn () => view('pages.inventory.dashboard'))->name('dashboard');
        Route::get('/produk', fn () => view('pages.inventory.produk'))->name('produk');
        Route::get('/kategori', fn () => view('pages.inventory.kategori'))->name('kategori');
        Route::get('/stok-masuk', fn () => view('pages.inventory.stok-masuk'))->name('stok-masuk');
        Route::get('/pergerakan-stok', fn () => view('pages.inventory.pergerakan-stok'))->name('pergerakan-stok');
        Route::get('/pengguna', fn () => view('pages.inventory.pengguna'))->name('pengguna');
        Route::get('/pengaturan', fn () => view('pages.inventory.pengaturan'))->name('pengaturan');
    });
});

require __DIR__.'/settings.php';
