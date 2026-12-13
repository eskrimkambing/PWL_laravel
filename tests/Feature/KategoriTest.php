<?php

namespace Tests\Feature;

use App\Models\Kategori;
use Tests\DatabaseTestCase;

/**
 * Fitur: kelola kategori produk (KategoriController).
 */
class KategoriTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->masukSebagaiAdmin();
    }

    public function test_daftar_kategori_menampilkan_semua_kategori(): void
    {
        Kategori::create(['nama_kategori' => 'Pizza']);
        Kategori::create(['nama_kategori' => 'Cemilan']);

        $this->get('/kategoris')
            ->assertOk()
            ->assertViewIs('kategoris.index')
            ->assertViewHas('kategoris', fn ($k) => $k->count() === 2)
            ->assertSee('Pizza')
            ->assertSee('Cemilan');
    }

    public function test_form_tambah_kategori_tampil(): void
    {
        $this->get('/kategoris/create')->assertOk()->assertViewIs('kategoris.create');
    }

    public function test_tambah_kategori_berhasil(): void
    {
        $this->post('/kategoris', ['nama_kategori' => 'Minuman'])
            ->assertRedirect(route('kategoris.index'))
            ->assertSessionHas('success', 'Kategori berhasil ditambahkan!');

        $this->assertDatabaseHas('kategoris', ['nama_kategori' => 'Minuman']);
    }

    public function test_tambah_kategori_nama_wajib_diisi(): void
    {
        $this->post('/kategoris', ['nama_kategori' => ''])->assertSessionHasErrors('nama_kategori');

        $this->assertDatabaseCount('kategoris', 0);
    }

    public function test_tambah_kategori_nama_maksimal_100_karakter(): void
    {
        $this->post('/kategoris', ['nama_kategori' => str_repeat('a', 101)])
            ->assertSessionHasErrors('nama_kategori');

        $this->post('/kategoris', ['nama_kategori' => str_repeat('a', 100)])
            ->assertSessionHasNoErrors();
    }

    public function test_tambah_kategori_nama_tidak_boleh_kembar(): void
    {
        Kategori::create(['nama_kategori' => 'Pizza']);

        $this->post('/kategoris', ['nama_kategori' => 'Pizza'])->assertSessionHasErrors('nama_kategori');

        $this->assertSame(1, Kategori::count());
    }

    public function test_form_edit_kategori_tampil_dengan_data_yang_benar(): void
    {
        $kategori = Kategori::create(['nama_kategori' => 'Pizza']);

        $this->get("/kategoris/{$kategori->id_kategori}/edit")
            ->assertOk()
            ->assertViewIs('kategoris.edit')
            ->assertViewHas('kategori', fn ($k) => $k->id_kategori === $kategori->id_kategori);
    }

    public function test_form_edit_kategori_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->get('/kategoris/999/edit')->assertNotFound();
    }

    public function test_ubah_kategori_berhasil(): void
    {
        $kategori = Kategori::create(['nama_kategori' => 'Pizza']);

        $this->put("/kategoris/{$kategori->id_kategori}", ['nama_kategori' => 'Pizza Besar'])
            ->assertRedirect(route('kategoris.index'))
            ->assertSessionHas('success', 'Kategori berhasil diperbarui!');

        $this->assertDatabaseHas('kategoris', [
            'id_kategori'   => $kategori->id_kategori,
            'nama_kategori' => 'Pizza Besar',
        ]);
    }

    public function test_ubah_kategori_dengan_nama_sendiri_tidak_dianggap_kembar(): void
    {
        $kategori = Kategori::create(['nama_kategori' => 'Pizza']);

        $this->put("/kategoris/{$kategori->id_kategori}", ['nama_kategori' => 'Pizza'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('kategoris.index'));
    }

    public function test_ubah_kategori_ke_nama_milik_kategori_lain_ditolak(): void
    {
        Kategori::create(['nama_kategori' => 'Pizza']);
        $cemilan = Kategori::create(['nama_kategori' => 'Cemilan']);

        $this->put("/kategoris/{$cemilan->id_kategori}", ['nama_kategori' => 'Pizza'])
            ->assertSessionHasErrors('nama_kategori');

        $this->assertDatabaseHas('kategoris', ['id_kategori' => $cemilan->id_kategori, 'nama_kategori' => 'Cemilan']);
    }

    public function test_ubah_kategori_nama_wajib_diisi(): void
    {
        $kategori = Kategori::create(['nama_kategori' => 'Pizza']);

        $this->put("/kategoris/{$kategori->id_kategori}", ['nama_kategori' => ''])
            ->assertSessionHasErrors('nama_kategori');
    }

    public function test_hapus_kategori_berhasil(): void
    {
        $kategori = Kategori::create(['nama_kategori' => 'Pizza']);

        $this->delete("/kategoris/{$kategori->id_kategori}")
            ->assertRedirect(route('kategoris.index'))
            ->assertSessionHas('success', 'Kategori berhasil dihapus!');

        $this->assertDatabaseMissing('kategoris', ['id_kategori' => $kategori->id_kategori]);
    }

    public function test_hapus_kategori_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->delete('/kategoris/999')->assertNotFound();
    }

    public function test_pembeli_bisa_melihat_daftar_kategori_lewat_menu_pembeli(): void
    {
        Kategori::create(['nama_kategori' => 'Pizza']);

        $this->withSession(['role' => 'pembeli', 'user_id' => $this->buatPembeli()->id_pembeli]);

        $this->get('/pembeli/kategoris')->assertOk()->assertViewIs('kategoris.index');
    }
}
