<?php

namespace Tests\Feature\Storage;

use App\Models\KeputusanKades;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class KeputusanKadesStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Permission::firstOrCreate(['name' => 'keputusan_kades.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'keputusan_kades.create', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'keputusan_kades.edit', 'guard_name' => 'web']);
    }

    public function test_authorized_user_can_download_sk_kades_from_private_disk()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('keputusan_kades.view');

        $filename = 'sekretariat/keputusan_kades/test-uuid-sk.pdf';
        Storage::disk('local')->put($filename, '%PDF-1.4 dummy SK Kepala Desa');

        $keputusan = KeputusanKades::create([
            'nomor_keputusan' => '141/01/KEP-DS/2026',
            'judul_keputusan' => 'Pembentukan Tim Pengelola Kegiatan',
            'tanggal_ditetapkan' => '2026-01-10',
            'file_dokumen' => $filename,
            'author_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('sekretariat.keputusan-kades.download', $keputusan->id));

        $response->assertStatus(200);
        $this->assertTrue(Storage::disk('local')->exists($filename));
    }

    public function test_unauthorized_user_cannot_download_sk_kades()
    {
        $user = User::factory()->create(); // user tanpa permission keputusan_kades.view

        $filename = 'sekretariat/keputusan_kades/secret-sk.pdf';
        Storage::disk('local')->put($filename, '%PDF-1.4 secret SK Kepala Desa');

        $keputusan = KeputusanKades::create([
            'nomor_keputusan' => '141/02/KEP-DS/2026',
            'judul_keputusan' => 'Keputusan Rahasia Kades',
            'tanggal_ditetapkan' => '2026-01-11',
            'file_dokumen' => $filename,
            'author_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('sekretariat.keputusan-kades.download', $keputusan->id));

        $response->assertStatus(403);
    }

    public function test_download_nonexistent_sk_kades_document_returns_404()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('keputusan_kades.view');

        $keputusan = KeputusanKades::create([
            'nomor_keputusan' => '141/03/KEP-DS/2026',
            'judul_keputusan' => 'Keputusan Tanpa Berkas',
            'tanggal_ditetapkan' => '2026-01-12',
            'file_dokumen' => null,
            'author_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('sekretariat.keputusan-kades.download', $keputusan->id));

        $response->assertStatus(404);
    }

    public function test_store_keputusan_kades_saves_in_private_disk_with_uuid()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('keputusan_kades.create');

        $file = UploadedFile::fake()->create('sk_kades_penetapan_posyandu.pdf', 800, 'application/pdf');

        $payload = [
            'nomor_keputusan' => '141/04/KEP-DS/2026',
            'judul_keputusan' => 'Penetapan Kader Posyandu 2026',
            'tanggal_ditetapkan' => '2026-01-15',
            'file_dokumen' => $file,
        ];

        $response = $this->actingAs($user)
            ->post(route('sekretariat.keputusan-kades.store'), $payload);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('sekretariat.keputusan-kades.index'));

        $keputusan = KeputusanKades::where('nomor_keputusan', '141/04/KEP-DS/2026')->first();
        $this->assertNotNull($keputusan);
        $this->assertNotNull($keputusan->file_dokumen);
        $this->assertStringStartsWith('sekretariat/keputusan_kades/', $keputusan->file_dokumen);
        $this->assertTrue(Storage::disk('local')->exists($keputusan->file_dokumen));

        $basename = basename($keputusan->file_dokumen);
        $this->assertStringNotContainsString('sk_kades_penetapan_posyandu', $basename);
        $this->assertMatchesRegularExpression('/^[0-9a-fA-F-]{36}\.pdf$/', $basename);
    }
}
