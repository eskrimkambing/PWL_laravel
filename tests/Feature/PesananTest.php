<?php

namespace Tests\Feature;

use App\Models\Pembeli;
use App\Models\Pesanan;
use Tests\DatabaseTestCase;

/**
 * Fitur: pesanan sisi pembeli (riwayat, detail, bayar, batalkan)
 * dan sisi admin (daftar, detail, ubah status, ubah status pembayaran).
 */
class PesananTest extends DatabaseTestCase
{
    // =====================================================================
    // SISI PEMBELI
    // =====================================================================

    private function sebagaiPembeli(): Pembeli
    {
        return $this->masukSebagaiPembeli(['email' => 'budi@mozza.test']);
    }

    public function test_pembeli_hanya_melihat_pesanannya_sendiri(): void
    {
        $saya = $this->sebagaiPembeli();
        $lain = $this->buatPembeli();

        $milikSaya = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli]);
        $this->buatPesanan(['pembeli_id' => $lain->id_pembeli]);

        $this->get('/pesanans')
            ->assertOk()
            ->assertViewIs('pesanans.index')
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 1 && $p->first()->id_pesanan === $milikSaya->id_pesanan);
    }

    public function test_filter_pesanan_aktif_menyembunyikan_selesai_dan_dibatalkan(): void
    {
        $saya = $this->sebagaiPembeli();

        $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'status' => 'Menunggu']);
        $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'status' => 'Diproses']);
        $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'status' => 'Selesai']);
        $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'status' => 'Dibatalkan']);

        $this->get('/pesanans?aktif=1')
            ->assertViewHas('pesanans', fn ($p) => $p->pluck('status')->sort()->values()->all() === ['Diproses', 'Menunggu']);

        $this->get('/pesanans')->assertViewHas('pesanans', fn ($p) => $p->count() === 4);
    }

    public function test_filter_pesanan_berdasarkan_rentang_tanggal(): void
    {
        $saya = $this->sebagaiPembeli();

        $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'created_at' => '2026-11-01 10:00:00']);
        $dalam = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'created_at' => '2026-11-15 10:00:00']);
        $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'created_at' => '2026-12-01 10:00:00']);

        $this->get('/pesanans?dari=2026-11-10&sampai=2026-11-20')
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 1 && $p->first()->id_pesanan === $dalam->id_pesanan);
    }

    public function test_rentang_tanggal_pesanan_terbalik_ditolak(): void
    {
        $this->sebagaiPembeli();

        $this->get('/pesanans?dari=2026-12-10&sampai=2026-12-01')
            ->assertSessionHasErrors(['sampai' => 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.']);
    }

    public function test_format_tanggal_filter_pesanan_harus_y_m_d(): void
    {
        $this->sebagaiPembeli();

        $this->get('/pesanans?dari=10-12-2026')->assertSessionHasErrors('dari');
    }

    public function test_pencarian_pesanan_pembeli_berdasarkan_nomor_dan_status(): void
    {
        $saya = $this->sebagaiPembeli();

        $a = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'status' => 'Selesai']);
        $b = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'status' => 'Menunggu']);

        $this->get('/pesanans?q=' . urlencode('#' . $a->id_pesanan))
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 1 && $p->first()->id_pesanan === $a->id_pesanan);

        $this->get('/pesanans?q=Menunggu')
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 1 && $p->first()->id_pesanan === $b->id_pesanan);
    }

    public function test_pencarian_pesanan_pembeli_berdasarkan_nama_produk(): void
    {
        $saya = $this->sebagaiPembeli();
        $pizza = $this->buatProduk(['nama' => 'Cheese Volcano']);
        $tape = $this->buatProduk(['nama' => 'Tape Bakar']);

        $a = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli], [['product_id' => $pizza->id]]);
        $this->buatPesanan(['pembeli_id' => $saya->id_pembeli], [['product_id' => $tape->id]]);

        $this->get('/pesanans?q=Volcano')
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 1 && $p->first()->id_pesanan === $a->id_pesanan);
    }

    public function test_detail_pesanan_milik_sendiri_bisa_dibuka(): void
    {
        $saya = $this->sebagaiPembeli();
        $produk = $this->buatProduk();
        $pesanan = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli], [['product_id' => $produk->id]]);

        $this->get("/pesanans/{$pesanan->id_pesanan}")
            ->assertOk()
            ->assertViewIs('pesanans.show')
            ->assertViewHas('pesanan', fn ($p) => $p->id_pesanan === $pesanan->id_pesanan);
    }

    public function test_detail_pesanan_milik_pembeli_lain_dilarang(): void
    {
        $this->sebagaiPembeli();
        $pesananLain = $this->buatPesanan(['pembeli_id' => $this->buatPembeli()->id_pembeli]);

        $this->get("/pesanans/{$pesananLain->id_pesanan}")->assertForbidden();
    }

    public function test_detail_pesanan_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->sebagaiPembeli();

        $this->get('/pesanans/9999')->assertNotFound();
    }

    // ---------------- Bayar (Midtrans) ----------------

    public function test_bayar_pesanan_milik_pembeli_lain_dilarang(): void
    {
        $this->sebagaiPembeli();
        $pesananLain = $this->buatPesanan(['pembeli_id' => $this->buatPembeli()->id_pembeli]);

        $this->post("/pesanans/{$pesananLain->id_pesanan}/bayar")->assertForbidden();
    }

    public function test_bayar_pesanan_yang_sudah_dibayar_ditolak(): void
    {
        $saya = $this->sebagaiPembeli();
        $pesanan = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'status_pembayaran' => 'Dibayar']);

        $this->post("/pesanans/{$pesanan->id_pesanan}/bayar")
            ->assertSessionHas('error', 'Pesanan ini sudah dibayar.');
    }

    public function test_bayar_pesanan_tanpa_detail_ditolak(): void
    {
        $saya = $this->sebagaiPembeli();
        $pesanan = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli]);

        $this->post("/pesanans/{$pesanan->id_pesanan}/bayar")
            ->assertSessionHas('error', 'Detail pesanan tidak ditemukan.');
    }

    public function test_bayar_tanpa_server_key_midtrans_menampilkan_pesan_konfigurasi(): void
    {
        config(['services.midtrans.server_key' => null]);

        $saya = $this->sebagaiPembeli();
        $produk = $this->buatProduk();
        $pesanan = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli], [['product_id' => $produk->id]]);

        $this->post("/pesanans/{$pesanan->id_pesanan}/bayar")
            ->assertSessionHas('error', 'Server Key Midtrans belum dikonfigurasi.');

        $this->assertNull($pesanan->fresh()->snap_token);
    }

    public function test_bayar_pesanan_yang_dibatalkan_ditolak(): void
    {
        $saya = $this->sebagaiPembeli();
        $pesanan = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'status' => 'Dibatalkan']);

        $this->post("/pesanans/{$pesanan->id_pesanan}/bayar")
            ->assertSessionHas('error', 'Pesanan yang dibatalkan tidak dapat dibayar.');

        $this->assertNull($pesanan->fresh()->snap_token);
    }

    // ---------------- Batalkan ----------------

    public function test_route_pembatalan_pesanan_terdaftar(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('pesanans.batalkan'));
        $this->assertSame(url('/pesanans/7/batalkan'), route('pesanans.batalkan', 7));
    }

    public function test_batalkan_pesanan_berhasil_dan_kembali_ke_detail(): void
    {
        $saya = $this->sebagaiPembeli();
        $pesanan = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'status' => 'Menunggu']);

        $this->post("/pesanans/{$pesanan->id_pesanan}/batalkan", ['alasan_batal' => 'Berubah pikiran'])
            ->assertRedirect(route('pesanans.show', $pesanan->id_pesanan))
            ->assertSessionHas('success', 'Pesanan berhasil dibatalkan.');

        $pesanan->refresh();

        $this->assertSame('Dibatalkan', $pesanan->status);
        $this->assertSame('Berubah pikiran', $pesanan->alasan_batal);
    }

    public function test_semua_alasan_pembatalan_yang_tersedia_diterima(): void
    {
        $saya = $this->sebagaiPembeli();

        $alasan = [
            'Salah memilih menu atau ukuran', 'Ingin mengubah isi pesanan', 'Salah mengisi data atau alamat',
            'Pesanan terlalu lama', 'Berubah pikiran', 'Lainnya',
        ];

        foreach ($alasan as $a) {
            $pesanan = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli]);

            $this->post("/pesanans/{$pesanan->id_pesanan}/batalkan", ['alasan_batal' => $a])->assertSessionHasNoErrors();

            $this->assertSame($a, $pesanan->fresh()->alasan_batal);
        }
    }

    public function test_pesanan_diproses_atau_dalam_pengantaran_masih_bisa_dibatalkan(): void
    {
        $saya = $this->sebagaiPembeli();

        foreach (['Diproses', 'Pengantaran'] as $status) {
            $pesanan = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'status' => $status]);

            $this->post("/pesanans/{$pesanan->id_pesanan}/batalkan", ['alasan_batal' => 'Lainnya']);

            $this->assertSame('Dibatalkan', $pesanan->fresh()->status);
        }
    }

    public function test_batalkan_pesanan_dengan_alasan_di_luar_daftar_ditolak(): void
    {
        $saya = $this->sebagaiPembeli();
        $pesanan = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli]);

        $this->post("/pesanans/{$pesanan->id_pesanan}/batalkan", ['alasan_batal' => 'Alasan ngarang'])
            ->assertSessionHasErrors(['alasan_batal' => 'Alasan pembatalan tidak valid.']);

        $this->assertSame('Menunggu', $pesanan->fresh()->status);
    }

    public function test_batalkan_pesanan_tanpa_alasan_ditolak(): void
    {
        $saya = $this->sebagaiPembeli();
        $pesanan = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli]);

        $this->post("/pesanans/{$pesanan->id_pesanan}/batalkan", [])
            ->assertSessionHasErrors(['alasan_batal' => 'Pilih alasan pembatalan terlebih dahulu.']);

        $this->assertSame('Menunggu', $pesanan->fresh()->status);
    }

    public function test_pesanan_selesai_atau_sudah_dibatalkan_tidak_bisa_dibatalkan_lagi(): void
    {
        $saya = $this->sebagaiPembeli();

        foreach (['Selesai', 'Dibatalkan'] as $status) {
            $pesanan = $this->buatPesanan(['pembeli_id' => $saya->id_pembeli, 'status' => $status]);

            $this->post("/pesanans/{$pesanan->id_pesanan}/batalkan", ['alasan_batal' => 'Berubah pikiran'])
                ->assertSessionHas('error', 'Pesanan ini tidak dapat dibatalkan lagi.');

            $this->assertSame($status, $pesanan->fresh()->status);
            $this->assertNull($pesanan->fresh()->alasan_batal);
        }
    }

    public function test_pembeli_tidak_bisa_membatalkan_pesanan_orang_lain(): void
    {
        $this->sebagaiPembeli();
        $pesananLain = $this->buatPesanan(['pembeli_id' => $this->buatPembeli()->id_pembeli]);

        $this->post("/pesanans/{$pesananLain->id_pesanan}/batalkan", ['alasan_batal' => 'Berubah pikiran'])
            ->assertNotFound();

        $this->assertSame('Menunggu', $pesananLain->fresh()->status);
    }

    public function test_pembatalan_oleh_tamu_dan_admin_ditolak(): void
    {
        $pesanan = $this->buatPesanan();

        $this->post("/pesanans/{$pesanan->id_pesanan}/batalkan", ['alasan_batal' => 'Lainnya'])
            ->assertRedirect(route('login'));

        $this->masukSebagaiAdmin();

        $this->post("/pesanans/{$pesanan->id_pesanan}/batalkan", ['alasan_batal' => 'Lainnya'])
            ->assertRedirect(route('login'));

        $this->assertSame('Menunggu', $pesanan->fresh()->status);
    }

    // =====================================================================
    // SISI ADMIN
    // =====================================================================

    public function test_admin_melihat_pesanan_hari_ini_secara_default(): void
    {
        $this->masukSebagaiAdmin();

        $hariIni = $this->buatPesanan(['total_harga' => 70000]);
        $this->buatPesanan(['created_at' => now()->subDays(3)]);

        $this->get('/admin/pesanans')
            ->assertOk()
            ->assertViewIs('pesanans.indexAdmin')
            ->assertViewHas('totalPesanan', 2)
            ->assertViewHas('totalPesananHariIni', 1)
            ->assertViewHas('jumlahPesananTanggal', 1)
            ->assertViewHas('totalPendapatan', fn ($v) => (float) $v === 70000.0)
            ->assertViewHas('pesanans', fn ($p) => $p->first()->id_pesanan === $hariIni->id_pesanan);
    }

    public function test_admin_memfilter_pesanan_berdasarkan_tanggal(): void
    {
        $this->masukSebagaiAdmin();

        $lama = $this->buatPesanan(['created_at' => '2026-10-05 09:00:00']);
        $this->buatPesanan();

        $this->get('/admin/pesanans?tanggal=2026-10-05')
            ->assertViewHas('tanggal', '2026-10-05')
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 1 && $p->first()->id_pesanan === $lama->id_pesanan);
    }

    public function test_admin_mencari_pesanan_berdasarkan_nama_telepon_email_dan_nomor(): void
    {
        $this->masukSebagaiAdmin();

        $a = $this->buatPesanan(['nama_penerima' => 'Andi Wijaya', 'no_telp' => '081111111111', 'email' => 'andi@x.test']);
        $b = $this->buatPesanan(['nama_penerima' => 'Bela', 'no_telp' => '082222222222', 'email' => 'bela@x.test']);

        $cek = fn (string $q, $idDiharapkan) => $this->get('/admin/pesanans?q=' . urlencode($q))
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 1 && $p->first()->id_pesanan === $idDiharapkan->id_pesanan);

        $cek('Andi', $a);
        $cek('082222', $b);
        $cek('bela@x', $b);
        $cek('#' . $a->id_pesanan, $a);
    }

    public function test_admin_mengurutkan_pesanan_berdasarkan_total(): void
    {
        $this->masukSebagaiAdmin();

        $murah = $this->buatPesanan(['total_harga' => 10000]);
        $mahal = $this->buatPesanan(['total_harga' => 99000]);

        $this->get('/admin/pesanans?urut=total&urutan=desc')
            ->assertViewHas('pesanans', fn ($p) => $p->first()->id_pesanan === $mahal->id_pesanan);

        $this->get('/admin/pesanans?urut=total&urutan=asc')
            ->assertViewHas('pesanans', fn ($p) => $p->first()->id_pesanan === $murah->id_pesanan);
    }

    public function test_admin_parameter_urut_dan_tanggal_divalidasi(): void
    {
        $this->masukSebagaiAdmin();

        $this->get('/admin/pesanans?urut=sembarang')->assertSessionHasErrors('urut');
        $this->get('/admin/pesanans?urutan=miring')->assertSessionHasErrors('urutan');
        $this->get('/admin/pesanans?tanggal=besok')->assertSessionHasErrors('tanggal');
    }

    public function test_daftar_pesanan_admin_dibagi_10_per_halaman(): void
    {
        $this->masukSebagaiAdmin();

        for ($i = 0; $i < 12; $i++) {
            $this->buatPesanan();
        }

        $this->get('/admin/pesanans')
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 10 && $p->total() === 12);

        $this->get('/admin/pesanans?page=2')
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 2);
    }

    public function test_admin_membuka_detail_pesanan_siapa_pun(): void
    {
        $this->masukSebagaiAdmin();
        $produk = $this->buatProduk();
        $pesanan = $this->buatPesanan(['pembeli_id' => $this->buatPembeli()->id_pembeli], [['product_id' => $produk->id]]);

        $this->get("/admin/pesanans/{$pesanan->id_pesanan}")
            ->assertOk()
            ->assertViewIs('pesanans.showAdmin');

        $this->get('/admin/pesanans/9999')->assertNotFound();
    }

    public function test_admin_membuka_halaman_edit_pesanan(): void
    {
        $this->masukSebagaiAdmin();
        $pesanan = $this->buatPesanan();

        $this->get("/admin/pesanans/{$pesanan->id_pesanan}/edit")->assertOk()->assertViewIs('pesanans.edit');
    }

    public function test_admin_mengubah_status_pesanan_ke_semua_status_yang_valid(): void
    {
        $this->masukSebagaiAdmin();
        $pesanan = $this->buatPesanan();

        foreach (['Diproses', 'Pengantaran', 'Selesai', 'Dibatalkan', 'Menunggu'] as $status) {
            $this->put("/admin/pesanans/{$pesanan->id_pesanan}", ['status' => $status])
                ->assertRedirect(route('admin.pesanans.indexAdmin'))
                ->assertSessionHas('success', 'Status pesanan berhasil diperbarui!');

            $this->assertSame($status, $pesanan->fresh()->status);
        }
    }

    public function test_status_pesanan_yang_tidak_dikenal_ditolak(): void
    {
        $this->masukSebagaiAdmin();
        $pesanan = $this->buatPesanan();

        $this->put("/admin/pesanans/{$pesanan->id_pesanan}", ['status' => 'Meledak'])->assertSessionHasErrors('status');
        $this->put("/admin/pesanans/{$pesanan->id_pesanan}", [])->assertSessionHasErrors('status');

        $this->assertSame('Menunggu', $pesanan->fresh()->status);
    }

    public function test_ubah_status_pesanan_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->masukSebagaiAdmin();

        $this->put('/admin/pesanans/9999', ['status' => 'Selesai'])->assertNotFound();
    }

    public function test_admin_menandai_pembayaran_dibayar_mengisi_waktu_bayar(): void
    {
        $this->masukSebagaiAdmin();
        $pesanan = $this->buatPesanan();

        $this->patch("/admin/pesanans/{$pesanan->id_pesanan}/status-pembayaran", ['status_pembayaran' => 'Dibayar'])
            ->assertSessionHas('success', 'Status pembayaran berhasil diperbarui!');

        $pesanan->refresh();

        $this->assertSame('Dibayar', $pesanan->status_pembayaran);
        $this->assertNotNull($pesanan->dibayar_pada);
    }

    public function test_menandai_dibayar_lagi_tidak_mengubah_waktu_bayar_pertama(): void
    {
        $this->masukSebagaiAdmin();
        $pesanan = $this->buatPesanan([
            'status_pembayaran' => 'Dibayar',
            'dibayar_pada'      => '2026-11-11 08:30:00',
        ]);

        $this->patch("/admin/pesanans/{$pesanan->id_pesanan}/status-pembayaran", ['status_pembayaran' => 'Dibayar']);

        $this->assertSame('2026-11-11 08:30:00', $pesanan->fresh()->dibayar_pada->format('Y-m-d H:i:s'));
    }

    public function test_status_pembayaran_selain_dibayar_menghapus_waktu_bayar(): void
    {
        $this->masukSebagaiAdmin();

        foreach (['Belum Dibayar', 'Menunggu Pembayaran', 'Gagal'] as $status) {
            $pesanan = $this->buatPesanan(['status_pembayaran' => 'Dibayar', 'dibayar_pada' => now()]);

            $this->patch("/admin/pesanans/{$pesanan->id_pesanan}/status-pembayaran", ['status_pembayaran' => $status]);

            $this->assertSame($status, $pesanan->fresh()->status_pembayaran);
            $this->assertNull($pesanan->fresh()->dibayar_pada);
        }
    }

    public function test_status_pembayaran_tidak_dikenal_ditolak(): void
    {
        $this->masukSebagaiAdmin();
        $pesanan = $this->buatPesanan();

        $this->patch("/admin/pesanans/{$pesanan->id_pesanan}/status-pembayaran", ['status_pembayaran' => 'Gratis'])
            ->assertSessionHasErrors('status_pembayaran');

        $this->assertSame('Belum Dibayar', $pesanan->fresh()->status_pembayaran);
    }

    // ---------------- Model Pesanan ----------------

    public function test_nomor_harian_pesanan_dihitung_per_tanggal(): void
    {
        $a = $this->buatPesanan(['created_at' => '2026-11-20 09:00:00']);
        $b = $this->buatPesanan(['created_at' => '2026-11-20 10:00:00']);
        $c = $this->buatPesanan(['created_at' => '2026-11-21 09:00:00']);

        $this->assertSame(1, $a->nomor_harian);
        $this->assertSame(2, $b->nomor_harian);
        $this->assertSame(1, $c->nomor_harian, 'Nomor harian mulai dari 1 lagi di hari berikutnya.');
    }
}
