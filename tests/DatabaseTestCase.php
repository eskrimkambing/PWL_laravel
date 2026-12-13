<?php

namespace Tests;

use App\Models\Admin;
use App\Models\DetailPesanan;
use App\Models\Pembeli;
use App\Models\Pesanan;
use App\Models\Product;
use App\Models\ProductSize;
use App\Models\Stok;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Basis semua feature test yang butuh database.
 *
 * Kenapa tidak memakai RefreshDatabase?
 * Beberapa migrasi proyek ini memakai perintah khusus MySQL
 * (mis. "SHOW COLUMNS" di izinkan_checkout_tamu), sehingga tidak bisa
 * dijalankan di SQLite :memory: yang dipakai phpunit.xml. Karena itu skema
 * akhir (hasil gabungan seluruh migrasi) dibuat langsung di setUp().
 * Database MySQL asli milikmu TIDAK disentuh sama sekali.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->buatSkema();
    }

    protected function buatSkema(): void
    {
        Schema::create('products', function ($t) {
            $t->id();
            $t->string('nama');
            $t->string('kategori');
            $t->decimal('price', 10, 2);
            $t->string('portion');
            $t->text('deskripsi')->nullable();
            $t->longText('image')->nullable();
            $t->timestamps();
        });

        Schema::create('product_sizes', function ($t) {
            $t->id();
            $t->unsignedBigInteger('product_id');
            $t->string('nama', 50);
            $t->decimal('harga', 12, 2);
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->timestamps();
        });

        Schema::create('toppings', function ($t) {
            $t->id();
            $t->string('nama', 100);
            $t->decimal('harga', 12, 2)->default(0);
            $t->boolean('sold_out')->default(false);
            $t->timestamps();
        });

        Schema::create('kategoris', function ($t) {
            $t->id('id_kategori');
            $t->string('nama_kategori', 100);
            $t->timestamps();
        });

        Schema::create('admin', function ($t) {
            $t->id('id_admin');
            $t->string('email', 100)->unique();
            $t->string('password', 255);
            $t->string('nama', 255)->nullable();
            $t->longText('foto')->nullable();
        });

        Schema::create('pembeli', function ($t) {
            $t->id('id_pembeli');
            $t->string('email', 100)->unique();
            $t->string('password', 255);
            $t->string('nama', 100)->nullable();
            $t->string('no_telp', 20)->nullable();
            $t->text('alamat')->nullable();
            $t->longText('foto')->nullable();
        });

        Schema::create('pesanans', function ($t) {
            $t->id('id_pesanan');
            $t->unsignedBigInteger('pembeli_id')->nullable();
            $t->string('nama_penerima')->nullable();
            $t->text('alamat')->nullable();
            $t->string('no_telp')->nullable();
            $t->string('email', 100)->nullable();
            $t->text('catatan')->nullable();
            $t->decimal('total_harga', 12, 2);
            $t->string('jenis_pesanan', 50);
            $t->string('status', 50)->default('Menunggu');
            $t->string('snap_token')->nullable();
            $t->string('status_pembayaran')->default('Belum Dibayar');
            $t->string('metode_pembayaran')->nullable();
            $t->timestamp('dibayar_pada')->nullable();
            $t->string('alasan_batal', 255)->nullable();
            $t->timestamps();
        });

        Schema::create('detail_pesanans', function ($t) {
            $t->id();
            $t->unsignedBigInteger('pesanan_id');
            $t->unsignedBigInteger('product_id');
            $t->integer('jumlah');
            $t->decimal('harga', 12, 2);
            $t->decimal('subtotal', 12, 2);
            $t->string('ukuran', 20)->nullable();
            $t->string('catatan', 200)->nullable();
            $t->text('toppings')->nullable();
            $t->timestamps();
        });

        Schema::create('stoks', function ($t) {
            $t->id('id_stok');
            $t->unsignedBigInteger('product_id');
            $t->date('tanggal_stok')->nullable();
            $t->integer('jumlah_stok')->default(0);
            $t->string('status_stok', 50)->default('Tersedia');
            $t->timestamps();
        });

        Schema::create('ahp_settings', function ($t) {
            $t->id();
            $t->decimal('c1_c2', 12, 6)->default(0.333333);
            $t->decimal('c1_c3', 12, 6)->default(3);
            $t->decimal('c2_c3', 12, 6)->default(5);
            $t->timestamps();
        });
    }

    // ------------------------------------------------------------------
    // Login lewat session (aplikasi ini memakai session('role'), bukan Auth)
    // ------------------------------------------------------------------

    protected function buatAdmin(array $atribut = []): Admin
    {
        return Admin::create(array_merge([
            'email'    => 'admin' . uniqid() . '@mozza.test',
            'password' => Hash::make('rahasia123'),
            'nama'     => 'Admin Uji',
        ], $atribut));
    }

    protected function buatPembeli(array $atribut = []): Pembeli
    {
        return Pembeli::create(array_merge([
            'email'    => 'pembeli' . uniqid() . '@mozza.test',
            'password' => Hash::make('rahasia123'),
            'nama'     => 'Pembeli Uji',
            'no_telp'  => '081234567890',
            'alamat'   => 'Jl. Uji Coba No. 1',
        ], $atribut));
    }

    protected function masukSebagaiAdmin(array $atribut = []): Admin
    {
        $admin = $this->buatAdmin($atribut);

        $this->withSession([
            'role'    => 'admin',
            'user_id' => $admin->id_admin,
            'email'   => $admin->email,
        ]);

        return $admin;
    }

    protected function masukSebagaiPembeli(array $atribut = []): Pembeli
    {
        $pembeli = $this->buatPembeli($atribut);

        $this->withSession([
            'role'    => 'pembeli',
            'user_id' => $pembeli->id_pembeli,
            'email'   => $pembeli->email,
        ]);

        return $pembeli;
    }

    // ------------------------------------------------------------------
    // Pembuat data
    // ------------------------------------------------------------------

    /**
     * @param array $sizes contoh: [['Small', 50000], ['Medium', 60000]]
     * @param int|null $stok jumlah stok awal (null = tanpa baris stok)
     */
    protected function buatProduk(array $atribut = [], array $sizes = [], ?int $stok = null): Product
    {
        $produk = Product::create(array_merge([
            'nama'      => 'Produk ' . uniqid(),
            'kategori'  => 'Pizza',
            'price'     => 50000,
            'portion'   => '',
            'deskripsi' => null,
        ], $atribut));

        foreach ($sizes as $i => [$nama, $harga]) {
            ProductSize::create([
                'product_id' => $produk->id,
                'nama'       => $nama,
                'harga'      => $harga,
                'urutan'     => $i,
            ]);
        }

        if ($stok !== null) {
            $this->tambahStok($produk, $stok);
        }

        return $produk;
    }

    protected function tambahStok(Product $produk, int $jumlah, string $status = 'Tersedia'): Stok
    {
        return Stok::create([
            'product_id'   => $produk->id,
            'tanggal_stok' => now()->toDateString(),
            'jumlah_stok'  => $jumlah,
            'status_stok'  => $status,
        ]);
    }

    protected function stokProduk(Product $produk): int
    {
        return (int) Stok::where('product_id', $produk->id)->sum('jumlah_stok');
    }

    /**
     * Buat pesanan langsung ke database (tanpa lewat checkout).
     * Gunakan kunci 'created_at' untuk mengatur tanggal pesanan.
     */
    protected function buatPesanan(array $atribut = [], array $detail = []): Pesanan
    {
        $createdAt = $atribut['created_at'] ?? null;
        unset($atribut['created_at']);

        $pesanan = Pesanan::forceCreate(array_merge([
            'pembeli_id'        => null,
            'nama_penerima'     => 'Penerima Uji',
            'no_telp'           => '081234567890',
            'email'             => 'penerima@mozza.test',
            'total_harga'       => 50000,
            'jenis_pesanan'     => 'Makan di tempat',
            'status'            => 'Menunggu',
            'status_pembayaran' => 'Belum Dibayar',
            'metode_pembayaran' => 'Cash',
        ], $atribut));

        if ($createdAt) {
            $pesanan->forceFill([
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ])->saveQuietly();
        }

        foreach ($detail as $d) {
            $harga = $d['harga'] ?? 50000;
            $jumlah = $d['jumlah'] ?? 1;

            DetailPesanan::create([
                'pesanan_id' => $pesanan->id_pesanan,
                'product_id' => $d['product_id'],
                'jumlah'     => $jumlah,
                'harga'      => $harga,
                'subtotal'   => $d['subtotal'] ?? $harga * $jumlah,
                'ukuran'     => $d['ukuran'] ?? null,
                'toppings'   => $d['toppings'] ?? null,
            ]);
        }

        return $pesanan->fresh();
    }

    /** Gambar PNG 1x1 piksel yang valid (tanpa butuh ekstensi GD). */
    protected function isiPng(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        );
    }
}
