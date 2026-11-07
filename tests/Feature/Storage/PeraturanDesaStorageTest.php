<?php

namespace Tests\Feature\Storage;

use App\Models\PeraturanDesa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PeraturanDesaStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Permission::firstOrCreate(['name' => 'peraturan_desa.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'peraturan_desa.create', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'peraturan_desa.edit', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'anggaran.view', 'guard_name' => 'web']);
    }

    public function test_public_user_cannot_download_draft_peraturan_desa()
    {
        $filename = 'sekretariat/peraturan_desa/test-uuid-draft.pdf';
        Storage::disk('local')->put($filename, '%PDF-1.4 draft perdes');

        $peraturan = PeraturanDesa::create([
            'jenis_peraturan' => 'APBDes',
            'tahun_anggaran' => 2026,
            'judul' => 'Rancangan Perdes Ketertiban Umum',
            'status' => 'draft',
            'file_dokumen' => $filename,
        ]);

        // Tamu publik mengakses dokumen draft harus 404
        $response = $this->get(route('peraturan-desa.download', $peraturan->id));

        $response->assertStatus(404);
    }

    public function test_public_user_can_download_published_peraturan_desa_with_correct_headers()
    {
        $filename = 'sekretariat/peraturan_desa/test-uuid-published.pdf';
        Storage::disk('local')->put($filename, '%PDF-1.4 published perdes resmi');

        $peraturan = PeraturanDesa::create([
            'jenis_peraturan' => 'APBDes',
            'tahun_anggaran' => 2026,
            'judul' => 'APBDes Cibatu TA 2026',
            'nomor_peraturan' => '01/2026',
            'tanggal_ditetapkan' => '2026-01-05',
            'status' => 'disetujui',
            'file_dokumen' => $filename,
        ]);

        $response = $this->get(route('peraturan-desa.download', $peraturan->id));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition') ?? '');
    }

    public function test_unpublishing_peraturan_desa_makes_it_404_again_for_public()
    {
        $filename = 'sekretariat/peraturan_desa/test-uuid-lifecycle.pdf';
        Storage::disk('local')->put($filename, '%PDF-1.4 lifecycle perdes');

        $peraturan = PeraturanDesa::create([
            'jenis_peraturan' => 'Lainnya',
            'tahun_anggaran' => 2026,
            'judul' => 'Perdes Pengelolaan Sampah',
            'nomor_peraturan' => '02/2026',
            'status' => 'disetujui',
            'file_dokumen' => $filename,
        ]);

        // 1. Published -> 200
        $response1 = $this->get(route('peraturan-desa.download', $peraturan->id));
        $response1->assertStatus(200);

        // 2. Unpublish / kembalikan ke draft
        $peraturan->update(['status' => 'draft']);

        // 3. Draft -> 404
        $response2 = $this->get(route('peraturan-desa.download', $peraturan->id));
        $response2->assertStatus(404);
    }

    public function test_authorized_staff_can_preview_draft_peraturan_desa()
    {
        $staff = User::factory()->create();
        $staff->givePermissionTo('peraturan_desa.view');

        $filename = 'sekretariat/peraturan_desa/test-uuid-staff-draft.pdf';
        Storage::disk('local')->put($filename, '%PDF-1.4 staff draft preview');

        $peraturan = PeraturanDesa::create([
            'jenis_peraturan' => 'Lainnya',
            'tahun_anggaran' => 2026,
            'judul' => 'Rancangan Perdes Transparansi',
            'status' => 'draft',
            'file_dokumen' => $filename,
        ]);

        $response = $this->actingAs($staff)
            ->get(route('peraturan-desa.download', $peraturan->id));

        $response->assertStatus(200);
    }

    public function test_authenticated_user_without_permission_cannot_preview_draft_peraturan_desa()
    {
        $user = User::factory()->create(); // login, tapi tanpa permission peraturan_desa.view atau anggaran.view

        $filename = 'sekretariat/peraturan_desa/test-uuid-unauthorized-draft.pdf';
        Storage::disk('local')->put($filename, '%PDF-1.4 secret draft');

        $peraturan = PeraturanDesa::create([
            'jenis_peraturan' => 'Lainnya',
            'tahun_anggaran' => 2026,
            'judul' => 'Rancangan Perdes Internal',
            'status' => 'draft',
            'file_dokumen' => $filename,
        ]);

        $response = $this->actingAs($user)
            ->get(route('peraturan-desa.download', $peraturan->id));

        $response->assertStatus(404);
    }

    public function test_store_and_upload_dokumen_stores_in_private_disk_with_uuid()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('peraturan_desa.create');

        $file = UploadedFile::fake()->create('perdes_bumdes_2026.pdf', 900, 'application/pdf');

        $response = $this->actingAs($user)
            ->post(route('sekretariat.peraturan-desa.store'), [
                'jenis_peraturan' => 'Lainnya',
                'tahun_anggaran' => 2026,
                'judul' => 'Peraturan Desa Pembentukan BUMDes',
                'status' => 'disetujui',
                'file_dokumen' => $file,
            ]);

        $response->assertSessionHasNoErrors();

        $peraturan = PeraturanDesa::where('judul', 'Peraturan Desa Pembentukan BUMDes')->first();
        $this->assertNotNull($peraturan);
        $this->assertNotNull($peraturan->file_dokumen);
        $this->assertStringStartsWith('sekretariat/peraturan_desa/', $peraturan->file_dokumen);
        $this->assertTrue(Storage::disk('local')->exists($peraturan->file_dokumen));

        $basename = basename($peraturan->file_dokumen);
        $this->assertStringNotContainsString('perdes_bumdes_2026', $basename);
        $this->assertMatchesRegularExpression('/^[0-9a-fA-F-]{36}\.pdf$/', $basename);
    }
}
