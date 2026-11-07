<?php

namespace Tests\Feature\Storage;

use App\Models\Mutasi;
use App\Models\Penduduk;
use App\Models\User;
use App\Services\Kependudukan\MutasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MutasiStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Permission::firstOrCreate(['name' => 'mutasi.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'mutasi.edit', 'guard_name' => 'web']);
    }

    public function test_authorized_user_can_download_mutasi_document_from_private_disk()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('mutasi.view');

        $penduduk = Penduduk::factory()->create();

        $filename = 'mutasi-documents/test-uuid-doc.pdf';
        Storage::disk('local')->put($filename, '%PDF-1.4 dummy berkas mutasi kependudukan');

        $mutasi = Mutasi::create([
            'penduduk_id' => $penduduk->id,
            'jenis_mutasi' => 'pindah_keluar',
            'kategori_mutasi' => 'antar_desa',
            'tanggal_mutasi' => now()->toDateString(),
            'alasan' => 'Pekerjaan',
            'asal_tujuan' => 'Desa Sebelah',
            'dokumen_pendukung' => $filename,
        ]);

        $response = $this->actingAs($user)
            ->get(route('mutasi.dokumen', $mutasi->id));

        $response->assertStatus(200);
        $this->assertTrue(Storage::disk('local')->exists($filename));
    }

    public function test_unauthorized_user_cannot_download_mutasi_document()
    {
        $user = User::factory()->create(); // user tanpa permission mutasi.view

        $penduduk = Penduduk::factory()->create();

        $filename = 'mutasi-documents/secret-mutasi.pdf';
        Storage::disk('local')->put($filename, '%PDF-1.4 secret mutasi');

        $mutasi = Mutasi::create([
            'penduduk_id' => $penduduk->id,
            'jenis_mutasi' => 'pindah_keluar',
            'kategori_mutasi' => 'antar_desa',
            'tanggal_mutasi' => now()->toDateString(),
            'alasan' => 'Sensitif',
            'dokumen_pendukung' => $filename,
        ]);

        $response = $this->actingAs($user)
            ->get(route('mutasi.dokumen', $mutasi->id));

        $response->assertStatus(403);
    }

    public function test_download_nonexistent_mutasi_document_returns_404()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('mutasi.view');

        $penduduk = Penduduk::factory()->create();

        $mutasi = Mutasi::create([
            'penduduk_id' => $penduduk->id,
            'jenis_mutasi' => 'kelahiran',
            'tanggal_mutasi' => now()->toDateString(),
            'alasan' => 'Kelahiran baru',
            'dokumen_pendukung' => null,
        ]);

        $response = $this->actingAs($user)
            ->get(route('mutasi.dokumen', $mutasi->id));

        $response->assertStatus(404);
    }

    public function test_update_mutasi_stores_document_in_private_disk_with_uuid()
    {
        $penduduk = Penduduk::factory()->create();

        $mutasi = Mutasi::create([
            'penduduk_id' => $penduduk->id,
            'jenis_mutasi' => 'pindah_keluar',
            'kategori_mutasi' => 'antar_desa',
            'tanggal_mutasi' => now()->toDateString(),
            'alasan' => 'Pindah',
            'dokumen_pendukung' => null,
        ]);

        $file = UploadedFile::fake()->create('surat_pindah_warga.pdf', 500, 'application/pdf');

        $service = app(MutasiService::class);
        $updatedMutasi = $service->updateMutasi($mutasi, [
            'tanggal_mutasi' => now()->toDateString(),
            'alasan' => 'Pindah Domisili Baru',
        ], $file);

        $this->assertNotNull($updatedMutasi->dokumen_pendukung);
        $this->assertStringStartsWith('mutasi-documents/', $updatedMutasi->dokumen_pendukung);
        $this->assertTrue(Storage::disk('local')->exists($updatedMutasi->dokumen_pendukung));

        $basename = basename($updatedMutasi->dokumen_pendukung);
        $this->assertStringNotContainsString('surat_pindah_warga', $basename);
        $this->assertMatchesRegularExpression('/^[0-9a-fA-F-]{36}\.pdf$/', $basename);
    }
}
