<?php

namespace Database\Seeders;

use App\Models\Penduduk;
use App\Models\SuratPengajuan;
use App\Models\SuratType;
use Illuminate\Database\Seeder;

class TestE2ESeeder extends Seeder
{
    public function run(): void
    {
        $penduduk = Penduduk::updateOrCreate([
            'nik' => '3201010101900001',
        ], [
            'nama' => 'Warga Uji E2E',
            'jenis_kelamin' => 'LAKI-LAKI',
            'tempat_lahir' => 'Purwakarta',
            'tanggal_lahir' => '1990-01-01',
            'agama' => 'ISLAM',
            'status_perkawinan' => 'BELUM KAWIN',
            'kedudukan_keluarga' => 'Kepala Keluarga',
        ]);

        $suratType = SuratType::firstOrCreate([
            'id' => 'keterangan-usaha',
        ], [
            'nama' => 'Surat Keterangan Usaha',
            'kode' => 'SKU',
            'deskripsi' => 'Keterangan Usaha',
            'is_active' => true,
            'is_public' => true,
        ]);

        SuratPengajuan::updateOrCreate([
            'nomor_surat' => '470/12/2026',
        ], [
            'penduduk_id' => $penduduk->id,
            'nik_pengaju' => $penduduk->nik,
            'nama_pengaju' => $penduduk->nama,
            'jenis_surat' => $suratType->nama,
            'tanggal_surat' => '2026-11-08',
            'status' => 'pending',
            'keperluan' => 'Kredit Usaha Rakyat',
        ]);
    }
}
