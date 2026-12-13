<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Tests\DatabaseTestCase;

/**
 * Fitur: kelola produk beserta ukuran/harga dan gambar (ProductController).
 */
class ProdukTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->masukSebagaiAdmin();
    }

    private function dataProduk(array $timpa = []): array
    {
        return array_merge([
            'nama'      => 'Original Mozza',
            'kategori'  => 'Pizza',
            'portion'   => '1 orang',
            'deskripsi' => 'Keju mozzarella melimpah',
            'sizes'     => [
                ['nama' => 'Medium', 'harga' => 60000],
                ['nama' => 'Small', 'harga' => 45000],
                ['nama' => 'Large', 'harga' => 75000],
            ],
        ], $timpa);
    }

    // ---------------- Tampilan ----------------

    public function test_daftar_produk_menampilkan_produk_dan_ukurannya(): void
    {
        $this->buatProduk(['nama' => 'Cheese Volcano'], [['Small', 40000]]);

        $this->get('/products')
            ->assertOk()
            ->assertViewIs('products.index')
            ->assertViewHas('products', fn ($p) => $p->count() === 1 && $p->first()->relationLoaded('sizes'))
            ->assertSee('Cheese Volcano');
    }

    public function test_form_tambah_produk_membawa_daftar_kategori(): void
    {
        Kategori::create(['nama_kategori' => 'Pizza']);

        $this->get('/products/create')
            ->assertOk()
            ->assertViewIs('products.create')
            ->assertViewHas('kategoris', fn ($k) => $k->count() === 1);
    }

    public function test_form_edit_produk_tampil(): void
    {
        $produk = $this->buatProduk([], [['Small', 40000]]);

        $this->get("/products/{$produk->id}/edit")
            ->assertOk()
            ->assertViewIs('products.edit')
            ->assertViewHas('product', fn ($p) => $p->id === $produk->id);
    }

    public function test_form_edit_produk_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->get('/products/999/edit')->assertNotFound();
    }

    public function test_halaman_produk_untuk_pembeli_menampilkan_stok_tersisa(): void
    {
        $produk = $this->buatProduk(['nama' => 'Long Pizza'], [], 7);

        $this->withSession(['role' => 'pembeli', 'user_id' => $this->buatPembeli()->id_pembeli]);

        $this->get('/pembeli/products')
            ->assertOk()
            ->assertViewIs('pembelis.products')
            ->assertViewHas('products', fn ($p) => (int) $p->firstWhere('id', $produk->id)->stok_tersisa === 7);
    }

    // ---------------- Tambah ----------------

    public function test_tambah_produk_berhasil_dengan_ukuran(): void
    {
        $this->post('/products', $this->dataProduk())
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('success', 'Produk berhasil ditambahkan ke database!');

        $produk = Product::where('nama', 'Original Mozza')->firstOrFail();

        $this->assertSame('Pizza', $produk->kategori);
        $this->assertCount(3, $produk->sizes);
    }

    public function test_harga_produk_otomatis_harga_ukuran_terendah(): void
    {
        $this->post('/products', $this->dataProduk());

        $this->assertEquals(45000, Product::where('nama', 'Original Mozza')->first()->price);
    }

    public function test_urutan_ukuran_mengikuti_urutan_input_form(): void
    {
        $this->post('/products', $this->dataProduk());

        $produk = Product::where('nama', 'Original Mozza')->first();

        $this->assertSame(['Medium', 'Small', 'Large'], $produk->sizes->pluck('nama')->all());
        $this->assertSame([0, 1, 2], $produk->sizes->pluck('urutan')->all());
    }

    public function test_portion_boleh_kosong_dan_disimpan_sebagai_string_kosong(): void
    {
        $this->post('/products', $this->dataProduk(['portion' => null]))->assertSessionHasNoErrors();

        $this->assertSame('', Product::first()->portion);
    }

    public function test_tambah_produk_tanpa_gambar_membiarkan_kolom_gambar_kosong(): void
    {
        $this->post('/products', $this->dataProduk());

        $this->assertNull(Product::first()->image);
    }

    public function test_tambah_produk_dengan_gambar_disimpan_sebagai_base64(): void
    {
        $file = UploadedFile::fake()->createWithContent('pizza.png', $this->isiPng());

        $this->post('/products', $this->dataProduk(['image' => $file]))->assertSessionHasNoErrors();

        $image = Product::first()->image;

        $this->assertStringStartsWith('data:image/png;base64,', $image);
        $this->assertSame($this->isiPng(), base64_decode(substr($image, strlen('data:image/png;base64,'))));
    }

    public function test_tambah_produk_file_bukan_gambar_ditolak(): void
    {
        $file = UploadedFile::fake()->createWithContent('dokumen.pdf', '%PDF-1.4 bukan gambar');

        $this->post('/products', $this->dataProduk(['image' => $file]))->assertSessionHasErrors('image');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_tambah_produk_nama_dan_kategori_wajib_diisi(): void
    {
        $this->post('/products', $this->dataProduk(['nama' => '', 'kategori' => '']))
            ->assertSessionHasErrors(['nama', 'kategori']);
    }

    public function test_tambah_produk_minimal_satu_ukuran(): void
    {
        $this->post('/products', $this->dataProduk(['sizes' => []]))->assertSessionHasErrors('sizes');

        $payload = $this->dataProduk();
        unset($payload['sizes']);

        $this->post('/products', $payload)
            ->assertSessionHasErrors(['sizes' => 'Tambahkan minimal satu ukuran beserta harganya.']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_tambah_produk_nama_ukuran_dan_harga_wajib_diisi(): void
    {
        $this->post('/products', $this->dataProduk(['sizes' => [['nama' => '', 'harga' => '']]]))
            ->assertSessionHasErrors(['sizes.0.nama', 'sizes.0.harga']);
    }

    public function test_tambah_produk_harga_ukuran_harus_angka_dan_tidak_negatif(): void
    {
        $this->post('/products', $this->dataProduk(['sizes' => [['nama' => 'S', 'harga' => 'murah']]]))
            ->assertSessionHasErrors(['sizes.0.harga' => 'Harga ukuran harus berupa angka.']);

        $this->post('/products', $this->dataProduk(['sizes' => [['nama' => 'S', 'harga' => -1]]]))
            ->assertSessionHasErrors('sizes.0.harga');
    }

    public function test_produk_gagal_disimpan_tidak_meninggalkan_data_setengah_jadi(): void
    {
        $this->post('/products', $this->dataProduk(['sizes' => [['nama' => 'S', 'harga' => 'x']]]));

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_sizes', 0);
    }

    // ---------------- Ubah ----------------

    public function test_ubah_produk_berhasil_dan_mengganti_seluruh_ukuran(): void
    {
        $produk = $this->buatProduk(['nama' => 'Lama'], [['Small', 10000], ['Large', 20000]]);

        $this->put("/products/{$produk->id}", $this->dataProduk([
            'nama'  => 'Baru',
            'sizes' => [['nama' => 'Jumbo', 'harga' => 90000]],
        ]))
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('success', 'Data produk berhasil diperbarui!');

        $produk->refresh();

        $this->assertSame('Baru', $produk->nama);
        $this->assertEquals(90000, $produk->price);
        $this->assertSame(['Jumbo'], $produk->sizes->pluck('nama')->all());
        $this->assertSame(1, \App\Models\ProductSize::where('product_id', $produk->id)->count());
    }

    public function test_ubah_produk_tanpa_gambar_baru_mempertahankan_gambar_lama(): void
    {
        $produk = $this->buatProduk(['image' => 'data:image/png;base64,GAMBARLAMA']);

        $this->put("/products/{$produk->id}", $this->dataProduk());

        $this->assertSame('data:image/png;base64,GAMBARLAMA', $produk->fresh()->image);
    }

    public function test_ubah_produk_dengan_gambar_baru_menimpa_gambar_lama(): void
    {
        $produk = $this->buatProduk(['image' => 'data:image/png;base64,GAMBARLAMA']);
        $file = UploadedFile::fake()->createWithContent('baru.png', $this->isiPng());

        $this->put("/products/{$produk->id}", $this->dataProduk(['image' => $file]));

        $this->assertStringStartsWith('data:image/png;base64,iVBOR', $produk->fresh()->image);
    }

    public function test_ubah_produk_validasi_gagal_tidak_mengubah_data(): void
    {
        $produk = $this->buatProduk(['nama' => 'Tetap'], [['Small', 10000]]);

        $this->put("/products/{$produk->id}", $this->dataProduk(['nama' => '', 'sizes' => []]))
            ->assertSessionHasErrors(['nama', 'sizes']);

        $this->assertSame('Tetap', $produk->fresh()->nama);
        $this->assertSame(1, $produk->sizes()->count());
    }

    public function test_ubah_produk_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->put('/products/999', $this->dataProduk())->assertNotFound();
    }

    // ---------------- Hapus ----------------

    public function test_hapus_produk_berhasil(): void
    {
        $produk = $this->buatProduk();

        $this->delete("/products/{$produk->id}")
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('success', 'Produk berhasil dihapus!');

        $this->assertDatabaseMissing('products', ['id' => $produk->id]);
    }

    public function test_hapus_produk_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->delete('/products/999')->assertNotFound();
    }
}
