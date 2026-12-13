<?php

namespace Tests\Feature;

use Tests\DatabaseTestCase;

/**
 * Fitur: kelola transaksi / pembayaran oleh admin (PembayaranController).
 */
class PembayaranTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->masukSebagaiAdmin();
    }

    public function test_daftar_transaksi_hanya_menampilkan_yang_dibayar_pada_tanggal_dipilih(): void
    {
        $cocok = $this->buatPesanan(['status_pembayaran' => 'Dibayar', 'dibayar_pada' => '2026-11-05 13:00:00']);
        $this->buatPesanan(['status_pembayaran' => 'Dibayar', 'dibayar_pada' => '2026-11-06 13:00:00']);
        $this->buatPesanan(['status_pembayaran' => 'Belum Dibayar']);
        $this->buatPesanan(['status_pembayaran' => 'Gagal']);

        $this->get('/pembayaran?tanggal=2026-11-05')
            ->assertOk()
            ->assertViewIs('pembayaran.index')
            ->assertViewHas('tanggal', '2026-11-05')
            ->assertViewHas('pembayarans', fn ($p) => $p->count() === 1 && $p->first()->id_pesanan === $cocok->id_pesanan);
    }

    public function test_tanggal_default_adalah_hari_ini_dan_menghitung_transaksi_hari_ini(): void
    {
        $this->buatPesanan(['status_pembayaran' => 'Dibayar', 'dibayar_pada' => now()]);
        $this->buatPesanan(['status_pembayaran' => 'Dibayar', 'dibayar_pada' => now()]);
        $this->buatPesanan(['status_pembayaran' => 'Dibayar', 'dibayar_pada' => now()->subDays(2)]);

        $this->get('/pembayaran')
            ->assertViewHas('tanggal', today()->format('Y-m-d'))
            ->assertViewHas('totalTransaksiHariIni', 2)
            ->assertViewHas('pembayarans', fn ($p) => $p->count() === 2);
    }

    public function test_pesanan_tanpa_metode_pembayaran_tidak_tampil_di_daftar(): void
    {
        $this->buatPesanan(['status_pembayaran' => 'Dibayar', 'dibayar_pada' => now(), 'metode_pembayaran' => null]);

        $this->get('/pembayaran')->assertViewHas('pembayarans', fn ($p) => $p->count() === 0);
    }

    public function test_daftar_transaksi_dibagi_10_per_halaman(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->buatPesanan(['status_pembayaran' => 'Dibayar', 'dibayar_pada' => now()]);
        }

        $this->get('/pembayaran')->assertViewHas('pembayarans', fn ($p) => $p->count() === 10 && $p->total() === 11);
    }

    public function test_tanggal_filter_tidak_valid_ditolak(): void
    {
        $this->get('/pembayaran?tanggal=bukan-tanggal')->assertSessionHasErrors('tanggal');
    }





    public function test_tambah_pembayaran_manual_sudah_dihapus_dari_aplikasi(): void
    {
        $pesanan = $this->buatPesanan(['metode_pembayaran' => null]);

        // Halaman form tidak ada lagi (jatuh ke route show dengan id "create" -> 404).
        $this->get('/pembayaran/create')->assertNotFound();

        // Endpoint simpan tidak ada lagi: hanya GET yang terdaftar di /pembayaran.
        $this->post('/pembayaran', [
            'pesanan_id' => $pesanan->id_pesanan, 'metode_pembayaran' => 'Cash', 'status_pembayaran' => 'Dibayar',
        ])->assertStatus(405);

        $this->assertNull($pesanan->fresh()->metode_pembayaran);
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('pembayaran.create'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('pembayaran.store'));
    }

    public function test_detail_pembayaran_tampil_dan_404_jika_tidak_ada(): void
    {
        $produk = $this->buatProduk();
        $pesanan = $this->buatPesanan([], [['product_id' => $produk->id]]);

        $this->get("/pembayaran/{$pesanan->id_pesanan}")
            ->assertOk()
            ->assertViewIs('pembayaran.show')
            ->assertViewHas('pembayaran', fn ($p) => $p->id_pesanan === $pesanan->id_pesanan);

        $this->get('/pembayaran/9999')->assertNotFound();
    }

    public function test_form_edit_pembayaran_tampil(): void
    {
        $pesanan = $this->buatPesanan();

        $this->get("/pembayaran/{$pesanan->id_pesanan}/edit")->assertOk()->assertViewIs('pembayaran.edit');
    }

    public function test_ubah_pembayaran_ke_dibayar_lalu_ke_gagal(): void
    {
        $pesanan = $this->buatPesanan();

        $this->put("/pembayaran/{$pesanan->id_pesanan}", ['metode_pembayaran' => 'Cash', 'status_pembayaran' => 'Dibayar'])
            ->assertRedirect(route('pembayaran.index'))
            ->assertSessionHas('success', 'Data pembayaran berhasil diperbarui.');

        $this->assertNotNull($pesanan->fresh()->dibayar_pada);

        $this->put("/pembayaran/{$pesanan->id_pesanan}", ['metode_pembayaran' => 'Cash', 'status_pembayaran' => 'Gagal']);

        $this->assertSame('Gagal', $pesanan->fresh()->status_pembayaran);
        $this->assertNull($pesanan->fresh()->dibayar_pada);
    }

    public function test_ubah_pembayaran_validasi(): void
    {
        $pesanan = $this->buatPesanan();

        $this->put("/pembayaran/{$pesanan->id_pesanan}", ['metode_pembayaran' => 'X', 'status_pembayaran' => 'Y'])
            ->assertSessionHasErrors(['metode_pembayaran', 'status_pembayaran']);
    }

    public function test_hapus_pembayaran_mereset_data_pembayaran_tetapi_pesanan_tetap_ada(): void
    {
        $pesanan = $this->buatPesanan([
            'metode_pembayaran' => 'Midtrans', 'status_pembayaran' => 'Dibayar',
            'dibayar_pada' => now(), 'snap_token' => 'tok-123',
        ]);

        $this->delete("/pembayaran/{$pesanan->id_pesanan}")
            ->assertRedirect(route('pembayaran.index'))
            ->assertSessionHas('success', 'Data pembayaran berhasil dihapus.');

        $pesanan->refresh();

        $this->assertNull($pesanan->metode_pembayaran);
        $this->assertSame('Belum Dibayar', $pesanan->status_pembayaran);
        $this->assertNull($pesanan->dibayar_pada);
        $this->assertNull($pesanan->snap_token);
    }

    public function test_hapus_pembayaran_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->delete('/pembayaran/9999')->assertNotFound();
    }
}
