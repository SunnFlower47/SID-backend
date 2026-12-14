<?php

namespace Tests\Feature;

use App\Models\Penduduk;
use App\Models\SuratPengajuan;
use App\Services\Pelayanan\SuratPengajuanService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PdfGenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dummy_surat_with_qr_renders_valid_non_empty_pdf(): void
    {
        $penduduk = Penduduk::factory()->create();

        $qrToken = (string) Str::uuid();
        $suratPengajuan = SuratPengajuan::create([
            'penduduk_id' => $penduduk->id,
            'nik_pengaju' => $penduduk->nik,
            'nama_pengaju' => $penduduk->nama,
            'jenis_surat' => 'pengantar',
            'nomor_surat' => '470/001/DS/XI/2026',
            'keperluan' => 'Administrasi Uji PDF',
            'tanggal_surat' => now()->toDateString(),
            'status' => 'selesai',
            'qr_token' => $qrToken,
        ]);

        $baseUrl = config('app.verifikasi_url') ?: config('app.url');
        $expectedLink = rtrim((string) $baseUrl, '/').'/verifikasi/surat/'.$qrToken;
        $qrRelativePath = 'qr_codes/'.$qrToken.'_'.substr(sha1($expectedLink), 0, 12).'.png';

        try {
            $data = app(SuratPengajuanService::class)->buildSuratData($suratPengajuan);

            $this->assertArrayHasKey('qr_code', $data);
            $this->assertIsArray($data['qr_code']);
            $this->assertFileExists($data['qr_code']['path']);
            $this->assertTrue(Storage::disk('local')->exists($qrRelativePath));

            $qrBase64 = 'data:image/png;base64,'.base64_encode((string) file_get_contents($data['qr_code']['path']));

            $html = view('surat.templates.pengantar', [
                'desa' => [
                    'nama_desa' => $data['nama_desa'],
                    'alamat_lengkap' => $data['alamat_desa'],
                    'kode_pos' => '41183',
                    'kecamatan' => $data['kecamatan'],
                    'kabupaten' => $data['kabupaten'],
                    'provinsi' => $data['provinsi'],
                ],
                'kode_surat' => '470',
                'nomor_urut' => '001',
                'kode_desa' => 'DS-TEST',
                'bulan_romawi' => $data['bulan_romawi'],
                'tahun_surat' => $data['tahun_surat'],
                'tanggal_surat' => $suratPengajuan->tanggal_surat,
                'kepala_desa' => [
                    'nama' => fake()->name(),
                    'jabatan' => 'Kepala Desa',
                    'nip' => '198001012005011001',
                ],
                'penduduk' => $penduduk,
                'keperluan' => $suratPengajuan->keperluan,
                'tujuan' => 'Kecamatan',
                'keterangan_tambahan' => 'Dokumen uji generate PDF dengan QR',
                'template_settings' => [
                    'footer' => 'Demikian surat ini dibuat untuk dipergunakan sebagaimana mestinya.',
                ],
            ])->render();

            $htmlWithQr = str_replace(
                '</body>',
                '<div style="margin-top:16px;"><img src="'.$qrBase64.'" alt="QR Verifikasi" width="80" height="80"></div></body>',
                $html
            );

            $pdfOutput = Pdf::loadHTML($htmlWithQr)->output();

            $this->assertNotEmpty($pdfOutput);
            $this->assertGreaterThan(1000, strlen($pdfOutput));
            $this->assertStringStartsWith('%PDF-', $pdfOutput);
            $this->assertStringContainsString('%%EOF', $pdfOutput);
        } finally {
            Storage::disk('local')->delete($qrRelativePath);
        }
    }
}
