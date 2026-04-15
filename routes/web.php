<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Single Domain Routing Configuration
|--------------------------------------------------------------------------
|
| Single domain approach: raflyhelm.rafuri.com
| - /login       → Login page
| - /pos         → POS/Kasir (kasir, admin, owner)
| - /admin       → Admin/Inventory (admin, owner only)
| - /dashboard   → Redirect based on role
|
| Works on both production and localhost!
|
*/

// ============================================================================
// PUBLIC ROUTES
// ============================================================================

// Root: Redirect to login
Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->route('dashboard');
    }
    return redirect()->route('login');
})->name('home');

// ============================================================================
// AUTHENTICATED ROUTES
// ============================================================================
Route::middleware(['auth', 'verified'])->group(function () {

    // Dashboard: Redirect based on role
    Route::get('/dashboard', function () {
        $user = Auth::user();

        if ($user->hasAnyRole(['admin', 'owner'])) {
            return redirect()->route('inventory.dashboard');
        }

        return redirect()->route('kasir.pos');
    })->name('dashboard');

    // ========================================================================
    // KASIR ROUTES (POS) - Accessible by: kasir, admin, owner
    // ========================================================================
    Route::prefix('pos')->name('kasir.')->group(function () {

        Route::get('/', function () {
            if (!Auth::user()->hasAnyRole(['kasir', 'admin', 'owner'])) {
                abort(403, 'Anda tidak memiliki akses ke halaman kasir.');
            }
            return view('pages.kasir.pos');
        })->name('pos');

        Route::get('/riwayat', function () {
            if (!Auth::user()->hasAnyRole(['kasir', 'admin', 'owner'])) {
                abort(403, 'Anda tidak memiliki akses ke halaman kasir.');
            }
            return view('pages.kasir.riwayat');
        })->name('riwayat');
    });

    // ========================================================================
    // ADMIN ROUTES (Inventory) - Accessible by: admin, owner only
    // ========================================================================
    Route::prefix('admin')->name('inventory.')->group(function () {

        // Middleware untuk cek role admin/owner
        Route::group(['middleware' => function ($request, $next) {
            if (!Auth::user()->hasAnyRole(['admin', 'owner'])) {
                // Kasir mencoba akses admin → redirect ke POS
                return redirect()->route('kasir.pos')
                    ->with('error', 'Anda tidak memiliki akses ke halaman admin.');
            }
            return $next($request);
        }], function () {

            Route::get('/', function () {
                return view('pages.inventory.dashboard');
            })->name('dashboard');

            Route::get('/produk', function () {
                return view('pages.inventory.produk');
            })->name('produk');

            Route::get('/kategori', function () {
                return view('pages.inventory.kategori');
            })->name('kategori');

            Route::get('/stok-masuk', function () {
                return view('pages.inventory.stok-masuk');
            })->name('stok-masuk');

            Route::get('/pergerakan-stok', function () {
                return view('pages.inventory.pergerakan-stok');
            })->name('pergerakan-stok');

            Route::get('/pengguna', function () {
                return view('pages.inventory.pengguna');
            })->name('pengguna');

            Route::get('/pengaturan', function () {
                return view('pages.inventory.pengaturan');
            })->name('pengaturan');
        });
    });

    // ========================================================================
    // LEGACY REDIRECTS (backward compatibility)
    // Redirect /kasir → /pos dan /inventory → /admin
    // ========================================================================
    Route::get('/kasir', function () {
        return redirect()->route('kasir.pos');
    });

    Route::get('/kasir/{path}', function ($path) {
        return redirect("/pos/{$path}");
    })->where('path', '.*');

    Route::get('/inventory', function () {
        return redirect()->route('inventory.dashboard');
    });

    Route::get('/inventory/{path}', function ($path) {
        return redirect("/admin/{$path}");
    })->where('path', '.*');
});

require __DIR__.'/settings.php';
