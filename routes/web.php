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
    Route::livewire('/', 'pages::kasir.pos')->name('pos');
    Route::livewire('/riwayat', 'pages::kasir.riwayat')->name('riwayat');
});

// Inventory routes — auth + admin only
Route::middleware(['auth', 'verified', 'role:admin'])->prefix('inventory')->name('inventory.')->group(function () {
    Route::livewire('/', 'pages::inventory.dashboard')->name('dashboard');
    Route::livewire('/produk', 'pages::inventory.produk')->name('produk');
    Route::livewire('/kategori', 'pages::inventory.kategori')->name('kategori');
    Route::livewire('/stok-masuk', 'pages::inventory.stok-masuk')->name('stok-masuk');
    Route::livewire('/pergerakan-stok', 'pages::inventory.pergerakan-stok')->name('pergerakan-stok');
    Route::livewire('/pengguna', 'pages::inventory.pengguna')->name('pengguna');
    Route::livewire('/pengaturan', 'pages::inventory.pengaturan')->name('pengaturan');
});

require __DIR__.'/settings.php';
