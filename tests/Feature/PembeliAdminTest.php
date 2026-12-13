<?php

namespace Tests\Feature;

use App\Models\Pembeli;
use Illuminate\Support\Facades\Hash;
use Tests\DatabaseTestCase;

/**
 * Fitur: kelola data pembeli oleh admin (PembeliController).
 */
class PembeliAdminTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->masukSebagaiAdmin();
    }

    private function dataPembeli(array $timpa = []): array
    {
        return array_merge([
            'nama' => 'Siti', 'email' => 'siti@mozza.test', 'password' => 'rahasia123',
            'no_telp' => '081211112222', 'alamat' => 'Jl. Kenanga 3',
        ], $timpa);
    }

    public function test_daftar_pembeli_terbaru_di_atas(): void
    {
        $lama = $this->buatPembeli(['email' => 'lama@mozza.test']);
        $baru = $this->buatPembeli(['email' => 'baru@mozza.test']);

        $this->get('/pembelis')
            ->assertOk()
            ->assertViewIs('pembelis.index')
            ->assertViewHas('pembelis', fn ($p) => $p->first()->id_pembeli === $baru->id_pembeli);
    }

    public function test_form_tambah_pembeli_tampil(): void
    {
        $this->get('/pembelis/create')->assertOk()->assertViewIs('pembelis.create');
    }

    public function test_tambah_pembeli_berhasil_dengan_password_ter_hash(): void
    {
        $this->post('/pembelis', $this->dataPembeli())
            ->assertRedirect(route('pembelis.index'))
            ->assertSessionHas('success', 'Data pembeli berhasil ditambahkan.');

        $pembeli = Pembeli::where('email', 'siti@mozza.test')->firstOrFail();

        $this->assertSame('Siti', $pembeli->nama);
        $this->assertTrue(Hash::check('rahasia123', $pembeli->password));
    }

    public function test_tambah_pembeli_validasi(): void
    {
        $this->post('/pembelis', [])->assertSessionHasErrors(['nama', 'email', 'password']);
        $this->post('/pembelis', $this->dataPembeli(['email' => 'salah']))->assertSessionHasErrors('email');
        $this->post('/pembelis', $this->dataPembeli(['password' => '123']))->assertSessionHasErrors('password');
        $this->post('/pembelis', $this->dataPembeli(['no_telp' => str_repeat('0', 21)]))->assertSessionHasErrors('no_telp');

        $this->assertDatabaseCount('pembeli', 0);
    }

    public function test_tambah_pembeli_email_tidak_boleh_kembar_dengan_pembeli_maupun_admin(): void
    {
        $this->buatPembeli(['email' => 'siti@mozza.test']);
        $this->buatAdmin(['email' => 'admin@mozza.test']);

        $this->post('/pembelis', $this->dataPembeli())->assertSessionHasErrors('email');
        $this->post('/pembelis', $this->dataPembeli(['email' => 'admin@mozza.test']))->assertSessionHasErrors('email');
    }

    public function test_detail_pembeli_bisa_dibuka_dan_404_jika_tidak_ada(): void
    {
        $pembeli = $this->buatPembeli();

        $this->get("/pembelis/{$pembeli->id_pembeli}")->assertOk();
        $this->get('/pembelis/999')->assertNotFound();
    }

    public function test_form_edit_pembeli_tampil(): void
    {
        $pembeli = $this->buatPembeli();

        $this->get("/pembelis/{$pembeli->id_pembeli}/edit")
            ->assertOk()
            ->assertViewIs('pembelis.edit')
            ->assertViewHas('pembeli', fn ($p) => $p->id_pembeli === $pembeli->id_pembeli);
    }

    public function test_ubah_pembeli_tanpa_password_mempertahankan_password_lama(): void
    {
        $pembeli = $this->buatPembeli();
        $hashLama = $pembeli->password;

        $this->put("/pembelis/{$pembeli->id_pembeli}", $this->dataPembeli(['password' => null]))
            ->assertRedirect(route('pembelis.index'))
            ->assertSessionHas('success', 'Data pembeli berhasil diperbarui.');

        $pembeli->refresh();

        $this->assertSame('Siti', $pembeli->nama);
        $this->assertSame($hashLama, $pembeli->password);
    }

    public function test_ubah_pembeli_dengan_password_baru(): void
    {
        $pembeli = $this->buatPembeli();

        $this->put("/pembelis/{$pembeli->id_pembeli}", $this->dataPembeli(['password' => 'baru-banget']));

        $this->assertTrue(Hash::check('baru-banget', $pembeli->fresh()->password));
    }

    public function test_ubah_pembeli_boleh_memakai_email_sendiri_tetapi_tidak_email_orang_lain(): void
    {
        $a = $this->buatPembeli(['email' => 'a@mozza.test']);
        $this->buatPembeli(['email' => 'b@mozza.test']);

        $this->put("/pembelis/{$a->id_pembeli}", $this->dataPembeli(['email' => 'a@mozza.test']))
            ->assertSessionHasNoErrors();

        $this->put("/pembelis/{$a->id_pembeli}", $this->dataPembeli(['email' => 'b@mozza.test']))
            ->assertSessionHasErrors('email');
    }

    public function test_ubah_pembeli_tidak_boleh_memakai_email_admin(): void
    {
        $this->buatAdmin(['email' => 'admin@mozza.test']);
        $pembeli = $this->buatPembeli();

        $this->put("/pembelis/{$pembeli->id_pembeli}", $this->dataPembeli(['email' => 'admin@mozza.test']))
            ->assertSessionHasErrors('email');
    }

    public function test_hapus_pembeli_berhasil(): void
    {
        $pembeli = $this->buatPembeli();

        $this->delete("/pembelis/{$pembeli->id_pembeli}")
            ->assertRedirect(route('pembelis.index'))
            ->assertSessionHas('success', 'Data pembeli berhasil dihapus.');

        $this->assertDatabaseMissing('pembeli', ['id_pembeli' => $pembeli->id_pembeli]);
    }

    public function test_hapus_pembeli_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->delete('/pembelis/999')->assertNotFound();
    }
}
