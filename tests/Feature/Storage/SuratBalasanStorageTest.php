<?php

namespace Tests\Feature\Storage;

use App\Models\SuratPengajuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SuratBalasanStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Permission::firstOrCreate(['name' => 'surat.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'surat.edit', 'guard_name' => 'web']);
    }

    public function test_authorized_user_can_download_surat_balasan_from_private_disk()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('surat.view');

        $filename = 'surat-balasan/test-uuid-reply.pdf';
        Storage::disk('local')->put($filename, '%PDF-1.4 dummy surat balasan admin');

        $surat = SuratPengajuan::create([
            'jenis_surat' => 'keterangan-domisili',
            'nomor_pengajuan' => 'REQ-BALASAN-01',
            'keperluan' => 'Uji Balasan',
            'tanggal_surat' => now()->toDateString(),
            'status' => 'selesai',
            'nik_pengaju' => '3205010101900010',
            'nama_pengaju' => 'Warga Balasan',
            'file_balasan_admin' => $filename,
        ]);

        $response = $this->actingAs($user)
            ->get(route('admin.surat-pengajuan.balasan', $surat->id));

        $response->assertStatus(200);
        $this->assertTrue(Storage::disk('local')->exists($filename));
    }

    public function test_unauthorized_user_cannot_download_surat_balasan()
    {
        $user = User::factory()->create(); // user tanpa permission surat.view

        $filename = 'surat-balasan/secret-reply.pdf';
        Storage::disk('local')->put($filename, '%PDF-1.4 secret reply');

        $surat = SuratPengajuan::create([
            'jenis_surat' => 'keterangan-domisili',
            'nomor_pengajuan' => 'REQ-BALASAN-02',
            'keperluan' => 'Uji Balasan Forbidden',
            'tanggal_surat' => now()->toDateString(),
            'status' => 'selesai',
            'nik_pengaju' => '3205010101900011',
            'nama_pengaju' => 'Warga Balasan 2',
            'file_balasan_admin' => $filename,
        ]);

        $response = $this->actingAs($user)
            ->get(route('admin.surat-pengajuan.balasan', $surat->id));

        $response->assertStatus(403);
    }

    public function test_download_nonexistent_balasan_returns_404()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('surat.view');

        $surat = SuratPengajuan::create([
            'jenis_surat' => 'keterangan-domisili',
            'nomor_pengajuan' => 'REQ-BALASAN-03',
            'keperluan' => 'Uji Balasan Kosong',
            'tanggal_surat' => now()->toDateString(),
            'status' => 'pending',
            'nik_pengaju' => '3205010101900012',
            'nama_pengaju' => 'Warga Balasan 3',
            'file_balasan_admin' => null,
        ]);

        $response = $this->actingAs($user)
            ->get(route('admin.surat-pengajuan.balasan', $surat->id));

        $response->assertStatus(404);
    }

    public function test_updating_status_to_selesai_with_file_balasan_stores_in_private_disk_with_uuid()
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['surat.view', 'surat.edit']);

        $surat = SuratPengajuan::create([
            'jenis_surat' => 'keterangan-domisili',
            'nomor_pengajuan' => 'REQ-BALASAN-UPLOAD',
            'keperluan' => 'Uji Upload Balasan',
            'tanggal_surat' => now()->toDateString(),
            'status' => 'diproses',
            'nik_pengaju' => '3205010101900013',
            'nama_pengaju' => 'Warga Upload',
        ]);

        $file = UploadedFile::fake()->create('surat_balasan_resmi.pdf', 500, 'application/pdf');

        $response = $this->actingAs($user)
            ->patch(route('admin.surat-pengajuan.update-status', $surat->id), [
                'status' => 'selesai',
                'file_balasan_admin' => $file,
            ]);

        $response->assertSessionHasNoErrors();

        $surat->refresh();
        $this->assertEquals('selesai', $surat->status);
        $this->assertNotNull($surat->file_balasan_admin);
        $this->assertStringStartsWith('surat-balasan/', $surat->file_balasan_admin);
        $this->assertTrue(Storage::disk('local')->exists($surat->file_balasan_admin));

        $basename = basename($surat->file_balasan_admin);
        $this->assertStringNotContainsString('surat_balasan_resmi', $basename);
        $this->assertMatchesRegularExpression('/^[0-9a-fA-F-]{36}\.pdf$/', $basename);
    }
}
