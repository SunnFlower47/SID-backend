<?php

namespace Tests\Feature;

use App\Models\SuratType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SuratTypeVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::firstOrCreate(['name' => 'settings.view', 'guard_name' => 'web']);
    }

    public function test_surat_type_is_public_can_be_updated_to_false_and_persisted(): void
    {
        $admin = User::factory()->create();
        $admin->givePermissionTo('settings.view');

        $surat = SuratType::create([
            'id' => 'surat-uji-visibilitas',
            'nama' => 'Surat Uji Visibilitas',
            'kode' => 'SUV',
            'deskripsi' => 'Deskripsi uji',
            'persyaratan' => 'KTP',
            'has_template' => false,
            'is_active' => true,
            'is_public' => true,
            'form_json' => [],
        ]);

        $this->assertTrue($surat->is_public);

        // Kirim update dengan is_public = false via route admin.surat-type.update.post
        $response = $this->actingAs($admin)->post(route('admin.surat-type.update.post', $surat->id), [
            'nama' => 'Surat Uji Visibilitas Diperbarui',
            'kode' => 'SUV',
            'deskripsi' => 'Deskripsi uji',
            'persyaratan' => 'KTP',
            'has_template' => 0,
            'has_multi_template' => 0,
            'is_active' => 1,
            'is_public' => 0, // Inactive online
            'form_json' => [],
        ]);

        $response->assertRedirect(route('admin.surat-type.index'));

        $surat->refresh();
        $this->assertFalse($surat->is_public, 'is_public harus bernilai false di database');

        // Verifikasi endpoint publik menyaring jenis surat yang is_public = false
        $apiResponse = $this->getJson('/api/v1/surat-types');
        $apiResponse->assertStatus(200);
        $ids = collect($apiResponse->json('data'))->pluck('id')->toArray();
        $this->assertNotContains('surat-uji-visibilitas', $ids, 'Surat non-public tidak boleh muncul di API publik');

        // Update kembali menjadi is_public = true
        $this->actingAs($admin)->post(route('admin.surat-type.update.post', $surat->id), [
            'nama' => 'Surat Uji Visibilitas Aktif Kembali',
            'kode' => 'SUV',
            'deskripsi' => 'Deskripsi uji',
            'persyaratan' => 'KTP',
            'has_template' => 0,
            'has_multi_template' => 0,
            'is_active' => 1,
            'is_public' => 1,
            'form_json' => [],
        ]);

        $surat->refresh();
        $this->assertTrue($surat->is_public, 'is_public harus bernilai true kembali di database');

        $apiResponseActive = $this->getJson('/api/v1/surat-types');
        $apiResponseActive->assertStatus(200);
        $activeIds = collect($apiResponseActive->json('data'))->pluck('id')->toArray();
        $this->assertContains('surat-uji-visibilitas', $activeIds, 'Surat public harus muncul di API publik');
    }
}
