<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Secure Subdomain-Only Routing
|--------------------------------------------------------------------------
| 
| STRATEGI:
| - raflyhelm.rafuri.com       → Langsung ke login (tidak ada landing page)
| - kasir.ralflyhelm.rafuri.com → POS only (auth required)
| - inv.ralflyhelm.rafuri.com   → Inventory + POS (admin only)
|
| Tidak ada informasi publik, semua halaman memerlukan autentikasi.
|
*/

// ============================================================================
// ROOT DOMAIN: FORCE LOGIN (No Landing Page)
// ============================================================================
Route::get('/', function () {
    // Jika sudah login, redirect ke dashboard sesuai role
    if (Auth::check()) {
        $user = Auth::user();
        
        // Admin/Owner → inventory dashboard
        if ($user->hasRole(['admin', 'owner'])) {
            return redirect()->route('inventory.dashboard');
        }
        
        // Kasir → POS
        return redirect()->route('kasir.pos');
    }
    
    // Belum login → ke login page
    return redirect()->route('login');
})->name('home');

// ============================================================================
// AUTHENTICATED ROUTES
// ============================================================================
Route::middleware(['auth', 'verified'])->group(function () {
    
    // Dashboard redirect based on role
    Route::get('dashboard', function () {
        $user = Auth::user();
        
        if ($user->hasRole(['admin', 'owner'])) {
            return redirect()->route('inventory.dashboard');
        }
        
        return redirect()->route('kasir.pos');
    })->name('dashboard');
    
    // ------------------------------------------------------------------------
    // KASIR ROUTES (POS) - Kasir, Admin, Owner can access
    // ------------------------------------------------------------------------
    Route::prefix('kasir')->name('kasir.')->group(function () {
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
    
    // ------------------------------------------------------------------------
    // INVENTORY ROUTES (Admin & Owner only)
    // ------------------------------------------------------------------------
    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::get('/', function () {
            if (!Auth::user()->hasAnyRole(['admin', 'owner'])) {
                abort(403, 'Unauthorized');
            }
            return view('pages.inventory.dashboard');
        })->name('dashboard');
        
        Route::get('/produk', function () {
            if (!Auth::user()->hasAnyRole(['admin', 'owner'])) {
                abort(403, 'Unauthorized');
            }
            return view('pages.inventory.produk');
        })->name('produk');
        
        Route::get('/kategori', function () {
            if (!Auth::user()->hasAnyRole(['admin', 'owner'])) {
                abort(403, 'Unauthorized');
            }
            return view('pages.inventory.kategori');
        })->name('kategori');
        
        Route::get('/stok-masuk', function () {
            if (!Auth::user()->hasAnyRole(['admin', 'owner'])) {
                abort(403, 'Unauthorized');
            }
            return view('pages.inventory.stok-masuk');
        })->name('stok-masuk');
        
        Route::get('/pergerakan-stok', function () {
            if (!Auth::user()->hasAnyRole(['admin', 'owner'])) {
                abort(403, 'Unauthorized');
            }
            return view('pages.inventory.pergerakan-stok');
        })->name('pergerakan-stok');
        
        Route::get('/pengguna', function () {
            if (!Auth::user()->hasAnyRole(['admin', 'owner'])) {
                abort(403, 'Unauthorized');
            }
            return view('pages.inventory.pengguna');
        })->name('pengguna');
        
        Route::get('/pengaturan', function () {
            if (!Auth::user()->hasAnyRole(['admin', 'owner'])) {
                abort(403, 'Unauthorized');
            }
            return view('pages.inventory.pengaturan');
        })->name('pengaturan');
    });
});

// ============================================================================
// SUBDOMAIN ROUTES (Production - Uncomment saat deploy)
// ============================================================================
/*
|--------------------------------------------------------------------------
| KASIR SUBDOMAIN: kasir.ralflyhelm.rafuri.com
|--------------------------------------------------------------------------
*/
// Route::domain('kasir.ralflyhelm.rafuri.com')->group(function () {
//     
//     // Root kasir domain
//     Route::get('/', function () {
//         if (Auth::check()) {
//             return view('pages.kasir.pos');
//         }
//         return redirect()->away('https://ralflyhelm.rafuri.com/login');
//     });
//     
//     // Authenticated kasir routes
//     Route::middleware(['auth', 'verified'])->group(function () {
//         Route::view('/pos', 'pages.kasir.pos')->name('kasir.sub.pos');
//         Route::view('/riwayat', 'pages.kasir.riwayat')->name('kasir.sub.riwayat');
//     });
// });

/*
|--------------------------------------------------------------------------
| INVENTORY SUBDOMAIN: inv.ralflyhelm.rafuri.com
|--------------------------------------------------------------------------
*/
// Route::domain('inv.ralflyhelm.rafuri.com')->group(function () {
//     
//     // Root inventory domain
//     Route::get('/', function () {
//         if (Auth::check()) {
//             $user = Auth::user();
//             if ($user->hasRole(['admin', 'owner'])) {
//                 return view('pages.inventory.dashboard');
//             }
//             // Kasir tidak boleh akses inv domain
//             return redirect()->away('https://kasir.ralflyhelm.rafuri.com/')
//                 ->with('error', 'Anda tidak memiliki akses ke halaman ini.');
//         }
//         return redirect()->away('https://ralflyhelm.rafuri.com/login');
//     });
//     
//     // Admin/Owner only routes
//     Route::middleware(['auth', 'verified'])->group(function () {
//         Route::view('/dashboard', 'pages.inventory.dashboard')->name('inv.sub.dashboard');
//         Route::view('/produk', 'pages.inventory.produk')->name('inv.sub.produk');
//         Route::view('/kategori', 'pages.inventory.kategori')->name('inv.sub.kategori');
//         Route::view('/stok-masuk', 'pages.inventory.stok-masuk')->name('inv.sub.stok-masuk');
//         Route::view('/pergerakan-stok', 'pages.inventory.pergerakan-stok')->name('inv.sub.pergerakan-stok');
//         Route::view('/pengguna', 'pages.inventory.pengguna')->name('inv.sub.pengguna');
//         Route::view('/pengaturan', 'pages.inventory.pengaturan')->name('inv.sub.pengaturan');
//         
//         // Kasir shortcut (admin bisa akses POS dari inv domain)
//         Route::view('/kasir', 'pages.kasir.pos')->name('inv.sub.kasir');
//         Route::view('/kasir/riwayat', 'pages.kasir.riwayat')->name('inv.sub.kasir.riwayat');
//     });
// });

/*
|--------------------------------------------------------------------------
| FALLBACK: Block Direct Access ke raflyhelm.rafuri.com/kasir atau /inventory
|--------------------------------------------------------------------------
| Jika ingin paksa user HARUS pakai subdomain, uncomment ini:
*/
// Route::middleware(['auth', 'verified'])->group(function () {
//     Route::get('kasir', function () {
//         return redirect()->away('https://kasir.ralflyhelm.rafuri.com/');
//     });
//     Route::get('inventory', function () {
//         return redirect()->away('https://inv.ralflyhelm.rafuri.com/');
//     });
// });

require __DIR__.'/settings.php';
