<?php

namespace Tests\Feature;

use App\Models\Topping;
use Tests\DatabaseTestCase;

/**
 * Fitur: kelola topping dan penandaan "Sold Out" (ToppingController).
 */
class ToppingTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->masukSebagaiAdmin();
    }

    public function test_daftar_topping_diurutkan_berdasarkan_nama(): void
    {
        Topping::create(['nama' => 'Sosis', 'harga' => 5000]);
        Topping::create(['nama' => 'Beef', 'harga' => 8000]);

        $this->get('/toppings')
            ->assertOk()
            ->assertViewIs('toppings.index')
            ->assertViewHas('toppings', fn ($t) => $t->pluck('nama')->all() === ['Beef', 'Sosis']);
    }

    public function test_tambah_topping_berhasil(): void
    {
        $this->post('/toppings', ['nama' => 'Extra Keju', 'harga' => 7000])
            ->assertRedirect(route('toppings.index'))
            ->assertSessionHas('success', 'Topping berhasil ditambahkan!');

        $topping = Topping::where('nama', 'Extra Keju')->firstOrFail();

        $this->assertEquals(7000, $topping->harga);
        $this->assertFalse($topping->sold_out, 'Topping baru harus tersedia (bukan Sold Out).');
    }

    public function test_tambah_topping_harga_nol_diperbolehkan(): void
    {
        $this->post('/toppings', ['nama' => 'Saus Gratis', 'harga' => 0])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('toppings', ['nama' => 'Saus Gratis']);
    }

    public function test_tambah_topping_validasi(): void
    {
        $this->post('/toppings', ['nama' => '', 'harga' => ''])->assertSessionHasErrors(['nama', 'harga']);
        $this->post('/toppings', ['nama' => 'X', 'harga' => 'mahal'])->assertSessionHasErrors('harga');
        $this->post('/toppings', ['nama' => 'X', 'harga' => -5])->assertSessionHasErrors('harga');
        $this->post('/toppings', ['nama' => str_repeat('a', 101), 'harga' => 1])->assertSessionHasErrors('nama');

        $this->assertDatabaseCount('toppings', 0);
    }

    public function test_form_edit_topping_tampil(): void
    {
        $topping = Topping::create(['nama' => 'Beef', 'harga' => 8000]);

        $this->get("/toppings/{$topping->id}/edit")
            ->assertOk()
            ->assertViewIs('toppings.edit')
            ->assertViewHas('topping', fn ($t) => $t->id === $topping->id);
    }

    public function test_ubah_topping_berhasil(): void
    {
        $topping = Topping::create(['nama' => 'Beef', 'harga' => 8000]);

        $this->put("/toppings/{$topping->id}", ['nama' => 'Beef Premium', 'harga' => 12000])
            ->assertRedirect(route('toppings.index'))
            ->assertSessionHas('success', 'Topping berhasil diperbarui!');

        $topping->refresh();

        $this->assertSame('Beef Premium', $topping->nama);
        $this->assertEquals(12000, $topping->harga);
    }

    public function test_ubah_topping_mengikuti_checkbox_sold_out(): void
    {
        $topping = Topping::create(['nama' => 'Beef', 'harga' => 8000]);

        $this->put("/toppings/{$topping->id}", ['nama' => 'Beef', 'harga' => 8000, 'sold_out' => '1']);
        $this->assertTrue($topping->fresh()->sold_out);

        // Checkbox tidak dicentang -> tidak terkirim -> kembali tersedia.
        $this->put("/toppings/{$topping->id}", ['nama' => 'Beef', 'harga' => 8000]);
        $this->assertFalse($topping->fresh()->sold_out);
    }

    public function test_ubah_topping_validasi_gagal_tidak_mengubah_data(): void
    {
        $topping = Topping::create(['nama' => 'Beef', 'harga' => 8000]);

        $this->put("/toppings/{$topping->id}", ['nama' => '', 'harga' => -1])
            ->assertSessionHasErrors(['nama', 'harga']);

        $this->assertSame('Beef', $topping->fresh()->nama);
    }

    public function test_tombol_sold_out_membalik_status_topping_dua_arah(): void
    {
        $topping = Topping::create(['nama' => 'Beef', 'harga' => 8000]);

        $this->patch("/toppings/{$topping->id}/sold-out")
            ->assertRedirect(route('toppings.index'))
            ->assertSessionHas('success', 'Beef ditandai Sold Out.');
        $this->assertTrue($topping->fresh()->sold_out);

        $this->patch("/toppings/{$topping->id}/sold-out")
            ->assertSessionHas('success', 'Beef tersedia kembali.');
        $this->assertFalse($topping->fresh()->sold_out);
    }

    public function test_hapus_topping_berhasil(): void
    {
        $topping = Topping::create(['nama' => 'Beef', 'harga' => 8000]);

        $this->delete("/toppings/{$topping->id}")
            ->assertRedirect(route('toppings.index'))
            ->assertSessionHas('success', 'Topping berhasil dihapus!');

        $this->assertDatabaseMissing('toppings', ['id' => $topping->id]);
    }

    public function test_topping_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->get('/toppings/999/edit')->assertNotFound();
        $this->patch('/toppings/999/sold-out')->assertNotFound();
        $this->delete('/toppings/999')->assertNotFound();
    }
}
