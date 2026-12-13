<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Pembeli;
use Illuminate\Support\Facades\Hash;
use Tests\DatabaseTestCase;

/**
 * Fitur: login, register, logout (AuthController).
 */
class AutentikasiTest extends DatabaseTestCase
{
    // ---------------- Halaman login ----------------

    public function test_tamu_bisa_membuka_halaman_login(): void
    {
        $this->get('/login')->assertOk()->assertViewIs('auth.login');
    }

    public function test_admin_yang_sudah_login_dialihkan_dari_halaman_login_ke_dashboard(): void
    {
        $this->masukSebagaiAdmin();

        $this->get('/login')->assertRedirect(route('dashboard.admin'));
    }

    public function test_pembeli_yang_sudah_login_dialihkan_dari_halaman_login_ke_beranda(): void
    {
        $this->masukSebagaiPembeli();

        $this->get('/login')->assertRedirect(route('home'));
    }

    // ---------------- Login ----------------

    public function test_admin_berhasil_login_dan_masuk_dashboard(): void
    {
        $admin = $this->buatAdmin(['email' => 'bos@mozza.test']);

        $this->post('/login', ['email' => 'bos@mozza.test', 'password' => 'rahasia123'])
            ->assertRedirect(route('dashboard.admin'));

        $this->assertSame('admin', session('role'));
        $this->assertSame($admin->id_admin, session('user_id'));
        $this->assertSame('bos@mozza.test', session('email'));
    }

    public function test_pembeli_berhasil_login_dan_masuk_beranda(): void
    {
        $pembeli = $this->buatPembeli(['email' => 'budi@mozza.test']);

        $this->post('/login', ['email' => 'budi@mozza.test', 'password' => 'rahasia123'])
            ->assertRedirect(route('home'));

        $this->assertSame('pembeli', session('role'));
        $this->assertSame($pembeli->id_pembeli, session('user_id'));
    }

    public function test_login_menerima_password_teks_biasa_dari_data_lama(): void
    {
        // passwordCocok() mendukung password yang belum di-hash.
        Admin::create(['email' => 'lama@mozza.test', 'password' => 'passwordlama', 'nama' => 'Lama']);

        $this->post('/login', ['email' => 'lama@mozza.test', 'password' => 'passwordlama'])
            ->assertRedirect(route('dashboard.admin'));

        $this->assertSame('admin', session('role'));
    }

    public function test_login_password_teks_biasa_yang_salah_ditolak(): void
    {
        Admin::create(['email' => 'lama@mozza.test', 'password' => 'passwordlama', 'nama' => 'Lama']);

        $this->from('/login')
            ->post('/login', ['email' => 'lama@mozza.test', 'password' => 'salah'])
            ->assertRedirect('/login');

        $this->assertNull(session('role'));
    }

    public function test_login_gagal_jika_password_salah(): void
    {
        $this->buatPembeli(['email' => 'budi@mozza.test']);

        $this->from('/login')
            ->post('/login', ['email' => 'budi@mozza.test', 'password' => 'salah-total'])
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Password atau email tidak ditemukan');

        $this->assertNull(session('role'));
    }

    public function test_login_gagal_jika_email_tidak_terdaftar(): void
    {
        $this->from('/login')
            ->post('/login', ['email' => 'hantu@mozza.test', 'password' => 'apa-saja'])
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Password atau email tidak ditemukan');
    }

    public function test_login_gagal_mengembalikan_email_yang_diketik_tetapi_bukan_password(): void
    {
        $this->from('/login')
            ->post('/login', ['email' => 'hantu@mozza.test', 'password' => 'rahasia'])
            ->assertSessionHasInput('email', 'hantu@mozza.test')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_login_validasi_email_dan_password_wajib_diisi(): void
    {
        $this->post('/login', [])->assertSessionHasErrors(['email', 'password']);
    }

    public function test_login_validasi_format_email(): void
    {
        $this->post('/login', ['email' => 'bukan-email', 'password' => 'x'])
            ->assertSessionHasErrors('email');
    }

    public function test_pembeli_kembali_ke_halaman_tujuan_semula_setelah_login(): void
    {
        $this->buatPembeli(['email' => 'budi@mozza.test']);

        // Menekan Checkout sebelum login -> diarahkan ke login, tujuan disimpan.
        $this->get('/checkout')->assertRedirect(route('login'));

        $this->post('/login', ['email' => 'budi@mozza.test', 'password' => 'rahasia123'])
            ->assertRedirect(url('/checkout'));
    }

    public function test_login_admin_menghapus_tujuan_tersimpan_milik_pembeli(): void
    {
        $this->buatAdmin(['email' => 'bos@mozza.test']);

        $this->withSession(['url.intended' => url('/checkout')])
            ->post('/login', ['email' => 'bos@mozza.test', 'password' => 'rahasia123'])
            ->assertRedirect(route('dashboard.admin'));

        $this->assertNull(session('url.intended'));
    }

    // ---------------- Register ----------------

    public function test_halaman_register_bisa_dibuka(): void
    {
        $this->get('/register')->assertOk()->assertViewIs('auth.register');
    }

    public function test_register_berhasil_membuat_pembeli_dan_langsung_login(): void
    {
        $this->post('/register', [
            'email'                 => 'baru@mozza.test',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertRedirect(route('home'));

        $pembeli = Pembeli::where('email', 'baru@mozza.test')->first();

        $this->assertNotNull($pembeli);
        $this->assertTrue(Hash::check('rahasia123', $pembeli->password), 'Password harus tersimpan sebagai hash.');
        $this->assertNotSame('rahasia123', $pembeli->password);
        $this->assertSame('pembeli', session('role'));
        $this->assertSame($pembeli->id_pembeli, session('user_id'));
    }

    public function test_register_ditolak_jika_email_sudah_dipakai_pembeli(): void
    {
        $this->buatPembeli(['email' => 'dobel@mozza.test']);

        $this->post('/register', [
            'email'                 => 'dobel@mozza.test',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors(['email' => 'Email sudah terdaftar.']);

        $this->assertSame(1, Pembeli::where('email', 'dobel@mozza.test')->count());
    }

    public function test_register_ditolak_jika_email_sudah_dipakai_admin(): void
    {
        $this->buatAdmin(['email' => 'admin@mozza.test']);

        $this->post('/register', [
            'email'                 => 'admin@mozza.test',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors(['email' => 'Email sudah terdaftar.']);

        $this->assertSame(0, Pembeli::count());
    }

    public function test_register_password_minimal_enam_karakter(): void
    {
        $this->post('/register', [
            'email'                 => 'baru@mozza.test',
            'password'              => '12345',
            'password_confirmation' => '12345',
        ])->assertSessionHasErrors(['password' => 'Password minimal 6 karakter.']);
    }

    public function test_register_konfirmasi_password_harus_sama(): void
    {
        $this->post('/register', [
            'email'                 => 'baru@mozza.test',
            'password'              => 'rahasia123',
            'password_confirmation' => 'beda-sendiri',
        ])->assertSessionHasErrors(['password' => 'Konfirmasi password tidak sama.']);
    }

    public function test_register_email_dan_password_wajib_diisi_dan_valid(): void
    {
        $this->post('/register', [])->assertSessionHasErrors(['email', 'password']);

        $this->post('/register', [
            'email'                 => 'bukan-email',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors('email');
    }

    // ---------------- Logout ----------------

    public function test_logout_menghapus_session_dan_kembali_ke_login(): void
    {
        $this->masukSebagaiPembeli();

        $this->post('/logout')->assertRedirect(route('login'));

        $this->assertNull(session('role'));
        $this->assertNull(session('user_id'));
    }

    public function test_setelah_logout_halaman_terproteksi_tidak_bisa_dibuka(): void
    {
        $this->masukSebagaiAdmin();
        $this->post('/logout');

        $this->get('/admin/dashboard')->assertRedirect(route('login'));
    }
}
