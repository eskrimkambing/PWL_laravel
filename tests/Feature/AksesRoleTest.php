<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/**
 * Fitur: pembatasan akses berdasarkan peran (middleware CekRole).
 */
class AksesRoleTest extends DatabaseTestCase
{
    public static function halamanAdmin(): array
    {
        $daftar = [
            '/admin/dashboard', '/admin/profil', '/admin/profil/edit',
            '/products', '/products/create', '/toppings', '/kategoris', '/kategoris/create',
            '/pembelis', '/pembelis/create', '/pembayaran',
            '/admin/pesanans', '/admin/pelanggan-setia', '/admin/pelanggan-setia/detail',
            '/admin/laporan-penjualan', '/admin/laporan-penjualan/export',
            '/pengguna', '/pengguna/create', '/stoks', '/stoks/create',
        ];

        return array_combine($daftar, array_map(fn ($u) => [$u], $daftar));
    }

    public static function halamanPembeli(): array
    {
        $daftar = [
            '/checkout', '/pembeli/products', '/pembeli/kategoris',
            '/pesanans', '/profil', '/profil/edit', '/pembeli/dashboard',
        ];

        return array_combine($daftar, array_map(fn ($u) => [$u], $daftar));
    }

    #[DataProvider('halamanAdmin')]
    public function test_tamu_tidak_bisa_membuka_halaman_admin(string $url): void
    {
        $this->get($url)->assertRedirect(route('login'));
    }

    #[DataProvider('halamanAdmin')]
    public function test_pembeli_tidak_bisa_membuka_halaman_admin(string $url): void
    {
        $this->masukSebagaiPembeli();

        $this->get($url)->assertRedirect(route('login'));
    }

    #[DataProvider('halamanPembeli')]
    public function test_tamu_tidak_bisa_membuka_halaman_pembeli(string $url): void
    {
        $this->get($url)
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Silakan login terlebih dahulu untuk melanjutkan pesanan.');
    }

    #[DataProvider('halamanPembeli')]
    public function test_admin_tidak_bisa_membuka_halaman_pembeli(string $url): void
    {
        $this->masukSebagaiAdmin();

        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_tamu_yang_ditolak_dari_halaman_pembeli_menyimpan_tujuan_semula(): void
    {
        $this->get('/checkout?cart=abc');

        $this->assertSame(url('/checkout?cart=abc'), session('url.intended'));
    }

    public function test_penolakan_halaman_admin_tidak_menampilkan_pesan_error(): void
    {
        $this->get('/admin/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionMissing('error');
    }

    public function test_aksi_tulis_admin_juga_dilindungi_dari_tamu_dan_pembeli(): void
    {
        // Produk dibuat dulu: route model binding berjalan sebelum middleware role,
        // jadi id yang tidak ada akan menghasilkan 404, bukan redirect login.
        $produk = $this->buatProduk();

        $this->post('/kategoris', ['nama_kategori' => 'X'])->assertRedirect(route('login'));
        $this->delete("/products/{$produk->id}")->assertRedirect(route('login'));

        $this->masukSebagaiPembeli();

        $this->post('/kategoris', ['nama_kategori' => 'X'])->assertRedirect(route('login'));
        $this->delete("/products/{$produk->id}")->assertRedirect(route('login'));
        $this->post('/stoks', [])->assertRedirect(route('login'));

        $this->assertDatabaseCount('kategoris', 0);
        $this->assertDatabaseHas('products', ['id' => $produk->id]);
    }

    public function test_endpoint_kesehatan_aplikasi_aktif(): void
    {
        $this->get('/up')->assertOk();
    }
}
