<?php

use App\Http\Controllers\ProductController;
use App\Http\Controllers\KategoriController;
use App\Http\Controllers\ToppingController;
use App\Http\Controllers\PesananController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\ProfilAdminController;
use App\Http\Controllers\PenggunaController;
use App\Http\Controllers\StokController;
use App\Http\Controllers\PembeliController;
use App\Http\Controllers\PembayaranController;
use App\Http\Controllers\AnalisisKeputusanController;
use App\Http\Controllers\LaporanPenjualanController;
use App\Http\Controllers\MidtransNotificationController;
use Illuminate\Support\Facades\Route;


// ==========================================================
// ROUTE UMUM / BERANDA PUBLIK
// ==========================================================

Route::get('/', function () {

    $products = \App\Models\Product::withStok()
        ->with('sizes')
        ->latest()
        ->get();

    $toppings = \App\Models\Topping::orderBy('nama')->get();

    return view('beranda', compact('products', 'toppings'));
})->name('home');


// ==========================================================
// AUTH
// ==========================================================

Route::get('/login', [AuthController::class, 'showLogin'])
    ->name('login');

Route::post('/login', [AuthController::class, 'login'])
    ->name('login.proses');

Route::get('/register', [AuthController::class, 'showRegister'])
    ->name('register');

Route::post('/register', [AuthController::class, 'register'])
    ->name('register.proses');

Route::post('/logout', [AuthController::class, 'logout'])
    ->name('logout');


// ==========================================================
// CHECKOUT DAN PEMBAYARAN MIDTRANS
// ==========================================================

// Notifikasi pembayaran otomatis dari Midtrans
Route::post('/midtrans/notification', [
    MidtransNotificationController::class,
    'handle'
])->name('midtrans.notification');


// ==========================================================
// ROUTE ADMIN
// ==========================================================

Route::middleware('role:admin')->group(function () {

    // Dashboard Admin
    Route::get('/admin/dashboard', [DashboardController::class, 'admin'])
        ->name('dashboard.admin');


    // PROFIL ADMIN

    Route::get('/admin/profil', [ProfilAdminController::class, 'show'])
        ->name('admin.profil.show');

    Route::get('/admin/profil/edit', [ProfilAdminController::class, 'edit'])
        ->name('admin.profil.edit');

    Route::put('/admin/profil', [ProfilAdminController::class, 'update'])
        ->name('admin.profil.update');


    // PRODUK

    Route::resource('products', ProductController::class);


    // TOPPING

    Route::resource('toppings', ToppingController::class)
        ->except(['show', 'create']);

    Route::patch('/toppings/{topping}/sold-out', [
        ToppingController::class,
        'toggleSoldOut'
    ])->name('toppings.sold-out');


    // KATEGORI

    Route::resource('kategoris', KategoriController::class);


    // PEMBELI

    Route::resource('pembelis', PembeliController::class);


    // PEMBAYARAN ADMIN

    Route::resource('pembayaran', PembayaranController::class)
        ->except(['create', 'store']);

    // KELOLA PESANAN ADMIN

    Route::get('/admin/pesanans', [PesananController::class, 'index'])
        ->name('admin.pesanans.indexAdmin');

    Route::get('/admin/pesanans/{id}', [PesananController::class, 'show'])
        ->name('admin.pesanans.show');

    Route::get('/admin/pesanans/{id}/edit', [PesananController::class, 'edit'])
        ->name('admin.pesanans.edit');

    Route::put('/admin/pesanans/{id}', [PesananController::class, 'update'])
        ->name('admin.pesanans.update');

    Route::patch('/admin/pesanans/{id}/status-pembayaran', [
        PesananController::class,
        'updateStatusPembayaran'
    ])->name('admin.pesanans.updateStatusPembayaran');


    // PELANGGAN SETIA

    Route::get('/admin/pelanggan-setia', [
        AnalisisKeputusanController::class,
        'index'
    ])->name('admin.analisis.index');

    Route::get('/admin/pelanggan-setia/detail', [
        AnalisisKeputusanController::class,
        'detail'
    ])->name('admin.analisis.detail');

    // SIMPAN PENGATURAN NILAI SAATY
    Route::post('/admin/pelanggan-setia/simpan-saaty', [
        AnalisisKeputusanController::class,
        'simpanPerbandinganAHP'
    ])->name('admin.analisis.simpan-saaty');


    // LAPORAN PENJUALAN

    Route::get('/admin/laporan-penjualan', [
        LaporanPenjualanController::class,
        'index'
    ])->name('admin.laporan.index');

    Route::get('/admin/laporan-penjualan/export', [
        LaporanPenjualanController::class,
        'export'
    ])->name('admin.laporan.export');


    // PENGGUNA

    Route::get('/pengguna', [PenggunaController::class, 'index'])
        ->name('pengguna.index');

    Route::get('/pengguna/create', [PenggunaController::class, 'create'])
        ->name('pengguna.create');

    Route::post('/pengguna', [PenggunaController::class, 'store'])
        ->name('pengguna.store');

    Route::get('/pengguna/{role}/{id}/edit', [
        PenggunaController::class,
        'edit'
    ])->name('pengguna.edit');

    Route::put('/pengguna/{role}/{id}', [
        PenggunaController::class,
        'update'
    ])->name('pengguna.update');

    Route::delete('/pengguna/{role}/{id}', [
        PenggunaController::class,
        'destroy'
    ])->name('pengguna.destroy');


    // STOK

    Route::get('/stoks', [StokController::class, 'index'])
        ->name('stoks.index');

    Route::get('/stoks/create', [StokController::class, 'create'])
        ->name('stoks.create');

    Route::post('/stoks', [StokController::class, 'store'])
        ->name('stoks.store');

    Route::get('/stoks/{id}/edit', [StokController::class, 'edit'])
        ->name('stoks.edit');

    Route::put('/stoks/{stok}', [StokController::class, 'update'])
        ->name('stoks.update');

    Route::delete('/stoks/{stok}', [StokController::class, 'destroy'])
        ->name('stoks.destroy');

    Route::put('/stoks/produk/{product}', [StokController::class, 'atur'])
        ->name('stoks.atur');
});


// ==========================================================
// ROUTE PEMBELI (WAJIB LOGIN)
// ==========================================================

Route::middleware('role:pembeli')->group(function () {

    // CHECKOUT (wajib login; kalau belum login diarahkan ke halaman login)
    Route::get('/checkout', [CheckoutController::class, 'index'])
        ->name('checkout.index');

    Route::post('/checkout', [CheckoutController::class, 'store'])
        ->name('checkout.store');

    // Halaman pesanan berhasil dibuat
    Route::get('/checkout/selesai/{id}', [CheckoutController::class, 'selesai'])
        ->name('checkout.selesai');

    // Dashboard Pembeli
    Route::get('/pembeli/dashboard', function () {
        return redirect()->route('home');
    })->name('dashboard.pembeli');


    // PRODUK PEMBELI

    Route::get('/pembeli/products', [ProductController::class, 'pembeli'])
        ->name('pembeli.products');


    // KATEGORI PEMBELI

    Route::get('/pembeli/kategoris', [KategoriController::class, 'index'])
        ->name('pembeli.kategoris');


    // PESANAN PEMBELI

    // PESANAN PEMBELI

    Route::get('/pesanans', [PesananController::class, 'index'])
        ->name('pesanans.index');

    Route::get('/pesanans/{id}', [PesananController::class, 'show'])
        ->name('pesanans.show');

    // BATALKAN PESANAN
    Route::post('/pesanans/{id}/batalkan', [
        PesananController::class,
        'batalkan'
    ])->name('pesanans.batalkan');

    // PEMBAYARAN PESANAN
    Route::post('/pesanans/{id}/bayar', [
        PesananController::class,
        'bayar'
    ])->name('pesanans.bayar');

    // PROFIL PEMBELI

    Route::get('/profil', [ProfilController::class, 'show'])
        ->name('profil.show');

    Route::get('/profil/edit', [ProfilController::class, 'edit'])
        ->name('profil.edit');

    Route::put('/profil', [ProfilController::class, 'update'])
        ->name('profil.update');

    Route::delete('/profil', [ProfilController::class, 'destroy'])
        ->name('profil.destroy');
});
