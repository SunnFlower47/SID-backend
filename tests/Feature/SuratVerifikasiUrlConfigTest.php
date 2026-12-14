<?php

namespace Tests\Feature;

use App\Models\DesaSetting;
use App\Models\SuratPengajuan;
use App\Services\Pelayanan\SuratPengajuanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class SuratVerifikasiUrlConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_surat_verification_link_and_qr_use_env_app_url_not_hardcoded_desa_website(): void
    {
        DesaSetting::setValue('website', 'https://desa-cibatu.id');
        Config::set('app.url', 'https://surat-dev.example.test');
        Config::set('app.verifikasi_url', null);

        $pengajuan = SuratPengajuan::create([
            'nik_pengaju' => '3214010101900001',
            'nama_pengaju' => 'Warga Uji Verifikasi',
            'jenis_surat' => 'sku',
            'tanggal_surat' => now()->toDateString(),
            'status' => 'selesai',
            'qr_token' => 'token-uji-env-1234',
        ]);

        /** @var SuratPengajuanService $service */
        $service = app(SuratPengajuanService::class);
        $data = $service->buildSuratData($pengajuan);

        $this->assertSame('https://surat-dev.example.test/verifikasi/surat/token-uji-env-1234', $data['link_verifikasi']);
        $this->assertStringNotContainsString('desa-cibatu.id', $data['link_verifikasi']);
        $this->assertFileExists($data['qr_code']['path']);

        $firstQrPath = $data['qr_code']['path'];

        // Override via SURAT_VERIFIKASI_URL menghasilkan link baru & path QR baru (tidak memakai cache stale)
        Config::set('app.verifikasi_url', 'https://verifikasi.pemdescibatu.example');
        $dataOverride = $service->buildSuratData($pengajuan);

        $this->assertSame('https://verifikasi.pemdescibatu.example/verifikasi/surat/token-uji-env-1234', $dataOverride['link_verifikasi']);
        $this->assertNotSame($firstQrPath, $dataOverride['qr_code']['path']);
        $this->assertFileExists($dataOverride['qr_code']['path']);

        @unlink($firstQrPath);
        @unlink($dataOverride['qr_code']['path']);
    }

    public function test_tte_controller_uses_env_verification_base_url_without_broken_route_name(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/TteController.php'));
        $this->assertIsString($source);
        $this->assertStringNotContainsString("route('verifikasi-surat'", $source);
        $this->assertStringContainsString("config('app.verifikasi_url')", $source);
    }

    public function test_verifikasi_surat_web_page_renders_valid_and_invalid_token_without_vite_exception(): void
    {
        $pengajuan = SuratPengajuan::create([
            'nik_pengaju' => '3214010101900001',
            'nama_pengaju' => 'Warga Uji Verifikasi',
            'jenis_surat' => 'sku',
            'nomor_surat' => '470/002/DS/XII/2026',
            'tanggal_surat' => now()->toDateString(),
            'status' => 'selesai',
            'qr_token' => 'token-valid-web-123',
        ]);

        $validResponse = $this->get('/verifikasi/surat/'.$pengajuan->qr_token);
        $validResponse->assertOk();
        $validResponse->assertSee('Surat Asli');
        $validResponse->assertSee('470/002/DS/XII/2026');

        $invalidResponse = $this->get('/verifikasi/surat/token-tidak-ada-999');
        $invalidResponse->assertOk();
        $invalidResponse->assertSee('Surat Tidak Valid');
    }
}
