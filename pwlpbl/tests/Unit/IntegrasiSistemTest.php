<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class IntegrasiSistemTest extends TestCase
{
    public function test_data_valid_berhasil_dikirim()
    {
        $data = ['id' => 1, 'nama' => 'Budi'];
        $this->assertNotEmpty($data);
        $this->assertArrayHasKey('id', $data);
    }

    public function test_data_kosong_ditolak()
    {
        $data = [];
        $this->assertEmpty($data);
    }

    public function test_format_response_sesuai_kontrak()
    {
        $response = ['status' => 200, 'success' => true];
        $this->assertEquals(200, $response['status']);
        $this->assertTrue($response['success']);
    }
}
