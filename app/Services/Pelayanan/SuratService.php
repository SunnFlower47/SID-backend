<?php

namespace App\Services\Pelayanan;

use App\Models\DesaSetting;
use App\Models\StrukturDesa;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\TemplateProcessor;

class SuratService
{
    /**
     * Generate Surat dari Template Word
     *
     * @param  string  $templateName  Nama file template di storage/app/templates/surat/
     * @param  array  $data  Data yang akan disuntikkan ke template [key => value]
     * @param  string  $outputName  Nama file hasil output
     * @param  string  $penandatangan  'kepala_desa' atau 'sekretaris_desa'
     * @return string Path file hasil output
     */
    public function generate($templateName, array $data, $outputName = null, $penandatangan = 'kepala_desa')
    {
        try {
            $templatePath = Storage::disk('local')->path('templates/surat/'.$templateName);

            if (! file_exists($templatePath)) {
                throw new Exception("Template surat tidak ditemukan di: {$templatePath}");
            }

            $templateProcessor = new TemplateProcessor($templatePath);

            // 1. Tambahkan Data Global (Desa & Penandatangan)
            $kades = StrukturDesa::where('kategori', 'kepala_desa')->where('status_aktif', true)->first();
            $sekdes = StrukturDesa::where('kategori', 'sekretaris')->where('status_aktif', true)->first();

            $namaDesa = DesaSetting::getValue('nama_desa', 'Cibatu');

            if ($penandatangan === 'kepala_desa' && $kades) {
                $data['ttd_atas'] = 'Kepala Desa '.$namaDesa;
                $data['ttd_bawah'] = strtoupper($kades->nama);
            } elseif ($penandatangan === 'sekretaris_desa' && $sekdes) {
                $data['ttd_atas'] = 'a.n. Kepala Desa '.$namaDesa;
                $data['ttd_bawah'] = strtoupper($sekdes->nama);
            } elseif ($penandatangan === 'tte') {
                // Mode TTE: area TTD dibiarkan kosong
                // BSrE akan menyematkan visualisasi QR Code / spesimen di area yang ditentukan oleh koordinat
                $data['ttd_atas'] = 'Kepala Desa '.$namaDesa;
                $data['ttd_bawah'] = strtoupper($kades->nama ?? '');
                // Tandai bahwa ini surat TTE agar template bisa merender placeholder QR
                $data['is_tte_mode'] = true;
            } else {
                $data['ttd_atas'] = 'Kepala Desa '.$namaDesa;
                $data['ttd_bawah'] = strtoupper($kades->nama ?? '....................');
            }

            // Tambahkan Alamat Desa secara Global
            if (! isset($data['alamat_desa'])) {
                $data['alamat_desa'] = DesaSetting::getValue('alamat_lengkap', 'Jl. Cibatu Km. 15, Desa Cibatu');
            }

            // 2. Tambahkan Tanggal Otomatis jika belum ada
            if (! isset($data['tanggal_surat'])) {
                $data['tanggal_surat'] = Carbon::now()->isoFormat('D MMMM Y');
            }

            // 3. Suntikkan semua data ke Word
            foreach ($data as $key => $value) {
                // Handle image values (logo/foto)
                if (is_array($value) && isset($value['type']) && $value['type'] === 'image') {
                    $templateProcessor->setImageValue($key, [
                        'path' => $value['path'],
                        'width' => $value['width'] ?? 100,
                        'height' => $value['height'] ?? 100,
                        'ratio' => $value['ratio'] ?? true,
                    ]);
                } else {
                    // Hanya suntikkan jika nilainya bukan array (kecuali image di atas)
                    if (! is_array($value)) {
                        // Cek jika ada block (misal: ${block_wali} ... ${/block_wali})
                        if (str_starts_with($key, 'block_')) {
                            if (! $value) {
                                $templateProcessor->deleteBlock($key);
                            } else {
                                $templateProcessor->cloneBlock($key, 1, true, false);
                            }
                        } else {
                            $templateProcessor->setValue($key, (string) $value);
                        }
                    }
                }
            }

            $outputName = $outputName ?? 'surat_'.time().'.docx';
            $outputPath = Storage::disk('local')->path('generated_surat/'.$outputName);

            // Pastikan folder output ada
            $outputDir = dirname($outputPath);
            if (! file_exists($outputDir)) {
                mkdir($outputDir, 0755, true);
            }

            $templateProcessor->saveAs($outputPath);

            return $outputPath;
        } catch (Exception $e) {
            throw new Exception('Gagal membuat surat: '.$e->getMessage());
        }
    }
}
