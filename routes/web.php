<?php

use App\Http\Controllers\TokoController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/toko')->name('home');

Route::prefix('toko')->name('toko.')->group(function () {
    Route::get('/', [TokoController::class, 'index'])->name('index');
    Route::post('/import', [TokoController::class, 'import'])->name('import');
    Route::get('/stok', [TokoController::class, 'stok'])->name('stok');
    Route::get('/pesanan', [TokoController::class, 'pesanan'])->name('pesanan');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
