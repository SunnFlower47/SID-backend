<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DesaSetting;
use App\Models\SuratPengajuan;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class VerifikasiSuratApiController extends Controller
{
    /**
     * Verifikasi surat berdasarkan QR token
     *
     * @param  string  $token
     * @return JsonResponse
     */
    public function verify($token)
    {
        // Cari surat berdasarkan qr_token
        $surat = SuratPengajuan::with(['penduduk'])->where('qr_token', $token)->first();

        if (! $surat) {
            return response()->json([
                'success' => false,
                'message' => 'Surat tidak ditemukan atau tidak valid.',
            ], 404);
        }

        // Ambil nama desa dari settings
        $desaName = DesaSetting::getValue('nama_desa', 'Desa Cibatu');

        // Gunakan attribute surat_type_name
        $jenisSurat = $surat->surat_type_name;

        $desaInfo = DesaSetting::getDesaInfo();

        $namaPemohon = $surat->penduduk ? $surat->penduduk->nama : 'Tidak diketahui';
        $maskedName = $this->maskName($namaPemohon);

        return response()->json([
            'success' => true,
            'message' => 'Surat Terverifikasi Asli',
            'data' => [
                'desa' => $desaInfo['nama_desa'] ?? 'Cibatu',
                'nomor_surat' => $surat->nomor_surat,
                'jenis_surat' => $jenisSurat,
                'tanggal_surat' => $surat->tanggal_surat ? Carbon::parse($surat->tanggal_surat)->isoFormat('D MMMM Y') : null,
                'nama_pemohon' => $maskedName,
                'status' => 'Asli & Tercatat di Sistem',
                'is_tte' => $surat->is_tte,
                'is_tte_signed' => ! empty($surat->signed_pdf_path),
            ],
        ]);
    }

    /**
     * Mask name for privacy
     */
    private function maskName($name)
    {
        $words = explode(' ', $name);
        $maskedWords = array_map(function ($word) {
            if (strlen($word) <= 3) {
                return $word;
            }

            return substr($word, 0, 3).str_repeat('*', strlen($word) - 3);
        }, $words);

        return implode(' ', $maskedWords);
    }
}
