<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\Topping;
use Tests\DatabaseTestCase;

/**
 * Fitur: beranda publik (pemesanan) dan dashboard admin (DashboardController).
 */
class DashboardBerandaTest extends DatabaseTestCase
{
    // ---------------- Beranda publik ----------------

    public function test_beranda_publik_bisa_dibuka_tanpa_login_dan_memuat_produk_serta_topping(): void
    {
        $this->buatProduk(['nama' => 'Original Mozza'], [['Small', 45000]], 5);
        Topping::create(['nama' => 'Beef', 'harga' => 8000]);

        $this->get('/')
            ->assertOk()
            ->assertViewIs('beranda')
            ->assertViewHas('products', fn ($p) => $p->count() === 1 && $p->first()->relationLoaded('sizes'))
            ->assertViewHas('toppings', fn ($t) => $t->count() === 1)
            ->assertSee('Original Mozza');
    }

    public function test_beranda_menandai_produk_tanpa_stok_sebagai_sold_out(): void
    {
        $habis = $this->buatProduk(['nama' => 'Produk Habis'], [], 0);
        $ada = $this->buatProduk(['nama' => 'Produk Ada'], [], 3);

        $this->get('/')
            ->assertOk()
            ->assertViewHas('products', function ($p) use ($habis, $ada) {
                return $p->firstWhere('id', $habis->id)->isSoldOut()
                    && !$p->firstWhere('id', $ada->id)->isSoldOut();
            });
    }

    public function test_beranda_topping_diurutkan_berdasarkan_nama(): void
    {
        Topping::create(['nama' => 'Sosis', 'harga' => 5000]);
        Topping::create(['nama' => 'Beef', 'harga' => 8000]);

        $this->get('/')->assertViewHas('toppings', fn ($t) => $t->pluck('nama')->all() === ['Beef', 'Sosis']);
    }

    public function test_beranda_tetap_terbuka_saat_belum_ada_produk(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_dashboard_pembeli_mengarahkan_ke_beranda(): void
    {
        $this->masukSebagaiPembeli();

        $this->get('/pembeli/dashboard')->assertRedirect(route('home'));
    }

    // ---------------- Dashboard admin ----------------

    public function test_dashboard_admin_menghitung_kartu_total(): void
    {
        $this->masukSebagaiAdmin();
        $this->buatAdmin();

        $this->buatProduk();
        $this->buatProduk();
        Kategori::create(['nama_kategori' => 'Pizza']);
        $this->buatPembeli();
        $this->buatPembeli();
        $this->buatPembeli();

        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertViewIs('dashboard.admin_home')
            ->assertViewHas('totalProduk', 2)
            ->assertViewHas('totalKategori', 1)
            ->assertViewHas('totalPembeli', 3)
            ->assertViewHas('totalAdmin', 2);
    }

    public function test_dashboard_admin_merekap_status_pesanan(): void
    {
        $this->masukSebagaiAdmin();

        foreach (['Selesai', 'Selesai', 'Dibatalkan', 'Menunggu', 'Diproses', 'Pengantaran'] as $status) {
            $this->buatPesanan(['status' => $status]);
        }

        $this->get('/admin/dashboard')
            ->assertViewHas('pesananSelesai', 2)
            ->assertViewHas('pesananBatal', 1)
            ->assertViewHas('pesananBelum', 3);
    }

    public function test_dashboard_admin_pendapatan_per_jam_dan_per_bulan_hanya_dari_pesanan_dibayar(): void
    {
        $this->masukSebagaiAdmin();

        $this->buatPesanan([
            'status_pembayaran' => 'Dibayar', 'total_harga' => 80000,
            'dibayar_pada' => now()->setTime(14, 30),
        ]);
        $this->buatPesanan(['status_pembayaran' => 'Belum Dibayar', 'total_harga' => 999999]);

        $this->get('/admin/dashboard')
            ->assertViewHas('labelHari', fn ($l) => count($l) === 24 && $l[0] === '00:00' && $l[14] === '14:00')
            ->assertViewHas('dataHari', fn ($d) => count($d) === 24 && $d[14] === 80000 && array_sum($d) === 80000)
            ->assertViewHas('labelBulan', fn ($l) => count($l) === 12)
            ->assertViewHas('dataBulan', fn ($d) => count($d) === 12 && (int) end($d) === 80000);
    }

    public function test_dashboard_admin_produk_terlaris_mengabaikan_pesanan_dibatalkan(): void
    {
        $this->masukSebagaiAdmin();
        $a = $this->buatProduk(['nama' => 'Pizza A']);
        $b = $this->buatProduk(['nama' => 'Pizza B']);

        $this->buatPesanan(['status' => 'Selesai'], [['product_id' => $a->id, 'jumlah' => 5], ['product_id' => $b->id, 'jumlah' => 2]]);
        $this->buatPesanan(['status' => 'Dibatalkan'], [['product_id' => $a->id, 'jumlah' => 40]]);

        $this->get('/admin/dashboard')
            ->assertViewHas('labelTerlaris', fn ($l) => $l->all() === ['Pizza A', 'Pizza B'])
            ->assertViewHas('dataTerlaris', fn ($d) => $d->all() === [5, 2]);
    }

    public function test_dashboard_admin_produk_per_kategori(): void
    {
        $this->masukSebagaiAdmin();
        $this->buatProduk(['kategori' => 'Pizza']);
        $this->buatProduk(['kategori' => 'Pizza']);
        $this->buatProduk(['kategori' => 'Cemilan']);

        $this->get('/admin/dashboard')
            ->assertViewHas('labelKategori', fn ($l) => $l->sort()->values()->all() === ['Cemilan', 'Pizza'])
            ->assertViewHas('dataKategori', fn ($d) => $d->sum() === 3);
    }

    public function test_dashboard_admin_stok_diurutkan_dari_yang_paling_sedikit(): void
    {
        $this->masukSebagaiAdmin();
        $banyak = $this->buatProduk(['nama' => 'Banyak'], [], 50);
        $dikit = $this->buatProduk(['nama' => 'Dikit'], [], 2);
        $this->tambahStok($banyak, -10, 'Terjual');

        $this->get('/admin/dashboard')
            ->assertViewHas('labelStok', fn ($l) => $l->all() === ['Dikit', 'Banyak'])
            ->assertViewHas('dataStok', fn ($d) => $d->all() === [2, 40]);
    }

    public function test_dashboard_admin_menampilkan_lima_transaksi_terakhir_yang_punya_metode(): void
    {
        $this->masukSebagaiAdmin();

        for ($i = 0; $i < 7; $i++) {
            $this->buatPesanan(['nama_penerima' => "Pelanggan {$i}"]);
        }
        $this->buatPesanan(['metode_pembayaran' => null, 'nama_penerima' => 'Tanpa Metode']);

        $this->get('/admin/dashboard')
            ->assertViewHas('transaksiTerakhir', fn ($t) => $t->count() === 5
                && $t->first()['pembeli'] === 'Pelanggan 6'
                && !$t->pluck('pembeli')->contains('Tanpa Metode'));
    }

    public function test_dashboard_admin_tetap_terbuka_saat_data_masih_kosong(): void
    {
        $this->masukSebagaiAdmin();

        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertViewHas('totalProduk', 0)
            ->assertViewHas('pesananSelesai', 0);
    }
}
