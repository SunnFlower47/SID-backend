<?php

namespace Tests\Feature;

use App\Exports\BantuanSosialExport;
use App\Exports\KartuKeluargaExport;
use App\Exports\PendudukExport;
use App\Imports\BantuanSosialImport;
use App\Imports\PendudukImport;
use App\Models\BantuanSosial;
use App\Models\Dusun;
use App\Models\KartuKeluarga;
use App\Models\Penduduk;
use App\Models\Rt;
use App\Models\Rw;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ExcelImportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_penduduk_creates_reopenable_xlsx_with_dummy_data(): void
    {
        $penduduk = Penduduk::factory()->create([
            'nama' => 'Dummy Warga Uji',
        ]);

        $relativePath = 'test_exports/penduduk_dummy.xlsx';

        try {
            $stored = Excel::store(new PendudukExport(new Request), $relativePath, 'local');
            $this->assertTrue($stored);
            $this->assertTrue(Storage::disk('local')->exists($relativePath));

            $fullPath = Storage::disk('local')->path($relativePath);
            $spreadsheet = IOFactory::load($fullPath);
            $rows = $spreadsheet->getActiveSheet()->toArray();

            $this->assertGreaterThanOrEqual(2, count($rows));
            $flattened = collect($rows)->flatten()->implode(' ');
            $this->assertStringContainsString(strtoupper($penduduk->nama), $flattened);
        } finally {
            Storage::disk('local')->delete($relativePath);
        }
    }

    public function test_export_kartu_keluarga_creates_reopenable_xlsx_with_dummy_data(): void
    {
        $kk = KartuKeluarga::factory()->create([
            'nama_kepala_keluarga' => 'Kepala Keluarga Uji',
        ]);
        Penduduk::factory()->create([
            'kartu_keluarga_id' => $kk->id,
            'nama' => 'Kepala Keluarga Uji',
            'kedudukan_keluarga' => 'Kepala Keluarga',
        ]);
        $kk->refresh();

        $relativePath = 'test_exports/kk_dummy.xlsx';

        try {
            $stored = Excel::store(new KartuKeluargaExport, $relativePath, 'local');
            $this->assertTrue($stored);
            $this->assertTrue(Storage::disk('local')->exists($relativePath));

            $fullPath = Storage::disk('local')->path($relativePath);
            $spreadsheet = IOFactory::load($fullPath);
            $rows = $spreadsheet->getActiveSheet()->toArray();

            $this->assertGreaterThanOrEqual(2, count($rows));
            $flattened = collect($rows)->flatten()->implode(' ');
            $this->assertStringContainsString($kk->nkk, $flattened);
            $this->assertStringContainsString($kk->nama_kepala_keluarga, $flattened);
        } finally {
            Storage::disk('local')->delete($relativePath);
        }
    }

    public function test_export_bantuan_sosial_creates_reopenable_xlsx_with_dummy_data(): void
    {
        $bansos = BantuanSosial::create([
            'nama_program' => 'Program Uji Bantuan Dummy',
            'jenis_bantuan' => 'Tunai',
            'deskripsi' => 'Deskripsi program dummy',
            'nilai_bantuan' => 300000,
            'periode' => '2026',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
            'kriteria_penerima' => ['Umum'],
            'sumber_dana' => 'Dana Desa',
        ]);

        $relativePath = 'test_exports/bansos_dummy.xlsx';

        try {
            $stored = Excel::store(new BantuanSosialExport, $relativePath, 'local');
            $this->assertTrue($stored);
            $this->assertTrue(Storage::disk('local')->exists($relativePath));

            $fullPath = Storage::disk('local')->path($relativePath);
            $spreadsheet = IOFactory::load($fullPath);
            $rows = $spreadsheet->getActiveSheet()->toArray();

            $this->assertGreaterThanOrEqual(2, count($rows));
            $flattened = collect($rows)->flatten()->implode(' ');
            $this->assertStringContainsString($bansos->nama_program, $flattened);
        } finally {
            Storage::disk('local')->delete($relativePath);
        }
    }

    public function test_import_bantuan_sosial_and_penduduk_from_dummy_xlsx(): void
    {
        $dusun = Dusun::factory()->create(['nama' => 'Dusun Dummy Import']);
        $rw = Rw::factory()->create(['kode' => '001', 'nama' => 'RW 001']);
        Rt::factory()->create(['rw_id' => $rw->id, 'kode' => '001', 'nama' => 'RT 001']);

        $bansosPath = 'test_exports/import_bansos_dummy.xlsx';
        $pendudukPath = 'test_exports/import_penduduk_dummy.xlsx';

        $dummyNik = fake()->unique()->numerify('################');
        $dummyNkk = fake()->unique()->numerify('################');
        $dummyNama = 'Warga Impor Dummy';

        try {
            Storage::disk('local')->makeDirectory('test_exports');

            // 1. Dummy XLSX for BantuanSosialImport
            $bansosSpreadsheet = new Spreadsheet;
            $sheet = $bansosSpreadsheet->getActiveSheet();
            $sheet->fromArray(
                [
                    ['program', 'jenis_bantuan', 'deskripsi', 'periode', 'tanggal_mulai', 'tanggal_selesai', 'status', 'sumber_dana', 'nilai_bantuan'],
                    ['BLT Dummy Uji', 'Tunai', 'Bantuan uji dummy', '2026', '2026-02-01', '2026-11-30', 'aktif', 'Dana Desa', 250000],
                ],
                null,
                'A1'
            );
            (new Xlsx($bansosSpreadsheet))->save(Storage::disk('local')->path($bansosPath));

            Excel::import(new BantuanSosialImport, Storage::disk('local')->path($bansosPath));
            $this->assertDatabaseHas('bantuan_sosials', [
                'nama_program' => 'BLT Dummy Uji',
                'jenis_bantuan' => 'Tunai',
            ]);

            // 2. Dummy XLSX for PendudukImport
            $pendudukSpreadsheet = new Spreadsheet;
            $pSheet = $pendudukSpreadsheet->getActiveSheet();
            $pSheet->fromArray(
                ['nik', 'nama', 'nkk', 'jenis_kelamin', 'tempat_lahir', 'tanggal_lahir', 'agama', 'status_perkawinan', 'kedudukan_keluarga', 'pendidikan', 'pekerjaan', 'rt', 'rw', 'dusun', 'alamat'],
                null,
                'A1'
            );
            $pSheet->setCellValueExplicit('A2', $dummyNik, DataType::TYPE_STRING);
            $pSheet->setCellValue('B2', $dummyNama);
            $pSheet->setCellValueExplicit('C2', $dummyNkk, DataType::TYPE_STRING);
            $pSheet->setCellValue('D2', 'LAKI-LAKI');
            $pSheet->setCellValue('E2', 'Kota Uji');
            $pSheet->setCellValue('F2', '1995-05-10');
            $pSheet->setCellValue('G2', 'Islam');
            $pSheet->setCellValue('H2', 'Kawin');
            $pSheet->setCellValue('I2', 'Kepala Keluarga');
            $pSheet->setCellValue('J2', 'SMA/Sederajat');
            $pSheet->setCellValue('K2', 'Wiraswasta');
            $pSheet->setCellValueExplicit('L2', '001', DataType::TYPE_STRING);
            $pSheet->setCellValueExplicit('M2', '001', DataType::TYPE_STRING);
            $pSheet->setCellValue('N2', $dusun->nama);
            $pSheet->setCellValue('O2', 'Jl. Uji Dummy No. 1');
            (new Xlsx($pendudukSpreadsheet))->save(Storage::disk('local')->path($pendudukPath));

            Excel::import(new PendudukImport, Storage::disk('local')->path($pendudukPath));
            $this->assertDatabaseHas('penduduks', [
                'nik' => $dummyNik,
                'nama' => $dummyNama,
            ]);
            $this->assertDatabaseHas('kartu_keluargas', [
                'nkk' => $dummyNkk,
            ]);
        } finally {
            Storage::disk('local')->delete([$bansosPath, $pendudukPath]);
        }
    }
}
