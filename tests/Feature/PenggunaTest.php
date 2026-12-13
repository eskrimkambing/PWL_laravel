<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Pembeli;
use Illuminate\Support\Facades\Hash;
use Tests\DatabaseTestCase;

/**
 * Fitur: kelola pengguna (admin + pembeli dalam satu menu) - PenggunaController.
 */
class PenggunaTest extends DatabaseTestCase
{
    private Admin $adminLogin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminLogin = $this->masukSebagaiAdmin(['email' => 'saya@mozza.test']);
    }

    public function test_daftar_pengguna_memuat_admin_dan_pembeli(): void
    {
        $this->buatPembeli(['email' => 'pembeli1@mozza.test']);

        $this->get('/pengguna')
            ->assertOk()
            ->assertViewIs('pengguna.index')
            ->assertViewHas('admins', fn ($a) => $a->count() === 1)
            ->assertViewHas('pembelis', fn ($p) => $p->count() === 1);
    }

    public function test_form_tambah_pengguna_tampil(): void
    {
        $this->get('/pengguna/create')->assertOk()->assertViewIs('pengguna.create');
    }

    public function test_tambah_pengguna_admin_berhasil_dengan_password_ter_hash(): void
    {
        $this->post('/pengguna', [
            'role' => 'admin', 'email' => 'admin2@mozza.test', 'password' => 'rahasia123', 'nama' => 'Admin Dua',
        ])
            ->assertRedirect(route('pengguna.index'))
            ->assertSessionHas('sukses', 'Pengguna berhasil ditambahkan');

        $admin = Admin::where('email', 'admin2@mozza.test')->firstOrFail();

        $this->assertSame('Admin Dua', $admin->nama);
        $this->assertTrue(Hash::check('rahasia123', $admin->password));
    }

    public function test_tambah_pengguna_pembeli_menyimpan_data_profil(): void
    {
        $this->post('/pengguna', [
            'role' => 'pembeli', 'email' => 'budi@mozza.test', 'password' => 'rahasia123',
            'nama' => 'Budi', 'no_telp' => '081200000001', 'alamat' => 'Jl. Melati 5',
        ])->assertRedirect(route('pengguna.index'));

        $this->assertDatabaseHas('pembeli', [
            'email' => 'budi@mozza.test', 'nama' => 'Budi', 'no_telp' => '081200000001', 'alamat' => 'Jl. Melati 5',
        ]);
        $this->assertTrue(Hash::check('rahasia123', Pembeli::where('email', 'budi@mozza.test')->value('password')));
    }

    public function test_tambah_pengguna_validasi(): void
    {
        $this->post('/pengguna', [])->assertSessionHasErrors(['role', 'email', 'password']);

        $this->post('/pengguna', ['role' => 'superadmin', 'email' => 'a@b.test', 'password' => 'rahasia123'])
            ->assertSessionHasErrors('role');

        $this->post('/pengguna', ['role' => 'admin', 'email' => 'bukan-email', 'password' => 'rahasia123'])
            ->assertSessionHasErrors('email');

        $this->post('/pengguna', ['role' => 'admin', 'email' => 'a@b.test', 'password' => '123'])
            ->assertSessionHasErrors('password');

        $this->post('/pengguna', ['role' => 'pembeli', 'email' => 'a@b.test', 'password' => 'rahasia123', 'no_telp' => str_repeat('1', 21)])
            ->assertSessionHasErrors('no_telp');
    }

    public function test_email_tidak_boleh_kembar_lintas_admin_dan_pembeli(): void
    {
        $this->buatPembeli(['email' => 'dobel@mozza.test']);

        $this->post('/pengguna', ['role' => 'admin', 'email' => 'dobel@mozza.test', 'password' => 'rahasia123'])
            ->assertSessionHasErrors('email');

        $this->post('/pengguna', ['role' => 'pembeli', 'email' => 'saya@mozza.test', 'password' => 'rahasia123'])
            ->assertSessionHasErrors('email');
    }

    public function test_form_edit_pengguna_tampil_untuk_admin_dan_pembeli(): void
    {
        $pembeli = $this->buatPembeli();

        $this->get("/pengguna/admin/{$this->adminLogin->id_admin}/edit")
            ->assertOk()->assertViewIs('pengguna.edit')->assertViewHas('role', 'admin');

        $this->get("/pengguna/pembeli/{$pembeli->id_pembeli}/edit")
            ->assertOk()->assertViewHas('role', 'pembeli');
    }

    public function test_form_edit_pengguna_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->get('/pengguna/pembeli/999/edit')->assertNotFound();
        $this->get('/pengguna/admin/999/edit')->assertNotFound();
    }

    public function test_ubah_pembeli_tanpa_password_mempertahankan_password_lama(): void
    {
        $pembeli = $this->buatPembeli();
        $hashLama = $pembeli->password;

        $this->put("/pengguna/pembeli/{$pembeli->id_pembeli}", [
            'email' => 'baru@mozza.test', 'nama' => 'Nama Baru', 'no_telp' => '081299990000', 'alamat' => 'Alamat Baru',
        ])
            ->assertRedirect(route('pengguna.index'))
            ->assertSessionHas('sukses', 'Data pengguna diperbarui');

        $pembeli->refresh();

        $this->assertSame('baru@mozza.test', $pembeli->email);
        $this->assertSame('Nama Baru', $pembeli->nama);
        $this->assertSame('081299990000', $pembeli->no_telp);
        $this->assertSame($hashLama, $pembeli->password);
    }

    public function test_ubah_pembeli_dengan_password_baru_menyimpan_hash_baru(): void
    {
        $pembeli = $this->buatPembeli();

        $this->put("/pengguna/pembeli/{$pembeli->id_pembeli}", [
            'email' => $pembeli->email, 'password' => 'passwordbaru',
        ]);

        $this->assertTrue(Hash::check('passwordbaru', $pembeli->fresh()->password));
    }

    public function test_ubah_admin_mengubah_email_dan_nama(): void
    {
        $this->put("/pengguna/admin/{$this->adminLogin->id_admin}", ['email' => 'saya-baru@mozza.test', 'nama' => 'Nama Admin'])
            ->assertRedirect(route('pengguna.index'));

        $this->assertDatabaseHas('admin', ['id_admin' => $this->adminLogin->id_admin, 'email' => 'saya-baru@mozza.test', 'nama' => 'Nama Admin']);
    }

    public function test_ubah_pengguna_dengan_email_sendiri_tidak_dianggap_kembar(): void
    {
        $pembeli = $this->buatPembeli(['email' => 'tetap@mozza.test']);

        $this->put("/pengguna/pembeli/{$pembeli->id_pembeli}", ['email' => 'tetap@mozza.test'])
            ->assertSessionHasNoErrors();
    }

    public function test_ubah_pengguna_ke_email_milik_orang_lain_ditolak(): void
    {
        $pembeli = $this->buatPembeli();

        $this->put("/pengguna/pembeli/{$pembeli->id_pembeli}", ['email' => 'saya@mozza.test'])
            ->assertSessionHasErrors('email');
    }

    public function test_ubah_pengguna_validasi_password_minimal_enam(): void
    {
        $pembeli = $this->buatPembeli();

        $this->put("/pengguna/pembeli/{$pembeli->id_pembeli}", ['email' => $pembeli->email, 'password' => '123'])
            ->assertSessionHasErrors('password');
    }

    public function test_hapus_pembeli_berhasil(): void
    {
        $pembeli = $this->buatPembeli();

        $this->delete("/pengguna/pembeli/{$pembeli->id_pembeli}")
            ->assertRedirect(route('pengguna.index'))
            ->assertSessionHas('sukses', 'Pengguna dihapus');

        $this->assertDatabaseMissing('pembeli', ['id_pembeli' => $pembeli->id_pembeli]);
    }

    public function test_hapus_admin_lain_berhasil(): void
    {
        $adminLain = $this->buatAdmin();

        $this->delete("/pengguna/admin/{$adminLain->id_admin}")->assertSessionHas('sukses');

        $this->assertDatabaseMissing('admin', ['id_admin' => $adminLain->id_admin]);
    }

    public function test_admin_tidak_bisa_menghapus_akunnya_sendiri(): void
    {
        $this->delete("/pengguna/admin/{$this->adminLogin->id_admin}")
            ->assertRedirect(route('pengguna.index'))
            ->assertSessionHas('error', 'Tidak bisa menghapus akun admin yang sedang login.');

        $this->assertDatabaseHas('admin', ['id_admin' => $this->adminLogin->id_admin]);
    }

    public function test_hapus_pengguna_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->delete('/pengguna/pembeli/999')->assertNotFound();
    }
}
