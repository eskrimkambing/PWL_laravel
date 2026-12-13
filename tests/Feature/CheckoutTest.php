<?php

namespace Tests\Feature;

use App\Models\DetailPesanan;
use App\Models\Pembeli;
use App\Models\Pesanan;
use App\Models\Product;
use App\Models\Stok;
use App\Models\Topping;
use Tests\DatabaseTestCase;

/**
 * Fitur: checkout pesanan oleh pembeli (CheckoutController).
 */
class CheckoutTest extends DatabaseTestCase
{
    private Pembeli $pembeli;
    private Product $pizza;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pembeli = $this->masukSebagaiPembeli(['email' => 'budi@mozza.test']);

        // Pizza dengan 2 ukuran dan stok 10.
        $this->pizza = $this->buatProduk(
            ['nama' => 'Original Mozza', 'kategori' => 'Pizza', 'price' => 45000],
            [['Small', 45000], ['Medium', 60000]],
            10
        );
    }

    /** Kosongkan server key supaya tes TIDAK pernah menghubungi Midtrans sungguhan. */
    private function kosongkanServerKeyMidtrans(): void
    {
        config(['services.midtrans.server_key' => null]);
    }

    /** Payload checkout valid; $timpa menimpa level atas. */
    private function payload(array $timpa = []): array
    {
        return array_merge([
            'items' => [
                ['product_id' => $this->pizza->id, 'qty' => 2, 'size' => 'Small'],
            ],
            'nama_penerima'     => 'Budi Santoso',
            'no_telp'           => '081234567890',
            'jenis_pesanan'     => 'Makan di tempat',
            'metode_pembayaran' => 'Cash',
        ], $timpa);
    }

    // ---------------- Halaman checkout ----------------

    public function test_halaman_checkout_tampil_untuk_pembeli_login(): void
    {
        Topping::create(['nama' => 'Beef', 'harga' => 8000]);

        $this->get('/checkout')
            ->assertOk()
            ->assertViewIs('checkout.index')
            ->assertViewHas('products', fn ($p) => $p->count() === 1)
            ->assertViewHas('toppings', fn ($t) => $t->count() === 1)
            ->assertViewHas('pembeli', fn ($p) => $p->id_pembeli === $this->pembeli->id_pembeli);
    }

    public function test_tamu_yang_membuka_checkout_diarahkan_ke_login(): void
    {
        $this->flushSession();

        $this->get('/checkout')->assertRedirect(route('login'));
    }

    // ---------------- Cash: alur berhasil ----------------

    public function test_checkout_cash_berhasil_membuat_pesanan_dan_detail(): void
    {
        $this->post('/checkout', $this->payload())->assertSessionHasNoErrors();

        $pesanan = Pesanan::firstOrFail();

        $this->assertSame($this->pembeli->id_pembeli, (int) $pesanan->pembeli_id);
        $this->assertSame('Budi Santoso', $pesanan->nama_penerima);
        $this->assertSame('081234567890', $pesanan->no_telp);
        $this->assertSame('Menunggu', $pesanan->status);
        $this->assertSame('Cash', $pesanan->metode_pembayaran);
        $this->assertSame('Belum Dibayar', $pesanan->status_pembayaran);
        $this->assertNull($pesanan->dibayar_pada);
        $this->assertEquals(90000, $pesanan->total_harga); // 2 x Small 45.000

        $detail = DetailPesanan::firstOrFail();

        $this->assertSame($pesanan->id_pesanan, (int) $detail->pesanan_id);
        $this->assertSame($this->pizza->id, (int) $detail->product_id);
        $this->assertSame(2, (int) $detail->jumlah);
        $this->assertSame('Small', $detail->ukuran);
        $this->assertEquals(45000, $detail->harga);
        $this->assertEquals(90000, $detail->subtotal);
    }

    public function test_checkout_cash_mengarahkan_ke_halaman_selesai(): void
    {
        $respon = $this->post('/checkout', $this->payload());

        $pesanan = Pesanan::firstOrFail();

        $respon->assertRedirect(route('checkout.selesai', $pesanan->id_pesanan))
            ->assertSessionHas('success', 'Pesanan berhasil dibuat!');
    }

    public function test_checkout_mengurangi_stok_dan_mencatat_riwayat_terjual(): void
    {
        $this->post('/checkout', $this->payload());

        $this->assertSame(8, $this->stokProduk($this->pizza));
        $this->assertDatabaseHas('stoks', [
            'product_id'  => $this->pizza->id,
            'jumlah_stok' => -2,
            'status_stok' => 'Terjual',
        ]);
    }

    public function test_checkout_memperbarui_profil_pembeli(): void
    {
        $this->post('/checkout', $this->payload(['nama_penerima' => 'Nama Baru', 'no_telp' => '085711112222']));

        $this->pembeli->refresh();

        $this->assertSame('Nama Baru', $this->pembeli->nama);
        $this->assertSame('085711112222', $this->pembeli->no_telp);
    }

    public function test_email_pesanan_selalu_memakai_email_akun_yang_login(): void
    {
        $this->post('/checkout', $this->payload(['email' => 'orang-lain@mozza.test']));

        $this->assertSame('budi@mozza.test', Pesanan::firstOrFail()->email);
    }

    public function test_produk_tanpa_ukuran_memakai_harga_dasar_produk(): void
    {
        $cemilan = $this->buatProduk(['nama' => 'Tape Bakar', 'kategori' => 'Cemilan', 'price' => 15000], [], 5);

        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $cemilan->id, 'qty' => 3],
        ]]))->assertSessionHasNoErrors();

        $this->assertEquals(45000, Pesanan::firstOrFail()->total_harga);
        $this->assertNull(DetailPesanan::firstOrFail()->ukuran);
    }

    public function test_ukuran_bisa_dipilih_lewat_size_id(): void
    {
        $medium = $this->pizza->sizes()->where('nama', 'Medium')->first();

        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 1, 'size_id' => $medium->id],
        ]]))->assertSessionHasNoErrors();

        $this->assertSame('Medium', DetailPesanan::firstOrFail()->ukuran);
        $this->assertEquals(60000, Pesanan::firstOrFail()->total_harga);
    }

    public function test_beberapa_item_dihitung_total_dan_stok_masing_masing(): void
    {
        $cemilan = $this->buatProduk(['nama' => 'Singkong Keju', 'kategori' => 'Cemilan', 'price' => 20000], [], 4);

        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 1, 'size' => 'Medium', 'notes' => 'Tanpa bawang'],
            ['product_id' => $cemilan->id, 'qty' => 2],
        ]]));

        $this->assertEquals(100000, Pesanan::firstOrFail()->total_harga); // 60.000 + 2 x 20.000
        $this->assertSame(2, DetailPesanan::count());
        $this->assertSame(9, $this->stokProduk($this->pizza));
        $this->assertSame(2, $this->stokProduk($cemilan));
        $this->assertSame('Tanpa bawang', DetailPesanan::where('product_id', $this->pizza->id)->value('catatan'));
    }

    // ---------------- Topping ----------------

    public function test_topping_menambah_harga_satuan_pizza_dan_tersimpan_di_detail(): void
    {
        $beef = Topping::create(['nama' => 'Beef', 'harga' => 8000]);
        $keju = Topping::create(['nama' => 'Keju', 'harga' => 5000]);

        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 2, 'size' => 'Small', 'toppings' => [$beef->id, $keju->id]],
        ]]))->assertSessionHasNoErrors();

        // (45.000 + 8.000 + 5.000) x 2
        $this->assertEquals(116000, Pesanan::firstOrFail()->total_harga);

        $detail = DetailPesanan::firstOrFail();
        $this->assertEquals(58000, $detail->harga);
        $this->assertSame(['Beef', 'Keju'], collect($detail->toppings)->pluck('nama')->all());
    }

    public function test_topping_yang_sama_dikirim_dua_kali_hanya_dihitung_sekali(): void
    {
        $beef = Topping::create(['nama' => 'Beef', 'harga' => 8000]);

        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 1, 'size' => 'Small', 'toppings' => [$beef->id, $beef->id]],
        ]]));

        $this->assertEquals(53000, Pesanan::firstOrFail()->total_harga);
    }

    public function test_topping_diabaikan_untuk_produk_selain_pizza(): void
    {
        $beef = Topping::create(['nama' => 'Beef', 'harga' => 8000]);
        $cemilan = $this->buatProduk(['kategori' => 'Cemilan', 'price' => 15000], [], 5);

        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $cemilan->id, 'qty' => 1, 'toppings' => [$beef->id]],
        ]]));

        $this->assertEquals(15000, Pesanan::firstOrFail()->total_harga);
        $this->assertNull(DetailPesanan::firstOrFail()->toppings);
    }

    public function test_topping_sold_out_menggagalkan_checkout(): void
    {
        $habis = Topping::create(['nama' => 'Jamur', 'harga' => 6000, 'sold_out' => true]);

        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 1, 'size' => 'Small', 'toppings' => [$habis->id]],
        ]]))->assertSessionHasErrors(['topping_' . $habis->id => 'Topping Jamur sedang Sold Out.']);

        $this->assertSame(0, Pesanan::count());
        $this->assertSame(10, $this->stokProduk($this->pizza));
    }

    public function test_topping_yang_tidak_ada_ditolak_validasi(): void
    {
        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 1, 'size' => 'Small', 'toppings' => [9999]],
        ]]))->assertSessionHasErrors('items.0.toppings.0');
    }

    // ---------------- Stok ----------------

    public function test_checkout_ditolak_jika_stok_produk_habis(): void
    {
        $habis = $this->buatProduk(['nama' => 'Long Pizza', 'kategori' => 'Cemilan'], [], 0);

        $this->post('/checkout', $this->payload(['items' => [['product_id' => $habis->id, 'qty' => 1]]]))
            ->assertSessionHasErrors(['stok_' . $habis->id => 'Long Pizza sedang kehabisan stok.']);

        $this->assertSame(0, Pesanan::count());
    }

    public function test_checkout_ditolak_jika_jumlah_melebihi_stok(): void
    {
        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 11, 'size' => 'Small'],
        ]]))->assertSessionHasErrors([
            'stok_' . $this->pizza->id => 'Jumlah pesanan Original Mozza melebihi stok yang tersedia (10).',
        ]);

        $this->assertSame(0, Pesanan::count());
        $this->assertSame(10, $this->stokProduk($this->pizza));
    }

    public function test_stok_habis_tepat_saat_jumlah_sama_dengan_stok(): void
    {
        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 10, 'size' => 'Small'],
        ]]))->assertSessionHasNoErrors();

        $this->assertSame(0, $this->stokProduk($this->pizza));
        $this->assertTrue($this->pizza->fresh()->isSoldOut());
    }

    public function test_item_produk_sama_di_keranjang_dijumlahkan_saat_cek_stok(): void
    {
        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 6, 'size' => 'Small'],
            ['product_id' => $this->pizza->id, 'qty' => 6, 'size' => 'Medium'],
        ]]))->assertSessionHasErrors('stok_' . $this->pizza->id);

        $this->assertSame(0, Pesanan::count());
    }

    public function test_pesanan_kedua_tidak_bisa_memakai_stok_yang_sudah_terpakai(): void
    {
        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 8, 'size' => 'Small'],
        ]]))->assertSessionHasNoErrors();

        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 3, 'size' => 'Small'],
        ]]))->assertSessionHasErrors('stok_' . $this->pizza->id);

        $this->assertSame(1, Pesanan::count());
        $this->assertSame(2, $this->stokProduk($this->pizza));
    }

    public function test_stok_semua_produk_tidak_berkurang_jika_salah_satu_item_gagal(): void
    {
        $cemilan = $this->buatProduk(['kategori' => 'Cemilan'], [], 1);

        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 2, 'size' => 'Small'],
            ['product_id' => $cemilan->id, 'qty' => 5],
        ]]))->assertSessionHasErrors('stok_' . $cemilan->id);

        $this->assertSame(10, $this->stokProduk($this->pizza));
        $this->assertSame(1, $this->stokProduk($cemilan));
        $this->assertSame(0, DetailPesanan::count());
    }

    // ---------------- Ukuran ----------------

    public function test_produk_berukuran_wajib_memilih_ukuran(): void
    {
        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 1],
        ]]))->assertSessionHasErrors(['ukuran_' . $this->pizza->id => 'Silakan pilih ukuran untuk Original Mozza.']);

        $this->assertSame(0, Pesanan::count());
    }

    public function test_ukuran_yang_tidak_tersedia_ditolak(): void
    {
        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 1, 'size' => 'Jumbo'],
        ]]))->assertSessionHasErrors('ukuran_' . $this->pizza->id);
    }

    // ---------------- Jenis pesanan & alamat ----------------

    public function test_delivery_wajib_mengisi_alamat(): void
    {
        $this->post('/checkout', $this->payload(['jenis_pesanan' => 'Delivery']))
            ->assertSessionHasErrors(['alamat' => 'Alamat wajib diisi untuk pesanan Delivery.']);

        $this->assertSame(0, Pesanan::count());
    }

    public function test_delivery_menyimpan_alamat_ke_pesanan_dan_profil_pembeli(): void
    {
        $this->post('/checkout', $this->payload(['jenis_pesanan' => 'Delivery', 'alamat' => 'Jl. Pelita 9']));

        $this->assertSame('Jl. Pelita 9', Pesanan::firstOrFail()->alamat);
        $this->assertSame('Jl. Pelita 9', $this->pembeli->fresh()->alamat);
    }

    public function test_pesanan_bukan_delivery_tidak_menyimpan_alamat(): void
    {
        $this->post('/checkout', $this->payload(['jenis_pesanan' => 'Dibungkus', 'alamat' => 'Jl. Abaikan 1']));

        $this->assertNull(Pesanan::firstOrFail()->alamat);
        $this->assertSame('Jl. Uji Coba No. 1', $this->pembeli->fresh()->alamat, 'Alamat profil tidak boleh berubah.');
    }

    // ---------------- Validasi ----------------

    public function test_keranjang_kosong_ditolak(): void
    {
        $this->post('/checkout', $this->payload(['items' => []]))
            ->assertSessionHasErrors(['items' => 'Keranjang pesanan masih kosong.']);

        $payload = $this->payload();
        unset($payload['items']);
        $this->post('/checkout', $payload)->assertSessionHasErrors('items');
    }

    public function test_produk_yang_tidak_ada_ditolak(): void
    {
        $this->post('/checkout', $this->payload(['items' => [['product_id' => 9999, 'qty' => 1]]]))
            ->assertSessionHasErrors('items.0.product_id');
    }

    public function test_jumlah_pesanan_harus_antara_1_dan_99(): void
    {
        foreach ([0, -1, 100, 'banyak'] as $qty) {
            $this->post('/checkout', $this->payload(['items' => [
                ['product_id' => $this->pizza->id, 'qty' => $qty, 'size' => 'Small'],
            ]]))->assertSessionHasErrors('items.0.qty');
        }

        $this->assertSame(0, Pesanan::count());
    }

    public function test_catatan_item_maksimal_200_karakter(): void
    {
        $this->post('/checkout', $this->payload(['items' => [
            ['product_id' => $this->pizza->id, 'qty' => 1, 'size' => 'Small', 'notes' => str_repeat('a', 201)],
        ]]))->assertSessionHasErrors('items.0.notes');
    }

    public function test_nama_penerima_wajib_dan_maksimal_100_karakter(): void
    {
        $this->post('/checkout', $this->payload(['nama_penerima' => '']))->assertSessionHasErrors('nama_penerima');
        $this->post('/checkout', $this->payload(['nama_penerima' => str_repeat('a', 101)]))->assertSessionHasErrors('nama_penerima');
    }

    public function test_format_nomor_hp_divalidasi(): void
    {
        $this->post('/checkout', $this->payload(['no_telp' => '']))->assertSessionHasErrors('no_telp');

        foreach (['6281234567890', '+6281234567890', '0712345678', '08123', '0812345678901234', '08123abc789'] as $salah) {
            $this->post('/checkout', $this->payload(['no_telp' => $salah]))
                ->assertSessionHasErrors(['no_telp' => 'Nomor HP harus diawali 08 dan berisi 9–14 digit.']);
        }

        foreach (['081234567', '08123456789012'] as $benar) {
            $this->post('/checkout', $this->payload(['no_telp' => $benar]))
                ->assertSessionHasNoErrors();
        }
    }

    public function test_jenis_pesanan_dan_metode_pembayaran_hanya_nilai_yang_diizinkan(): void
    {
        $this->post('/checkout', $this->payload(['jenis_pesanan' => 'Ambil sendiri']))->assertSessionHasErrors('jenis_pesanan');
        $this->post('/checkout', $this->payload(['jenis_pesanan' => '']))->assertSessionHasErrors('jenis_pesanan');
        $this->post('/checkout', $this->payload(['metode_pembayaran' => 'Transfer']))->assertSessionHasErrors('metode_pembayaran');

        $payload = $this->payload();
        unset($payload['metode_pembayaran']);
        $this->post('/checkout', $payload)
            ->assertSessionHasErrors(['metode_pembayaran' => 'Silakan pilih metode pembayaran.']);
    }

    public function test_catatan_pesanan_disimpan_dan_dibatasi_500_karakter(): void
    {
        $this->post('/checkout', $this->payload(['catatan' => 'Pedas ya']));
        $this->assertSame('Pedas ya', Pesanan::firstOrFail()->catatan);

        $this->post('/checkout', $this->payload(['catatan' => str_repeat('a', 501)]))
            ->assertSessionHasErrors('catatan');
    }

    public function test_checkout_oleh_tamu_ditolak_dan_tidak_membuat_pesanan(): void
    {
        $this->flushSession();

        $this->post('/checkout', $this->payload())->assertRedirect(route('login'));

        $this->assertSame(0, Pesanan::count());
    }

    public function test_checkout_oleh_admin_ditolak(): void
    {
        $this->flushSession();
        $this->masukSebagaiAdmin();

        $this->post('/checkout', $this->payload())->assertRedirect(route('login'));

        $this->assertSame(0, Pesanan::count());
    }

    // ---------------- Midtrans ----------------

    public function test_checkout_midtrans_tanpa_server_key_tetap_menyimpan_pesanan_dengan_peringatan(): void
    {
        $this->kosongkanServerKeyMidtrans();

        $respon = $this->post('/checkout', $this->payload(['metode_pembayaran' => 'Midtrans']));

        $pesanan = Pesanan::firstOrFail();

        $this->assertSame('Midtrans', $pesanan->metode_pembayaran);
        $this->assertSame('Menunggu Pembayaran', $pesanan->status_pembayaran);
        $this->assertNull($pesanan->snap_token);

        $respon->assertRedirect(route('checkout.selesai', $pesanan->id_pesanan))
            ->assertSessionHas('warning');
    }

    // ---------------- Halaman selesai ----------------

    public function test_halaman_selesai_menampilkan_pesanan_milik_sendiri(): void
    {
        $this->post('/checkout', $this->payload());
        $pesanan = Pesanan::firstOrFail();

        $this->get("/checkout/selesai/{$pesanan->id_pesanan}")
            ->assertOk()
            ->assertViewIs('checkout.selesai')
            ->assertViewHas('items', fn ($items) => $items->count() === 1
                && $items->first()['nama'] === 'Original Mozza'
                && $items->first()['ukuran'] === 'Small'
                && $items->first()['jumlah'] === 2);
    }

    public function test_halaman_selesai_milik_pembeli_lain_dilarang(): void
    {
        $lain = $this->buatPembeli();
        $pesananLain = $this->buatPesanan(['pembeli_id' => $lain->id_pembeli]);

        $this->get("/checkout/selesai/{$pesananLain->id_pesanan}")->assertForbidden();
    }

    public function test_halaman_selesai_pesanan_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->get('/checkout/selesai/9999')->assertNotFound();
    }
}
