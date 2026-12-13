<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Pembeli;
use Illuminate\Http\UploadedFile;
use Tests\DatabaseTestCase;

/**
 * Fitur: profil pembeli (ProfilController) dan profil admin (ProfilAdminController).
 */
class ProfilTest extends DatabaseTestCase
{
    private function data(array $timpa = []): array
    {
        return array_merge([
            'nama' => 'Budi Baru', 'no_telp' => '081200001111', 'alamat' => 'Jl. Baru 7',
        ], $timpa);
    }

    private function fotoPng(string $nama = 'foto.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nama, $this->isiPng());
    }

    // =====================================================================
    // PROFIL PEMBELI
    // =====================================================================

    public function test_pembeli_melihat_profilnya_dengan_password_disamarkan(): void
    {
        $pembeli = $this->masukSebagaiPembeli();

        $this->get('/profil')
            ->assertOk()
            ->assertViewIs('profil.show')
            ->assertViewHas('pembeli', fn ($p) => $p->id_pembeli === $pembeli->id_pembeli)
            ->assertViewHas('passwordSamar', function ($samar) use ($pembeli) {
                return $samar === substr($pembeli->password, 0, 3) . '********'
                    && !str_contains($samar, substr($pembeli->password, 3, 10));
            });
    }

    public function test_form_edit_profil_tampil(): void
    {
        $this->masukSebagaiPembeli();

        $this->get('/profil/edit')->assertOk()->assertViewIs('profil.edit');
    }

    public function test_ubah_profil_berhasil(): void
    {
        $pembeli = $this->masukSebagaiPembeli();

        $this->put('/profil', $this->data())
            ->assertRedirect(route('profil.show'))
            ->assertSessionHas('sukses', 'Data berhasil diperbarui');

        $pembeli->refresh();

        $this->assertSame('Budi Baru', $pembeli->nama);
        $this->assertSame('081200001111', $pembeli->no_telp);
        $this->assertSame('Jl. Baru 7', $pembeli->alamat);
    }

    public function test_nomor_hp_dinormalkan_ke_format_08(): void
    {
        $pembeli = $this->masukSebagaiPembeli();

        $kasus = [
            '+62 812-3456-7890' => '081234567890',
            '6281234567890'     => '081234567890',
            '081234567890'      => '081234567890',
            '0812 3456 7890'    => '081234567890',
            '81234567890'       => '081234567890',
        ];

        foreach ($kasus as $input => $diharapkan) {
            $this->put('/profil', $this->data(['no_telp' => $input]))->assertSessionHasNoErrors();

            $this->assertSame($diharapkan, $pembeli->fresh()->no_telp, "Input \"{$input}\"");
        }
    }

    public function test_nomor_hp_yang_tidak_valid_ditolak(): void
    {
        $pembeli = $this->masukSebagaiPembeli(['no_telp' => '081234567890']);

        foreach (['12345', 'abcdef', '', '0812345678901234'] as $salah) {
            $this->put('/profil', $this->data(['no_telp' => $salah]))->assertSessionHasErrors('no_telp');
        }

        $this->assertSame('081234567890', $pembeli->fresh()->no_telp);
    }

    public function test_nama_dan_alamat_wajib_diisi(): void
    {
        $this->masukSebagaiPembeli();

        $this->put('/profil', $this->data(['nama' => '']))->assertSessionHasErrors('nama');
        $this->put('/profil', $this->data(['alamat' => '']))->assertSessionHasErrors('alamat');
        $this->put('/profil', $this->data(['nama' => str_repeat('a', 101)]))->assertSessionHasErrors('nama');
    }

    public function test_upload_foto_profil_disimpan_sebagai_base64(): void
    {
        $pembeli = $this->masukSebagaiPembeli();

        $this->put('/profil', $this->data(['foto' => $this->fotoPng()]))->assertSessionHasNoErrors();

        $this->assertStringStartsWith('data:image/png;base64,', $pembeli->fresh()->foto);
    }

    public function test_foto_bukan_gambar_ditolak(): void
    {
        $pembeli = $this->masukSebagaiPembeli();
        $berkas = UploadedFile::fake()->createWithContent('virus.pdf', '%PDF-1.4 palsu');

        $this->put('/profil', $this->data(['foto' => $berkas]))->assertSessionHasErrors('foto');

        $this->assertNull($pembeli->fresh()->foto);
    }

    public function test_hapus_foto_profil(): void
    {
        $pembeli = $this->masukSebagaiPembeli(['foto' => 'data:image/png;base64,LAMA']);

        $this->put('/profil', $this->data(['hapus_foto' => '1']));

        $this->assertNull($pembeli->fresh()->foto);
    }

    public function test_hapus_foto_diabaikan_jika_sekaligus_mengunggah_foto_baru(): void
    {
        $pembeli = $this->masukSebagaiPembeli(['foto' => 'data:image/png;base64,LAMA']);

        $this->put('/profil', $this->data(['hapus_foto' => '1', 'foto' => $this->fotoPng()]));

        $this->assertStringStartsWith('data:image/png;base64,iVBOR', $pembeli->fresh()->foto);
    }

    public function test_tanpa_foto_baru_foto_lama_dipertahankan(): void
    {
        $pembeli = $this->masukSebagaiPembeli(['foto' => 'data:image/png;base64,LAMA']);

        $this->put('/profil', $this->data());

        $this->assertSame('data:image/png;base64,LAMA', $pembeli->fresh()->foto);
    }

    public function test_profil_tidak_mengubah_email_maupun_password(): void
    {
        $pembeli = $this->masukSebagaiPembeli(['email' => 'tetap@mozza.test']);
        $hash = $pembeli->password;

        $this->put('/profil', $this->data(['email' => 'ganti@mozza.test', 'password' => 'bobol12345']));

        $pembeli->refresh();

        $this->assertSame('tetap@mozza.test', $pembeli->email);
        $this->assertSame($hash, $pembeli->password);
    }

    // ---------------- Hapus akun ----------------

    public function test_pembeli_bisa_menghapus_akun_jika_tidak_ada_pesanan_berjalan(): void
    {
        $pembeli = $this->masukSebagaiPembeli();

        $this->buatPesanan(['pembeli_id' => $pembeli->id_pembeli, 'status' => 'Selesai']);
        $this->buatPesanan(['pembeli_id' => $pembeli->id_pembeli, 'status' => 'Dibatalkan']);

        $this->delete('/profil')
            ->assertRedirect(route('login'))
            ->assertSessionHas('sukses', 'Akun berhasil dihapus');

        $this->assertDatabaseMissing('pembeli', ['id_pembeli' => $pembeli->id_pembeli]);
        $this->assertNull(session('user_id'), 'Session harus dibersihkan setelah akun dihapus.');
    }

    public function test_akun_tidak_bisa_dihapus_selama_masih_ada_pesanan_berjalan(): void
    {
        $pembeli = $this->masukSebagaiPembeli();

        foreach (['Menunggu', 'Diproses', 'Pengantaran'] as $status) {
            $pesanan = $this->buatPesanan(['pembeli_id' => $pembeli->id_pembeli, 'status' => $status]);

            $this->delete('/profil')
                ->assertRedirect(route('profil.show'))
                ->assertSessionHas('error', 'Akun tidak bisa dihapus karena masih ada pesanan yang belum selesai.');

            $this->assertDatabaseHas('pembeli', ['id_pembeli' => $pembeli->id_pembeli]);

            $pesanan->delete();
        }
    }

    public function test_pesanan_milik_pembeli_lain_tidak_menghalangi_hapus_akun(): void
    {
        $pembeli = $this->masukSebagaiPembeli();
        $this->buatPesanan(['pembeli_id' => $this->buatPembeli()->id_pembeli, 'status' => 'Menunggu']);

        $this->delete('/profil')->assertRedirect(route('login'));

        $this->assertDatabaseMissing('pembeli', ['id_pembeli' => $pembeli->id_pembeli]);
    }

    // =====================================================================
    // PROFIL ADMIN
    // =====================================================================

    public function test_admin_melihat_dan_membuka_form_edit_profilnya(): void
    {
        $admin = $this->masukSebagaiAdmin();

        $this->get('/admin/profil')
            ->assertOk()
            ->assertViewIs('profil.showAdmin')
            ->assertViewHas('admin', fn ($a) => $a->id_admin === $admin->id_admin);

        $this->get('/admin/profil/edit')->assertOk()->assertViewIs('profil.editAdmin');
    }

    public function test_admin_mengunggah_foto_profil(): void
    {
        $admin = $this->masukSebagaiAdmin();

        $this->put('/admin/profil', ['foto' => $this->fotoPng()])
            ->assertRedirect(route('admin.profil.show'))
            ->assertSessionHas('sukses', 'Profil berhasil diperbarui');

        $this->assertStringStartsWith('data:image/png;base64,', $admin->fresh()->foto);
    }

    public function test_admin_menghapus_foto_profil(): void
    {
        $admin = $this->masukSebagaiAdmin(['foto' => 'data:image/png;base64,LAMA']);

        $this->put('/admin/profil', ['hapus_foto' => '1']);

        $this->assertNull($admin->fresh()->foto);
    }

    public function test_admin_simpan_tanpa_perubahan_tidak_menghapus_foto(): void
    {
        $admin = $this->masukSebagaiAdmin(['foto' => 'data:image/png;base64,LAMA']);

        $this->put('/admin/profil', [])->assertRedirect(route('admin.profil.show'));

        $this->assertSame('data:image/png;base64,LAMA', $admin->fresh()->foto);
    }

    public function test_admin_foto_bukan_gambar_ditolak(): void
    {
        $this->masukSebagaiAdmin();

        $this->put('/admin/profil', ['foto' => UploadedFile::fake()->createWithContent('x.txt', 'teks biasa')])
            ->assertSessionHasErrors('foto');
    }
}
