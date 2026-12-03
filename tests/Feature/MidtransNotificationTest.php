<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Unit test integrasi sistem: MidtransNotificationController@handle
 * (webhook dari payment gateway Midtrans -> sistem pesanan).
 *
 * Test ini TIDAK butuh database maupun koneksi internet:
 * - Midtrans\Notification di-mock (seolah-olah Midtrans mengirim notifikasi)
 * - Model Pesanan di-mock
 * - DB::transaction dijalankan langsung
 *
 * Setiap test dijalankan di proses terpisah karena memakai mock
 * 'overload:' dan 'alias:' yang tidak boleh bentrok antar test.
 */
class MidtransNotificationTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /** Siapkan notifikasi Midtrans palsu. */
    private function fakeNotification(string $orderId, string $status): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test']);

        // Class Notification palsu: properti biasa, sama seperti class asli Midtrans
        // (yang membaca JSON dari php://input lalu mengisi properti).
        // Aman dideklarasikan di sini karena tiap test jalan di proses terpisah.
        $GLOBALS['fake_midtrans'] = [
            'order_id' => $orderId,
            'transaction_status' => $status,
        ];

        if (!class_exists('Midtrans\Notification', false)) {
            eval('
                namespace Midtrans;
                class Notification {
                    public $order_id;
                    public $transaction_status;
                    public function __construct() {
                        $data = $GLOBALS["fake_midtrans"];
                        $this->order_id = $data["order_id"];
                        $this->transaction_status = $data["transaction_status"];
                    }
                }
            ');
        }
    }

    /**
     * Siapkan model Pesanan palsu.
     * $expectedUpdate = array yang HARUS dikirim ke update(), atau null kalau update() tidak boleh dipanggil.
     */
    private function fakePesanan(string $statusAwal, ?array $expectedUpdate): void
    {
        $pesanan = Mockery::mock();
        $pesanan->status_pembayaran = $statusAwal;

        if ($expectedUpdate === null) {
            $pesanan->shouldNotReceive('update');
        } else {
            $pesanan->shouldReceive('update')->once()->with(
                Mockery::on(function ($data) use ($expectedUpdate) {
                    foreach ($expectedUpdate as $key => $value) {
                        if ($key === 'dibayar_pada' && $value === 'NOT_NULL') {
                            if (empty($data[$key])) {
                                return false;
                            }
                            continue;
                        }
                        if (!array_key_exists($key, $data) || $data[$key] !== $value) {
                            return false;
                        }
                    }
                    return true;
                })
            );
        }

        $builder = Mockery::mock();
        $builder->shouldReceive('lockForUpdate')->andReturnSelf();
        $builder->shouldReceive('first')->andReturn($pesanan);

        $model = Mockery::mock('alias:App\Models\Pesanan');
        $model->shouldReceive('where')->with('id_pesanan', 5)->andReturn($builder);

        DB::shouldReceive('transaction')->once()->andReturnUsing(fn ($callback) => $callback());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_server_key_kosong_mengembalikan_500(): void
    {
        config(['services.midtrans.server_key' => null]);
        $_ENV['MIDTRANS_SERVER_KEY'] = '';
        $_SERVER['MIDTRANS_SERVER_KEY'] = '';
        Log::spy();

        $response = $this->postJson('/midtrans/notification', []);

        $response->assertStatus(500);
        $response->assertJson(['message' => 'Gagal memproses notifikasi.']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_order_id_dengan_format_salah_ditolak_400(): void
    {
        $this->fakeNotification('INV-999', 'settlement');

        $response = $this->postJson('/midtrans/notification', []);

        $response->assertStatus(400);
        $response->assertJson(['message' => 'Order ID tidak valid.']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_settlement_mengubah_status_menjadi_dibayar(): void
    {
        $this->fakeNotification('PZM-5', 'settlement');
        $this->fakePesanan('Menunggu Pembayaran', [
            'status_pembayaran' => 'Dibayar',
            'dibayar_pada' => 'NOT_NULL',
        ]);

        $response = $this->postJson('/midtrans/notification', []);

        $response->assertStatus(200);
        $response->assertJson(['message' => 'Notifikasi berhasil diproses.']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_pending_mengubah_status_menjadi_menunggu_pembayaran(): void
    {
        $this->fakeNotification('PZM-5', 'pending');
        $this->fakePesanan('Belum Dibayar', [
            'status_pembayaran' => 'Menunggu Pembayaran',
        ]);

        $response = $this->postJson('/midtrans/notification', []);

        $response->assertStatus(200);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_expire_mengubah_status_menjadi_gagal(): void
    {
        $this->fakeNotification('PZM-5', 'expire');
        $this->fakePesanan('Menunggu Pembayaran', [
            'status_pembayaran' => 'Gagal',
            'dibayar_pada' => null,
        ]);

        $response = $this->postJson('/midtrans/notification', []);

        $response->assertStatus(200);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_pesanan_yang_sudah_dibayar_tidak_diturunkan_statusnya(): void
    {
        $this->fakeNotification('PZM-5', 'expire');
        // update() tidak boleh dipanggil sama sekali
        $this->fakePesanan('Dibayar', null);

        $response = $this->postJson('/midtrans/notification', []);

        $response->assertStatus(200);
    }
}
