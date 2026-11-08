<?php

namespace Tests\Feature;

use App\Models\Penduduk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class BantuanSosialNoPiiLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_bansos_check_validates_nik_and_birthdate_without_logging_pii()
    {
        $penduduk = Penduduk::factory()->create([
            'nik' => '3205010101900001',
            'tanggal_lahir' => '1990-01-01',
            'nama' => 'Budi Santoso',
        ]);

        Log::spy();

        $response = $this->withoutMiddleware()
            ->postJson('/api/v1/bantuan-sosial/check', [
                'nik' => '3205010101900001',
                'tanggal_lahir' => '1990-01-01',
            ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        // Verifikasi tidak ada logging yang memuat NIK warga secara plaintext di context array
        Log::shouldNotHaveReceived('info', function ($message, $context = []) {
            return is_array($context) && (isset($context['nik']) || isset($context['db_tanggal_lahir']) || isset($context['request_tanggal_lahir']));
        });
    }

    public function test_bansos_check_fails_on_birthdate_mismatch_without_logging_pii()
    {
        $penduduk = Penduduk::factory()->create([
            'nik' => '3205010101900002',
            'tanggal_lahir' => '1990-01-01',
        ]);

        Log::spy();

        $response = $this->withoutMiddleware()
            ->postJson('/api/v1/bantuan-sosial/check', [
                'nik' => '3205010101900002',
                'tanggal_lahir' => '1995-12-12',
            ]);

        $response->assertStatus(404);
        $response->assertJson([
            'success' => false,
            'message' => 'Data tidak ditemukan atau tanggal lahir tidak sesuai.',
        ]);

        Log::shouldNotHaveReceived('info', function ($message, $context = []) {
            return is_array($context) && (isset($context['nik']) || isset($context['db_tanggal_lahir']));
        });
    }
}
