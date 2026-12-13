<?php

namespace Tests\Feature;

use Tests\DatabaseTestCase;
use ZipArchive;

/**
 * Fitur: laporan penjualan (tabel pesanan & produk) beserta ekspor Excel/PDF
 * (LaporanPenjualanController). Hanya pesanan berstatus "Selesai" yang dilaporkan.
 */
class LaporanPenjualanTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->masukSebagaiAdmin();
    }

    // ---------------- Tabel pesanan ----------------

    public function test_laporan_pesanan_hanya_memuat_pesanan_selesai(): void
    {
        $selesai = $this->buatPesanan(['status' => 'Selesai', 'total_harga' => 120000]);
        $this->buatPesanan(['status' => 'Menunggu']);
        $this->buatPesanan(['status' => 'Dibatalkan']);

        $this->get('/admin/laporan-penjualan')
            ->assertOk()
            ->assertViewIs('laporan.index')
            ->assertViewHas('tabel', 'pesanan')
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 1 && $p->first()->id_pesanan === $selesai->id_pesanan)
            ->assertViewHas('totalPendapatan', fn ($v) => (float) $v === 120000.0);
    }

    public function test_laporan_pesanan_difilter_rentang_tanggal(): void
    {
        $this->buatPesanan(['status' => 'Selesai', 'created_at' => '2026-10-01 10:00:00']);
        $dalam = $this->buatPesanan(['status' => 'Selesai', 'created_at' => '2026-11-15 10:00:00', 'total_harga' => 30000]);
        $this->buatPesanan(['status' => 'Selesai', 'created_at' => '2026-12-05 10:00:00']);

        $this->get('/admin/laporan-penjualan?dari=2026-11-01&sampai=2026-11-30')
            ->assertViewHas('dari', '2026-11-01')
            ->assertViewHas('sampai', '2026-11-30')
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 1 && $p->first()->id_pesanan === $dalam->id_pesanan)
            ->assertViewHas('totalPendapatan', fn ($v) => (float) $v === 30000.0);
    }

    public function test_batas_tanggal_laporan_bersifat_inklusif(): void
    {
        $this->buatPesanan(['status' => 'Selesai', 'created_at' => '2026-11-01 00:00:01']);
        $this->buatPesanan(['status' => 'Selesai', 'created_at' => '2026-11-30 23:59:59']);

        $this->get('/admin/laporan-penjualan?dari=2026-11-01&sampai=2026-11-30')
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 2);
    }

    public function test_laporan_hanya_dari_atau_hanya_sampai(): void
    {
        $this->buatPesanan(['status' => 'Selesai', 'created_at' => '2026-10-01 10:00:00']);
        $this->buatPesanan(['status' => 'Selesai', 'created_at' => '2026-12-01 10:00:00']);

        $this->get('/admin/laporan-penjualan?dari=2026-11-01')->assertViewHas('pesanans', fn ($p) => $p->count() === 1);
        $this->get('/admin/laporan-penjualan?sampai=2026-11-01')->assertViewHas('pesanans', fn ($p) => $p->count() === 1);
    }

    public function test_laporan_pesanan_pencarian_nama_produk_dan_pembeli(): void
    {
        $pizza = $this->buatProduk(['nama' => 'Cheese Volcano']);
        $tape = $this->buatProduk(['nama' => 'Tape Bakar']);

        $a = $this->buatPesanan(['status' => 'Selesai', 'nama_penerima' => 'Andi'], [['product_id' => $pizza->id]]);
        $b = $this->buatPesanan(['status' => 'Selesai', 'nama_penerima' => 'Bela'], [['product_id' => $tape->id]]);

        $this->get('/admin/laporan-penjualan?cari=Volcano')
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 1 && $p->first()->id_pesanan === $a->id_pesanan);

        $this->get('/admin/laporan-penjualan?cari=Bela')
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 1 && $p->first()->id_pesanan === $b->id_pesanan);

        $this->get('/admin/laporan-penjualan?cari=' . urlencode('#' . $a->id_pesanan))
            ->assertViewHas('pesanans', fn ($p) => $p->count() === 1 && $p->first()->id_pesanan === $a->id_pesanan);
    }

    public function test_laporan_pesanan_terbaru_di_atas(): void
    {
        $lama = $this->buatPesanan(['status' => 'Selesai', 'created_at' => '2026-11-01 10:00:00']);
        $baru = $this->buatPesanan(['status' => 'Selesai', 'created_at' => '2026-11-02 10:00:00']);

        $this->get('/admin/laporan-penjualan')
            ->assertViewHas('pesanans', fn ($p) => $p->first()->id_pesanan === $baru->id_pesanan);
    }

    // ---------------- Tabel produk ----------------

    public function test_laporan_produk_merekap_jumlah_dan_pendapatan_dari_pesanan_selesai(): void
    {
        $a = $this->buatProduk(['nama' => 'Pizza A']);
        $b = $this->buatProduk(['nama' => 'Pizza B']);

        $this->buatPesanan(['status' => 'Selesai'], [
            ['product_id' => $a->id, 'jumlah' => 3, 'harga' => 50000],
            ['product_id' => $b->id, 'jumlah' => 1, 'harga' => 20000],
        ]);
        $this->buatPesanan(['status' => 'Selesai'], [['product_id' => $a->id, 'jumlah' => 2, 'harga' => 50000]]);
        $this->buatPesanan(['status' => 'Dibatalkan'], [['product_id' => $a->id, 'jumlah' => 99, 'harga' => 50000]]);

        $this->get('/admin/laporan-penjualan?tabel=produk')
            ->assertOk()
            ->assertViewHas('tabel', 'produk')
            ->assertViewHas('produk', fn ($p) => $p->count() === 2
                && $p[0] === ['nama' => 'Pizza A', 'jumlah' => 5, 'pendapatan' => 250000]
                && $p[1] === ['nama' => 'Pizza B', 'jumlah' => 1, 'pendapatan' => 20000])
            ->assertViewHas('totalJumlah', 6)
            ->assertViewHas('totalPendapatan', 270000);
    }

    public function test_laporan_produk_menampilkan_produk_yang_belum_terjual_dengan_jumlah_nol(): void
    {
        $this->buatProduk(['nama' => 'Belum Laku']);

        $this->get('/admin/laporan-penjualan?tabel=produk')
            ->assertViewHas('produk', fn ($p) => $p->count() === 1 && $p[0]['jumlah'] === 0 && $p[0]['pendapatan'] === 0);
    }

    public function test_laporan_produk_diurutkan_dari_terlaris_lalu_nama(): void
    {
        $zeta = $this->buatProduk(['nama' => 'Zeta']);
        $alfa = $this->buatProduk(['nama' => 'Alfa']);
        $laris = $this->buatProduk(['nama' => 'Mega Laris']);

        $this->buatPesanan(['status' => 'Selesai'], [['product_id' => $laris->id, 'jumlah' => 9]]);

        $this->get('/admin/laporan-penjualan?tabel=produk')
            ->assertViewHas('produk', fn ($p) => $p->pluck('nama')->all() === ['Mega Laris', 'Alfa', 'Zeta']);
    }

    public function test_laporan_produk_pencarian_tidak_peka_huruf_besar_kecil(): void
    {
        $this->buatProduk(['nama' => 'Cheese Volcano']);
        $this->buatProduk(['nama' => 'Tape Bakar']);

        $this->get('/admin/laporan-penjualan?tabel=produk&cari=VOLCANO')
            ->assertViewHas('produk', fn ($p) => $p->count() === 1 && $p[0]['nama'] === 'Cheese Volcano');
    }

    public function test_laporan_produk_difilter_tanggal_pesanan(): void
    {
        $a = $this->buatProduk(['nama' => 'Pizza A']);

        $this->buatPesanan(['status' => 'Selesai', 'created_at' => '2026-10-10 10:00:00'], [['product_id' => $a->id, 'jumlah' => 4]]);
        $this->buatPesanan(['status' => 'Selesai', 'created_at' => '2026-11-10 10:00:00'], [['product_id' => $a->id, 'jumlah' => 1]]);

        $this->get('/admin/laporan-penjualan?tabel=produk&dari=2026-11-01&sampai=2026-11-30')
            ->assertViewHas('produk', fn ($p) => $p[0]['jumlah'] === 1);
    }

    // ---------------- Validasi ----------------

    public function test_validasi_parameter_laporan(): void
    {
        $this->get('/admin/laporan-penjualan?dari=bukan-tanggal')->assertSessionHasErrors('dari');
        $this->get('/admin/laporan-penjualan?sampai=bukan-tanggal')->assertSessionHasErrors('sampai');
        $this->get('/admin/laporan-penjualan?tabel=lainnya')->assertSessionHasErrors('tabel');
        $this->get('/admin/laporan-penjualan?format=docx')->assertSessionHasErrors('format');
        $this->get('/admin/laporan-penjualan?cari=' . str_repeat('a', 101))->assertSessionHasErrors('cari');
    }

    public function test_tanggal_akhir_tidak_boleh_lebih_awal_dari_tanggal_awal(): void
    {
        $this->get('/admin/laporan-penjualan?dari=2026-12-10&sampai=2026-12-01')
            ->assertSessionHasErrors(['sampai' => 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.']);
    }

    public function test_tanggal_awal_dan_akhir_yang_sama_diperbolehkan(): void
    {
        $this->get('/admin/laporan-penjualan?dari=2026-12-10&sampai=2026-12-10')->assertSessionHasNoErrors();
    }

    // ---------------- Ekspor ----------------

    private function lewatiJikaTanpaZip(): void
    {
        if (!class_exists(ZipArchive::class)) {
            $this->markTestSkipped('Ekstensi PHP zip belum aktif (butuh extension=zip di php.ini).');
        }
    }

    public function test_ekspor_excel_pesanan_menghasilkan_file_xlsx_berisi_data(): void
    {
        $this->lewatiJikaTanpaZip();

        $produk = $this->buatProduk(['nama' => 'Cheese Volcano']);
        $this->buatPesanan(['status' => 'Selesai', 'nama_penerima' => 'Andi Wijaya', 'total_harga' => 123000], [['product_id' => $produk->id]]);

        $respon = $this->get('/admin/laporan-penjualan/export');

        $respon->assertOk()->assertDownload('laporan-penjualan-pesanan_semua.xlsx');

        $path = $respon->baseResponse->getFile()->getPathname();

        // Byte pertama harus tanda arsip ZIP "PK"; karakter liar di depannya membuat Excel menolak file.
        $this->assertSame("PK\x03\x04", file_get_contents($path, false, null, 0, 4));

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true, 'File hasil ekspor harus berupa arsip xlsx yang valid.');

        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringContainsString('Andi Wijaya', $sheet);
        $this->assertStringContainsString('Cheese Volcano', $sheet);
        $this->assertStringContainsString('123000', $sheet);
    }

    public function test_ekspor_excel_produk_dan_nama_file_memuat_rentang_tanggal(): void
    {
        $this->lewatiJikaTanpaZip();

        $this->buatProduk(['nama' => 'Cheese Volcano']);

        $this->get('/admin/laporan-penjualan/export?tabel=produk&dari=2026-11-01&sampai=2026-11-30')
            ->assertOk()
            ->assertDownload('laporan-penjualan-produk_2026-11-01_sd_2026-11-30.xlsx');
    }

    public function test_ekspor_nama_file_hanya_dari_atau_hanya_sampai(): void
    {
        $this->lewatiJikaTanpaZip();

        $this->get('/admin/laporan-penjualan/export?dari=2026-11-01')
            ->assertDownload('laporan-penjualan-pesanan_2026-11-01_sd_sekarang.xlsx');

        $this->get('/admin/laporan-penjualan/export?sampai=2026-11-30')
            ->assertDownload('laporan-penjualan-pesanan_awal_sd_2026-11-30.xlsx');
    }

    public function test_ekspor_pdf_pesanan_menghasilkan_dokumen_pdf(): void
    {
        $this->buatPesanan(['status' => 'Selesai']);

        $respon = $this->get('/admin/laporan-penjualan/export?format=pdf');

        $respon->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="laporan-penjualan-pesanan_semua.pdf"');

        $this->assertStringStartsWith('%PDF-', $respon->getContent());
    }

    public function test_ekspor_pdf_produk_menghasilkan_dokumen_pdf(): void
    {
        $this->buatProduk(['nama' => 'Cheese Volcano']);

        $respon = $this->get('/admin/laporan-penjualan/export?tabel=produk&format=pdf');

        $respon->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="laporan-penjualan-produk_semua.pdf"');

        $this->assertStringStartsWith('%PDF-', $respon->getContent());
    }

    public function test_ekspor_dengan_parameter_tidak_valid_ditolak(): void
    {
        $this->get('/admin/laporan-penjualan/export?format=docx')->assertSessionHasErrors('format');
        $this->get('/admin/laporan-penjualan/export?dari=2026-12-10&sampai=2026-12-01')->assertSessionHasErrors('sampai');
    }
}
