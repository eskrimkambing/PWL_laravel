<?php

namespace Tests\Feature;

use App\Models\Pembeli;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

/**
 * Fitur: analisis pelanggan setia dengan metode AHP (bobot kriteria)
 * dan SAW (perangkingan) - AnalisisKeputusanController.
 *
 * Kriteria: C1 = jarak belanja terakhir (cost), C2 = jumlah pesanan (benefit),
 * C3 = total belanja (benefit). Hanya pesanan berstatus pembayaran "Dibayar" yang dihitung.
 */
class AnalisisKeputusanTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->masukSebagaiAdmin();
    }

    /** Hitung bobot AHP secara mandiri (normalisasi kolom lalu rata-rata baris). */
    private function bobotAhp(float $x, float $y, float $z): array
    {
        $m = [[1, $x, $y], [1 / $x, 1, $z], [1 / $y, 1 / $z, 1]];
        $kolom = [0, 0, 0];

        foreach ($m as $baris) {
            foreach ($baris as $j => $nilai) {
                $kolom[$j] += $nilai;
            }
        }

        $bobot = [];
        foreach ($m as $i => $baris) {
            $bobot[$i] = ($baris[0] / $kolom[0] + $baris[1] / $kolom[1] + $baris[2] / $kolom[2]) / 3;
        }

        return $bobot;
    }

    private function simpanSaaty(float $c1c2, float $c1c3, float $c2c3): void
    {
        DB::table('ahp_settings')->insert([
            'id' => 1, 'c1_c2' => $c1c2, 'c1_c3' => $c1c3, 'c2_c3' => $c2c3,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pembeliDenganNama(string $nama): Pembeli
    {
        return $this->buatPembeli(['nama' => $nama]);
    }

    private function bayar(Pembeli $pembeli, int $total, string $waktu, string $status = 'Dibayar'): void
    {
        $this->buatPesanan([
            'pembeli_id'        => $pembeli->id_pembeli,
            'total_harga'       => $total,
            'status_pembayaran' => $status,
            'dibayar_pada'      => $waktu,
        ]);
    }

    // ---------------- Bobot AHP ----------------

    public function test_bobot_ahp_default_dipakai_saat_belum_ada_pengaturan(): void
    {
        $diharapkan = $this->bobotAhp(1 / 3, 3, 5);

        $this->get('/admin/pelanggan-setia/detail')
            ->assertOk()
            ->assertViewIs('analisis.detail')
            ->assertViewHas('bobot', function ($b) use ($diharapkan) {
                return abs($b['terakhir_belanja'] - $diharapkan[0]) < 1e-9
                    && abs($b['jumlah_pesanan'] - $diharapkan[1]) < 1e-9
                    && abs($b['total_belanja'] - $diharapkan[2]) < 1e-9;
            });
    }

    public function test_jumlah_bobot_ahp_selalu_satu(): void
    {
        $this->simpanSaaty(2, 4, 3);

        $this->get('/admin/pelanggan-setia/detail')
            ->assertViewHas('bobot', fn ($b) => abs(array_sum($b) - 1.0) < 1e-9);
    }

    public function test_jika_semua_kriteria_sama_penting_bobotnya_sepertiga(): void
    {
        $this->simpanSaaty(1, 1, 1);

        $this->get('/admin/pelanggan-setia/detail')
            ->assertViewHas('bobot', fn ($b) => abs($b['terakhir_belanja'] - 1 / 3) < 1e-9
                && abs($b['jumlah_pesanan'] - 1 / 3) < 1e-9
                && abs($b['total_belanja'] - 1 / 3) < 1e-9);
    }

    public function test_matriks_perbandingan_berisi_nilai_saaty_dan_kebalikannya(): void
    {
        $this->get('/admin/pelanggan-setia/detail')
            ->assertViewHas('matriks', function ($m) {
                return $m[0][0] == 1 && $m[1][1] == 1 && $m[2][2] == 1
                    && abs($m[0][1] - 1 / 3) < 1e-9 && abs($m[1][0] - 3) < 1e-9
                    && abs($m[0][2] - 3) < 1e-9 && abs($m[2][0] - 1 / 3) < 1e-9
                    && abs($m[1][2] - 5) < 1e-9 && abs($m[2][1] - 1 / 5) < 1e-9;
            })
            ->assertViewHas('teksMatriks', fn ($t) => $t[0][1] === '1/3' && $t[0][2] === '3'
                && $t[1][2] === '5' && $t[2][1] === '1/5' && $t[0][0] === '1');
    }

    // ---------------- Simpan nilai Saaty ----------------

    public function test_simpan_nilai_saaty_berhasil_dan_kembali_ke_halaman_detail(): void
    {
        $this->post('/admin/pelanggan-setia/simpan-saaty', [
            'c1_c2' => 2, 'c1_c3' => 4, 'c2_c3' => 3, 'bulan' => '2026-11',
        ])
            ->assertRedirect(route('admin.analisis.detail', ['bulan' => '2026-11']))
            ->assertSessionHas('success', 'Nilai Saaty berhasil disimpan dan perhitungan diperbarui.');

        $baris = DB::table('ahp_settings')->where('id', 1)->first();

        $this->assertEquals(2, $baris->c1_c2);
        $this->assertEquals(4, $baris->c1_c3);
        $this->assertEquals(3, $baris->c2_c3);
    }

    public function test_simpan_nilai_saaty_dua_kali_memperbarui_baris_yang_sama(): void
    {
        $this->post('/admin/pelanggan-setia/simpan-saaty', ['c1_c2' => 2, 'c1_c3' => 4, 'c2_c3' => 3]);
        $this->post('/admin/pelanggan-setia/simpan-saaty', ['c1_c2' => 5, 'c1_c3' => 5, 'c2_c3' => 5]);

        $this->assertSame(1, DB::table('ahp_settings')->count());
        $this->assertEquals(5, DB::table('ahp_settings')->where('id', 1)->value('c1_c2'));
    }

    public function test_nilai_saaty_tersimpan_dipakai_untuk_menghitung_bobot(): void
    {
        $this->post('/admin/pelanggan-setia/simpan-saaty', ['c1_c2' => 2, 'c1_c3' => 4, 'c2_c3' => 3]);

        $diharapkan = $this->bobotAhp(2, 4, 3);

        $this->get('/admin/pelanggan-setia/detail')
            ->assertViewHas('bobot', fn ($b) => abs($b['terakhir_belanja'] - $diharapkan[0]) < 1e-6);
    }

    public function test_nilai_saaty_boleh_diisi_sebagai_pecahan(): void
    {
        $this->post('/admin/pelanggan-setia/simpan-saaty', ['c1_c2' => '1/3', 'c1_c3' => '3', 'c2_c3' => '1/5'])
            ->assertSessionHasNoErrors();

        $baris = DB::table('ahp_settings')->where('id', 1)->first();

        $this->assertEqualsWithDelta(1 / 3, (float) $baris->c1_c2, 1e-6);
        $this->assertEqualsWithDelta(3, (float) $baris->c1_c3, 1e-6);
        $this->assertEqualsWithDelta(1 / 5, (float) $baris->c2_c3, 1e-6);
    }

    public function test_pecahan_batas_bawah_skala_diterima_dan_di_bawahnya_ditolak(): void
    {
        $this->post('/admin/pelanggan-setia/simpan-saaty', ['c1_c2' => '1/9', 'c1_c3' => '1/9', 'c2_c3' => '1/9'])
            ->assertSessionHasNoErrors();

        $this->post('/admin/pelanggan-setia/simpan-saaty', ['c1_c2' => '1/10', 'c1_c3' => '1', 'c2_c3' => '1'])
            ->assertSessionHasErrors('c1_c2');
    }

    public function test_pecahan_dengan_spasi_dan_desimal_koma_diterima(): void
    {
        $this->post('/admin/pelanggan-setia/simpan-saaty', ['c1_c2' => ' 1 / 4 ', 'c1_c3' => '2,5', 'c2_c3' => '3'])
            ->assertSessionHasNoErrors();

        $baris = DB::table('ahp_settings')->where('id', 1)->first();

        $this->assertEqualsWithDelta(0.25, (float) $baris->c1_c2, 1e-6);
        $this->assertEqualsWithDelta(2.5, (float) $baris->c1_c3, 1e-6);
    }

    public function test_matriks_menampilkan_pecahan_1_per_2_sampai_1_per_9(): void
    {
        $this->simpanSaaty(1 / 2, 1 / 4, 1 / 7);

        $this->get('/admin/pelanggan-setia/detail')
            ->assertViewHas('teksMatriks', fn ($t) => $t[0][1] === '1/2' && $t[1][0] === '2'
                && $t[0][2] === '1/4' && $t[2][0] === '4'
                && $t[1][2] === '1/7' && $t[2][1] === '7');
    }

    public function test_bulan_default_saat_simpan_saaty_adalah_bulan_berjalan(): void
    {
        $this->post('/admin/pelanggan-setia/simpan-saaty', ['c1_c2' => 2, 'c1_c3' => 4, 'c2_c3' => 3])
            ->assertRedirect(route('admin.analisis.detail', ['bulan' => now()->format('Y-m')]));
    }

    public function test_nilai_saaty_di_luar_skala_1_9_ditolak(): void
    {
        foreach ([0, -3, 9.5, 10, 0.05, 'banyak', '', '1/0', '1/10', '0/5', '2/'] as $salah) {
            $this->post('/admin/pelanggan-setia/simpan-saaty', ['c1_c2' => $salah, 'c1_c3' => 3, 'c2_c3' => 5])
                ->assertSessionHasErrors('c1_c2');
        }

        $this->assertSame(0, DB::table('ahp_settings')->count());
    }

    public function test_nilai_saaty_batas_skala_diterima(): void
    {
        foreach ([9, 1, 0.111111, 0.333333] as $benar) {
            $this->post('/admin/pelanggan-setia/simpan-saaty', ['c1_c2' => $benar, 'c1_c3' => $benar, 'c2_c3' => $benar])
                ->assertSessionHasNoErrors();
        }
    }

    public function test_ketiga_nilai_saaty_wajib_diisi_dan_format_bulan_divalidasi(): void
    {
        $this->post('/admin/pelanggan-setia/simpan-saaty', [])
            ->assertSessionHasErrors(['c1_c2', 'c1_c3', 'c2_c3']);

        $this->post('/admin/pelanggan-setia/simpan-saaty', ['c1_c2' => 2, 'c1_c3' => 3, 'c2_c3' => 4, 'bulan' => 'November'])
            ->assertSessionHasErrors('bulan');
    }

    // ---------------- Perangkingan SAW ----------------

    public function test_bulan_tanpa_transaksi_menghasilkan_peringkat_kosong(): void
    {
        $this->get('/admin/pelanggan-setia?bulan=2026-01')
            ->assertOk()
            ->assertViewIs('analisis.index')
            ->assertViewHas('ranking', fn ($r) => $r->isEmpty())
            ->assertViewHas('totalPelanggan', 0)
            ->assertViewHas('totalTransaksi', 0)
            ->assertViewHas('pemenang', null);
    }

    public function test_pelanggan_tunggal_bernilai_satu_karena_semua_normalisasi_satu(): void
    {
        $budi = $this->pembeliDenganNama('Budi');
        $this->bayar($budi, 75000, now()->toDateTimeString());

        $this->get('/admin/pelanggan-setia')
            ->assertOk()
            ->assertViewHas('ranking', fn ($r) => $r->count() === 1
                && $r->first()->peringkat === 1
                && abs($r->first()->nilai_akhir - 1.0) < 1e-9);
    }

    public function test_perangkingan_saw_sesuai_perhitungan_manual(): void
    {
        $andi = $this->pembeliDenganNama('Andi');
        $bela = $this->pembeliDenganNama('Bela');

        // Andi: 1 pesanan, 100.000, belanja terakhir 20 Jan  -> 12 hari sebelum akhir periode (31 Jan, dihitung +1)
        $this->bayar($andi, 100000, '2026-01-20 10:00:00');

        // Bela: 3 pesanan, 300.000, belanja terakhir 10 Jan  -> 22
        $this->bayar($bela, 100000, '2026-01-05 10:00:00');
        $this->bayar($bela, 100000, '2026-01-08 10:00:00');
        $this->bayar($bela, 100000, '2026-01-10 10:00:00');

        $w = $this->bobotAhp(1 / 3, 3, 5);

        $nilaiAndi = $w[0] * (12 / 12) + $w[1] * (1 / 3) + $w[2] * (100000 / 300000);
        $nilaiBela = $w[0] * (12 / 22) + $w[1] * (3 / 3) + $w[2] * (300000 / 300000);

        $urutan = $nilaiAndi >= $nilaiBela ? ['Andi', 'Bela'] : ['Bela', 'Andi'];
        $nilai  = ['Andi' => $nilaiAndi, 'Bela' => $nilaiBela];

        $this->get('/admin/pelanggan-setia?bulan=2026-01')
            ->assertOk()
            ->assertViewHas('ranking', function ($r) use ($urutan, $nilai) {
                return $r->count() === 2
                    && $r->pluck('nama')->all() === $urutan
                    && $r[0]->peringkat === 1 && $r[1]->peringkat === 2
                    && abs($r[0]->nilai_akhir - $nilai[$urutan[0]]) < 1e-9
                    && abs($r[1]->nilai_akhir - $nilai[$urutan[1]]) < 1e-9;
            })
            ->assertViewHas('totalPelanggan', 2)
            ->assertViewHas('totalTransaksi', 4)
            ->assertViewHas('totalBelanja', fn ($v) => (float) $v === 400000.0)
            ->assertViewHas('pemenang', fn ($p) => $p->nama === $urutan[0]);
    }

    public function test_kriteria_c2_dan_c3_dihitung_dari_jumlah_pesanan_dan_total_belanja(): void
    {
        $andi = $this->pembeliDenganNama('Andi');
        $bela = $this->pembeliDenganNama('Bela');

        $this->bayar($andi, 100000, '2026-01-20 10:00:00');
        $this->bayar($bela, 100000, '2026-01-20 10:00:00');
        $this->bayar($bela, 200000, '2026-01-20 12:00:00');

        $this->get('/admin/pelanggan-setia?bulan=2026-01')
            ->assertViewHas('ranking', function ($r) {
                $bela = $r->firstWhere('nama', 'Bela');
                $andi = $r->firstWhere('nama', 'Andi');

                return (int) $bela->jumlah_pesanan === 2
                    && (float) $bela->total_belanja === 300000.0
                    && abs($bela->normalisasi_c2 - 1.0) < 1e-9
                    && abs($bela->normalisasi_c3 - 1.0) < 1e-9
                    && abs($andi->normalisasi_c2 - 0.5) < 1e-9
                    && abs($andi->normalisasi_c3 - 1 / 3) < 1e-9
                    && abs($andi->normalisasi_c1 - 1.0) < 1e-9; // belanja terakhir sama -> C1 sama
            });
    }

    public function test_hanya_pesanan_dibayar_pada_bulan_yang_dipilih_yang_dihitung(): void
    {
        $andi = $this->pembeliDenganNama('Andi');
        $bela = $this->pembeliDenganNama('Bela');

        $this->bayar($andi, 100000, '2026-01-15 10:00:00');
        $this->bayar($andi, 500000, '2026-01-16 10:00:00', 'Belum Dibayar');  // belum dibayar
        $this->bayar($andi, 500000, '2026-01-17 10:00:00', 'Gagal');          // gagal
        $this->bayar($andi, 500000, '2025-12-31 23:00:00');                   // bulan lain
        $this->bayar($andi, 500000, '2026-02-01 00:30:00');                   // bulan lain
        $this->bayar($bela, 50000, '2026-02-10 10:00:00');                    // bulan lain

        $this->get('/admin/pelanggan-setia?bulan=2026-01')
            ->assertViewHas('ranking', fn ($r) => $r->count() === 1
                && $r->first()->nama === 'Andi'
                && (int) $r->first()->jumlah_pesanan === 1
                && (float) $r->first()->total_belanja === 100000.0);
    }

    public function test_pesanan_tamu_tanpa_pembeli_tidak_ikut_diranking(): void
    {
        $this->buatPesanan(['pembeli_id' => null, 'status_pembayaran' => 'Dibayar', 'dibayar_pada' => '2026-01-10 10:00:00']);

        $this->get('/admin/pelanggan-setia?bulan=2026-01')
            ->assertViewHas('ranking', fn ($r) => $r->isEmpty());
    }

    public function test_pelanggan_belanja_lebih_baru_mendapat_nilai_c1_lebih_tinggi(): void
    {
        $baru = $this->pembeliDenganNama('Baru');
        $lama = $this->pembeliDenganNama('Lama');

        $this->bayar($baru, 100000, '2026-01-30 10:00:00');
        $this->bayar($lama, 100000, '2026-01-02 10:00:00');

        $this->get('/admin/pelanggan-setia?bulan=2026-01')
            ->assertViewHas('ranking', function ($r) {
                $baru = $r->firstWhere('nama', 'Baru');
                $lama = $r->firstWhere('nama', 'Lama');

                return $baru->normalisasi_c1 > $lama->normalisasi_c1
                    && $r->first()->nama === 'Baru';
            });
    }

    // ---------------- Validasi parameter bulan ----------------

    public function test_format_bulan_salah_menghasilkan_400_di_halaman_index_dan_detail(): void
    {
        foreach (['2026-1', 'november', '26-11', '2026/11', '2026-11-01'] as $salah) {
            $this->get('/admin/pelanggan-setia?bulan=' . $salah)->assertStatus(400);
            $this->get('/admin/pelanggan-setia/detail?bulan=' . $salah)->assertStatus(400);
        }
    }

    public function test_halaman_detail_memuat_ranking_dan_bobot(): void
    {
        $this->bayar($this->pembeliDenganNama('Andi'), 100000, '2026-01-20 10:00:00');

        $this->get('/admin/pelanggan-setia/detail?bulan=2026-01')
            ->assertOk()
            ->assertViewHas('bulan', '2026-01')
            ->assertViewHas('ranking', fn ($r) => $r->count() === 1)
            ->assertViewHas('jumlahKolom', fn ($j) => count($j) === 3)
            ->assertViewHas('normalisasi', fn ($n) => count($n) === 3 && count($n[0]) === 3);
    }
}
