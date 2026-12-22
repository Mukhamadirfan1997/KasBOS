<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\K7bController;
use App\Http\Controllers\K7cController;
use App\Http\Controllers\PengaturanController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'arkas.session'])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/k7b', [K7bController::class, 'index'])->name('k7b.index');
    Route::post('/k7b/catatan', [K7bController::class, 'saveCatatan'])->name('k7b.catatan');
    Route::post('/k7b/formulir', [K7bController::class, 'saveFormulir'])->name('k7b.formulir');
    Route::get('/k7b/cetak', [K7bController::class, 'cetak'])->name('k7b.cetak');

    Route::get('/k7c', [K7cController::class, 'index'])->name('k7c.index');
    Route::post('/k7c', [K7cController::class, 'store'])->name('k7c.store');
    Route::get('/k7c/riwayat', [K7cController::class, 'riwayat'])->name('k7c.riwayat');
    Route::get('/k7c/{pemeriksaan}/selesai', [K7cController::class, 'selesai'])->name('k7c.selesai');
    Route::get('/k7c/{pemeriksaan}/cetak', [K7cController::class, 'cetak'])->name('k7c.cetak');
    Route::delete('/k7c/{pemeriksaan}', [K7cController::class, 'destroy'])->name('k7c.destroy');

    Route::get('/pengaturan', [PengaturanController::class, 'index'])->name('pengaturan.index');
    Route::post('/pengaturan', [PengaturanController::class, 'update'])->name('pengaturan.update');
    Route::post('/pengaturan/sk', [PengaturanController::class, 'simpanSk'])->name('pengaturan.sk.store');
    Route::delete('/pengaturan/sk/{sk}', [PengaturanController::class, 'hapusSk'])->name('pengaturan.sk.destroy');
    Route::post('/pengaturan/passphrase', [PengaturanController::class, 'setPassphrase'])->name('pengaturan.passphrase');
    Route::delete('/pengaturan/passphrase', [PengaturanController::class, 'clearPassphrase'])->name('pengaturan.passphrase.clear');
    Route::post('/pengaturan/pengembang/buka', [PengaturanController::class, 'unlockDev'])->name('pengaturan.dev.unlock');
    Route::post('/pengaturan/pengembang/kunci', [PengaturanController::class, 'lockDev'])->name('pengaturan.dev.lock');
});
