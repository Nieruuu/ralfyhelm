<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function () {
        if (Auth::user()->isAdmin()) {
            return redirect()->route('inventory.dashboard');
        }
        return redirect()->route('kasir.pos');
    })->name('dashboard');
});

// Kasir routes — auth only
Route::middleware(['auth', 'verified'])->prefix('kasir')->name('kasir.')->group(function () {
    Route::view('/', 'pages.kasir.pos')->name('pos');
    Route::view('/riwayat', 'pages.kasir.riwayat')->name('riwayat');
});

// Inventory routes — auth + admin only
Route::middleware(['auth', 'verified', 'role:admin'])->prefix('inventory')->name('inventory.')->group(function () {
    Route::view('/', 'pages.inventory.dashboard')->name('dashboard');
    Route::view('/produk', 'pages.inventory.produk')->name('produk');
    Route::view('/kategori', 'pages.inventory.kategori')->name('kategori');
    Route::view('/stok-masuk', 'pages.inventory.stok-masuk')->name('stok-masuk');
    Route::view('/pergerakan-stok', 'pages.inventory.pergerakan-stok')->name('pergerakan-stok');
    Route::view('/pengguna', 'pages.inventory.pengguna')->name('pengguna');
    Route::view('/pengaturan', 'pages.inventory.pengaturan')->name('pengaturan');
});

require __DIR__.'/settings.php';
