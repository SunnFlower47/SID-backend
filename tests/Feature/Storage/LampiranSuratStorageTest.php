<?php

namespace Tests\Feature\Storage;

use App\Models\SuratPengajuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LampiranSuratStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Permission::firstOrCreate(['name' => 'surat.view', 'guard_name' => 'web']);
    }

    public function test_authorized_user_can_download_lampiran_from_private_disk()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('surat.view');

        $fileContent = '%PDF-1.4 dummy pdf lampiran';
        $filename = 'test-uuid-1234.pdf';
        Storage::disk('local')->put('surat-pengajuan/'.$filename, $fileContent);

        $surat = SuratPengajuan::create([
            'jenis_surat' => 'keterangan-domisili',
            'nomor_pengajuan' => 'REQ-TEST-UUID',
            'keperluan' => 'Uji Lampiran',
            'tanggal_surat' => now()->toDateString(),
            'status' => 'pending',
            'nik_pengaju' => '3205010101900001',
            'nama_pengaju' => 'Warga Test',
            'file_lampiran' => 'surat-pengajuan/'.$filename,
        ]);

        $response = $this->actingAs($user)
            ->get(route('admin.surat-pengajuan.lampiran', $surat->id));

        $response->assertStatus(200);
        $this->assertTrue(Storage::disk('local')->exists('surat-pengajuan/'.$filename));
    }

    public function test_unauthorized_user_cannot_download_lampiran()
    {
        $user = User::factory()->create(); // user tanpa permission surat.view

        $surat = SuratPengajuan::create([
            'jenis_surat' => 'keterangan-domisili',
            'nomor_pengajuan' => 'REQ-TEST-FORBIDDEN',
            'keperluan' => 'Uji Lampiran',
            'tanggal_surat' => now()->toDateString(),
            'status' => 'pending',
            'nik_pengaju' => '3205010101900002',
            'nama_pengaju' => 'Warga Lain',
            'file_lampiran' => 'surat-pengajuan/secret.pdf',
        ]);

        $response = $this->actingAs($user)
            ->get(route('admin.surat-pengajuan.lampiran', $surat->id));

        $response->assertStatus(403);
    }
}
