<?php

namespace Tests\Feature;

use App\Models\Stok;
use Tests\DatabaseTestCase;

/**
 * Fitur: kelola stok produk (StokController) dan aturan "Sold Out" (Product).
 */
class StokTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->masukSebagaiAdmin();
    }

    private function dataStok(int $productId, array $timpa = []): array
    {
        return array_merge([
            'product_id'   => $productId,
            'tanggal_stok' => '2026-12-01',
            'jumlah_stok'  => 25,
            'status_stok'  => 'Tersedia',
        ], $timpa);
    }

    // ---------------- Tampilan ----------------

    public function test_daftar_stok_menjumlahkan_stok_per_produk(): void
    {
        $a = $this->buatProduk(['nama' => 'Pizza A']);
        $b = $this->buatProduk(['nama' => 'Pizza B']);

        $this->tambahStok($a, 20);
        $this->tambahStok($a, -5, 'Terjual');
        $this->tambahStok($b, 10);

        $this->get('/stoks')
            ->assertOk()
            ->assertViewIs('stoks.index')
            ->assertViewHas('totalProduk', 2)
            ->assertViewHas('totalStok', 25)
            ->assertViewHas('products', fn ($p) => (int) $p->firstWhere('id', $a->id)->total_stok === 15);
    }

    public function test_form_tambah_dan_edit_stok_tampil(): void
    {
        $produk = $this->buatProduk();
        $stok = $this->tambahStok($produk, 5);

        $this->get('/stoks/create')->assertOk()->assertViewIs('stoks.create');

        $this->get("/stoks/{$stok->id_stok}/edit")
            ->assertOk()
            ->assertViewIs('stoks.edit')
            ->assertViewHas('stok', fn ($s) => $s->id_stok === $stok->id_stok);
    }

    public function test_form_edit_stok_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->get('/stoks/999/edit')->assertNotFound();
    }

    // ---------------- Tambah ----------------

    public function test_tambah_stok_berhasil(): void
    {
        $produk = $this->buatProduk();

        $this->post('/stoks', $this->dataStok($produk->id))
            ->assertRedirect(route('stoks.index'))
            ->assertSessionHas('success', 'Data stok berhasil ditambahkan!');

        $this->assertSame(25, $this->stokProduk($produk));
    }

    public function test_tambah_stok_validasi(): void
    {
        $produk = $this->buatProduk();

        $this->post('/stoks', [])->assertSessionHasErrors(['product_id', 'tanggal_stok', 'jumlah_stok', 'status_stok']);
        $this->post('/stoks', $this->dataStok(999))->assertSessionHasErrors('product_id');
        $this->post('/stoks', $this->dataStok($produk->id, ['tanggal_stok' => 'kemarin']))->assertSessionHasErrors('tanggal_stok');
        $this->post('/stoks', $this->dataStok($produk->id, ['jumlah_stok' => -1]))->assertSessionHasErrors('jumlah_stok');
        $this->post('/stoks', $this->dataStok($produk->id, ['jumlah_stok' => 1.5]))->assertSessionHasErrors('jumlah_stok');
        $this->post('/stoks', $this->dataStok($produk->id, ['status_stok' => str_repeat('a', 51)]))->assertSessionHasErrors('status_stok');

        $this->assertDatabaseCount('stoks', 0);
    }

    public function test_tambah_stok_jumlah_nol_diperbolehkan(): void
    {
        $produk = $this->buatProduk();

        $this->post('/stoks', $this->dataStok($produk->id, ['jumlah_stok' => 0]))->assertSessionHasNoErrors();
    }

    // ---------------- Ubah / hapus ----------------

    public function test_ubah_stok_berhasil(): void
    {
        $produk = $this->buatProduk();
        $stok = $this->tambahStok($produk, 5);

        $this->put("/stoks/{$stok->id_stok}", $this->dataStok($produk->id, ['jumlah_stok' => 40, 'status_stok' => 'Restok']))
            ->assertRedirect(route('stoks.index'))
            ->assertSessionHas('success', 'Data stok berhasil diperbarui!');

        $this->assertDatabaseHas('stoks', ['id_stok' => $stok->id_stok, 'jumlah_stok' => 40, 'status_stok' => 'Restok']);
    }

    public function test_ubah_stok_validasi_gagal_tidak_mengubah_data(): void
    {
        $produk = $this->buatProduk();
        $stok = $this->tambahStok($produk, 5);

        $this->put("/stoks/{$stok->id_stok}", $this->dataStok($produk->id, ['jumlah_stok' => -9]))
            ->assertSessionHasErrors('jumlah_stok');

        $this->assertSame(5, $stok->fresh()->jumlah_stok);
    }

    public function test_hapus_stok_berhasil(): void
    {
        $stok = $this->tambahStok($this->buatProduk(), 5);

        $this->delete("/stoks/{$stok->id_stok}")
            ->assertRedirect(route('stoks.index'))
            ->assertSessionHas('success', 'Data stok berhasil dihapus!');

        $this->assertDatabaseMissing('stoks', ['id_stok' => $stok->id_stok]);
    }

    // ---------------- Atur stok (koreksi) ----------------

    public function test_atur_stok_naik_mencatat_selisih_sebagai_koreksi(): void
    {
        $produk = $this->buatProduk(['nama' => 'Cheese Volcano'], [], 10);

        $this->put("/stoks/produk/{$produk->id}", ['stok_baru' => 25])
            ->assertRedirect(route('stoks.index'))
            ->assertSessionHas('success', 'Stok Cheese Volcano diatur menjadi 25.');

        $this->assertSame(25, $this->stokProduk($produk));
        $this->assertDatabaseHas('stoks', [
            'product_id'  => $produk->id,
            'jumlah_stok' => 15,
            'status_stok' => 'Koreksi',
        ]);
    }

    public function test_atur_stok_turun_mencatat_koreksi_negatif(): void
    {
        $produk = $this->buatProduk([], [], 30);

        $this->put("/stoks/produk/{$produk->id}", ['stok_baru' => 12]);

        $this->assertSame(12, $this->stokProduk($produk));
        $this->assertDatabaseHas('stoks', ['product_id' => $produk->id, 'jumlah_stok' => -18, 'status_stok' => 'Koreksi']);
    }

    public function test_atur_stok_ke_angka_yang_sama_tidak_menambah_baris(): void
    {
        $produk = $this->buatProduk([], [], 10);

        $this->put("/stoks/produk/{$produk->id}", ['stok_baru' => 10])->assertSessionHasNoErrors();

        $this->assertSame(1, Stok::where('product_id', $produk->id)->count());
    }

    public function test_atur_stok_ke_nol_membuat_produk_sold_out(): void
    {
        $produk = $this->buatProduk([], [], 10);

        $this->put("/stoks/produk/{$produk->id}", ['stok_baru' => 0]);

        $this->assertSame(0, $this->stokProduk($produk));
        $this->assertTrue($produk->fresh()->isSoldOut());
    }

    public function test_atur_stok_produk_tanpa_riwayat_stok(): void
    {
        $produk = $this->buatProduk();

        $this->put("/stoks/produk/{$produk->id}", ['stok_baru' => 8]);

        $this->assertSame(8, $this->stokProduk($produk));
    }

    public function test_atur_stok_validasi(): void
    {
        $produk = $this->buatProduk([], [], 10);

        $this->put("/stoks/produk/{$produk->id}", [])->assertSessionHasErrors('stok_baru');
        $this->put("/stoks/produk/{$produk->id}", ['stok_baru' => -1])->assertSessionHasErrors('stok_baru');
        $this->put("/stoks/produk/{$produk->id}", ['stok_baru' => 100001])->assertSessionHasErrors('stok_baru');
        $this->put("/stoks/produk/{$produk->id}", ['stok_baru' => 'banyak'])->assertSessionHasErrors('stok_baru');
        $this->put("/stoks/produk/{$produk->id}", ['stok_baru' => 100000])->assertSessionHasNoErrors();

        $this->assertSame(100000, $this->stokProduk($produk));
    }

    public function test_atur_stok_produk_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->put('/stoks/produk/999', ['stok_baru' => 5])->assertNotFound();
    }

    // ---------------- Aturan Sold Out pada model Product ----------------

    public function test_produk_tanpa_stok_dianggap_sold_out_dan_kembali_tersedia_saat_ditambah(): void
    {
        $produk = $this->buatProduk();

        $this->assertTrue($produk->isSoldOut());

        $this->tambahStok($produk, 3);

        $this->assertFalse($produk->fresh()->isSoldOut());
        $this->assertSame(3, $produk->fresh()->stok_tersisa);
    }

    public function test_stok_tersisa_tidak_pernah_negatif(): void
    {
        $produk = $this->buatProduk([], [], 2);
        $this->tambahStok($produk, -10, 'Koreksi');

        $this->assertSame(0, $produk->fresh()->stok_tersisa);
        $this->assertTrue($produk->fresh()->isSoldOut());
    }

    public function test_scope_with_stok_menghitung_stok_dalam_satu_query(): void
    {
        $produk = $this->buatProduk([], [], 6);

        $hasil = \App\Models\Product::withStok()->find($produk->id);

        $this->assertEquals(6, $hasil->getAttributes()['stok_tersisa']);
        $this->assertSame(6, $hasil->stok_tersisa);
    }

    public function test_is_pizza_tidak_peka_huruf_besar_kecil_dan_spasi(): void
    {
        $this->assertTrue($this->buatProduk(['kategori' => ' PIZZA '])->isPizza());
        $this->assertFalse($this->buatProduk(['kategori' => 'Cemilan'])->isPizza());
    }
}
