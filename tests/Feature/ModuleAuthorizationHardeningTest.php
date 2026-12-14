<?php

namespace Tests\Feature;

use App\Models\Penduduk;
use App\Models\SuratPengajuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ModuleAuthorizationHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    public function test_buku_administrasi_permissions_and_export_audit_log(): void
    {
        $noPermUser = User::factory()->create();
        $viewer = $this->userWithRole('Viewer');
        $admin = $this->userWithRole('Admin Desa');
        $superAdmin = $this->userWithRole('Super Admin');

        // Without permission = 403
        $this->actingAs($noPermUser)->get(route('administrasi.buku.index'))->assertStatus(403);
        $this->actingAs($noPermUser)->get(route('administrasi.buku.show', 'buku-induk-penduduk'))->assertStatus(403);
        $this->actingAs($noPermUser)->get(route('administrasi.buku.export.excel', 'buku-induk-penduduk'))->assertStatus(403);
        $this->actingAs($noPermUser)->get(route('administrasi.buku.export.pdf', 'buku-induk-penduduk'))->assertStatus(403);

        // Viewer can view index & show, but CANNOT export Excel/PDF
        $this->actingAs($viewer)->get(route('administrasi.buku.index'))->assertStatus(200);
        $this->actingAs($viewer)->get(route('administrasi.buku.show', 'buku-induk-penduduk'))->assertStatus(200);
        $this->actingAs($viewer)->get(route('administrasi.buku.export.excel', 'buku-induk-penduduk'))->assertStatus(403);
        $this->actingAs($viewer)->get(route('administrasi.buku.export.pdf', 'buku-induk-penduduk'))->assertStatus(403);

        // Unknown slug returns 404
        $this->actingAs($admin)->get(route('administrasi.buku.show', 'slug-tidak-valid'))->assertStatus(404);

        // Admin Desa & Super Admin can export and audit log is recorded without PII
        $penduduk = Penduduk::create([
            'nik' => '3201010101990001',
            'nama' => 'Warga Dummy Audit',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Purwakarta',
            'tanggal_lahir' => '1999-01-01',
            'alamat' => 'Jl. Dummy No. 1',
        ]);

        $this->actingAs($admin)
            ->get(route('administrasi.buku.export.excel', 'buku-induk-penduduk'))
            ->assertStatus(200);

        $this->actingAs($superAdmin)
            ->get(route('administrasi.buku.export.pdf', 'buku-induk-penduduk'))
            ->assertStatus(200);

        $audit = Activity::where('log_name', 'export')
            ->where('causer_id', $admin->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('buku_administrasi:buku-induk-penduduk', $audit->properties['export_type']);
        $this->assertSame('excel', $audit->properties['format']);
        $this->assertSame(1, $audit->properties['row_count']);
        $this->assertStringNotContainsString($penduduk->nik, json_encode($audit->properties));
        $this->assertStringNotContainsString($penduduk->nama, json_encode($audit->properties));
    }

    public function test_export_controller_module_permissions_staf_restored_and_viewer_blocked(): void
    {
        $viewer = $this->userWithRole('Viewer');
        $kades = $this->userWithRole('Kepala Desa');
        $staf = $this->userWithRole('Staf Desa');
        $superAdmin = $this->userWithRole('Super Admin');

        // Viewer & Kepala Desa cannot access export index or any export endpoint
        foreach ([$viewer, $kades] as $blocked) {
            $this->actingAs($blocked)->get(route('export.index'))->assertStatus(403);
            $this->actingAs($blocked)->get(route('export.penduduk'))->assertStatus(403);
            $this->actingAs($blocked)->get(route('export.kartu-keluarga'))->assertStatus(403);
            $this->actingAs($blocked)->get(route('export.bantuan-sosial'))->assertStatus(403);
            $this->actingAs($blocked)->get(route('export.penerima-bantuan-sosial'))->assertStatus(403);
            $this->actingAs($blocked)->get(route('export.pengaduan'))->assertStatus(403);
            $this->actingAs($blocked)->get(route('export.umkm'))->assertStatus(403);
            $this->actingAs($blocked)->get(route('export.surat-pengajuan'))->assertStatus(403);
            $this->actingAs($blocked)->get(route('export.aset'))->assertStatus(403);
            $this->actingAs($blocked)->get(route('penduduk.export-dinamis.index'))->assertStatus(403);
        }

        // Staf Desa (previously locked out by settings.view) CAN access export index & Pelayanan exports,
        // but CANNOT export penduduk/KK/aset/umkm
        $this->actingAs($staf)->get(route('export.index'))->assertStatus(200);
        $this->actingAs($staf)->get(route('export.bantuan-sosial'))->assertStatus(200);
        $this->actingAs($staf)->get(route('export.penerima-bantuan-sosial'))->assertStatus(200);
        $this->actingAs($staf)->get(route('export.pengaduan'))->assertStatus(200);
        $this->actingAs($staf)->get(route('export.surat-pengajuan'))->assertStatus(200);

        $this->actingAs($staf)->get(route('export.penduduk'))->assertStatus(403);
        $this->actingAs($staf)->get(route('export.kartu-keluarga'))->assertStatus(403);
        $this->actingAs($staf)->get(route('export.aset'))->assertStatus(403);
        $this->actingAs($staf)->get(route('export.umkm'))->assertStatus(403);

        // Super Admin passes all exports & audit logs are recorded
        $this->actingAs($superAdmin)->get(route('export.penduduk'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('export.aset'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('penduduk.export-dinamis.index'))->assertStatus(200);

        $audit = Activity::where('log_name', 'export')
            ->where('causer_id', $superAdmin->id)
            ->where('properties->export_type', 'aset_inventaris')
            ->first();
        $this->assertNotNull($audit);
        $this->assertArrayHasKey('row_count', $audit->properties);
    }

    public function test_trash_penduduk_permissions_block_viewer_and_restrict_force_delete_to_super_admin(): void
    {
        $viewer = $this->userWithRole('Viewer');
        $admin = $this->userWithRole('Admin Desa');
        $superAdmin = $this->userWithRole('Super Admin');

        $p1 = Penduduk::create([
            'nik' => '3201010101990002',
            'nama' => 'Dummy Restore',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Purwakarta',
            'tanggal_lahir' => '1999-01-02',
            'alamat' => 'Jl. Dummy 2',
        ]);
        $p1->delete();

        $p2 = Penduduk::create([
            'nik' => '3201010101990003',
            'nama' => 'Dummy Force Delete',
            'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Purwakarta',
            'tanggal_lahir' => '1999-01-03',
            'alamat' => 'Jl. Dummy 3',
        ]);
        $p2->delete();

        // Viewer = 403 on all Trash endpoints
        $this->actingAs($viewer)->get(route('settings.trash.penduduk.index'))->assertStatus(403);
        $this->actingAs($viewer)->post(route('settings.trash.penduduk.restore', $p1->id))->assertStatus(403);
        $this->actingAs($viewer)->delete(route('settings.trash.penduduk.force-delete', $p2->id))->assertStatus(403);

        // Admin Desa can view & restore, but CANNOT force delete (403)
        $this->actingAs($admin)->get(route('settings.trash.penduduk.index'))->assertStatus(200);
        $this->actingAs($admin)->post(route('settings.trash.penduduk.restore', $p1->id))->assertRedirect();
        $this->assertNull($p1->fresh()->deleted_at);
        $this->actingAs($admin)->delete(route('settings.trash.penduduk.force-delete', $p2->id))->assertStatus(403);

        // Super Admin can force delete
        $this->actingAs($superAdmin)->delete(route('settings.trash.penduduk.force-delete', $p2->id))->assertRedirect();
        $this->assertDatabaseMissing('penduduks', ['id' => $p2->id]);
    }

    public function test_tte_sign_requires_surat_tte_allowed_for_kepala_desa_and_super_admin_only(): void
    {
        config([
            'services.bsre.url' => 'https://bsre.example.test',
            'services.bsre.username' => 'dummy-bsre-user',
            'services.bsre.password' => Str::random(12),
        ]);

        $viewer = $this->userWithRole('Viewer');
        $staf = $this->userWithRole('Staf Desa');
        $admin = $this->userWithRole('Admin Desa');
        $kades = $this->userWithRole('Kepala Desa');
        $superAdmin = $this->userWithRole('Super Admin');

        $surat = SuratPengajuan::create([
            'jenis_surat' => 'keterangan-domisili',
            'nomor_pengajuan' => 'REQ-TTE-001',
            'keperluan' => 'Uji TTE',
            'tanggal_surat' => now()->toDateString(),
            'status' => 'pending',
            'nik_pengaju' => '3201010101990004',
            'nama_pengaju' => 'Warga Uji TTE',
        ]);

        // Viewer, Staf Desa, Admin Desa all get 403 on sign
        foreach ([$viewer, $staf, $admin] as $blocked) {
            $this->actingAs($blocked)
                ->post(route('admin.tte.sign', $surat), [
                    'nik' => '3201010101800001',
                    'passphrase' => 'dummy-pass',
                ])
                ->assertStatus(403);
        }

        // Kepala Desa & Super Admin pass authorization (fails validation/status check -> 302, NOT 403)
        foreach ([$kades, $superAdmin] as $allowed) {
            $response = $this->actingAs($allowed)
                ->post(route('admin.tte.sign', $surat), [
                    'nik' => '3201010101800001',
                    'passphrase' => 'dummy-pass',
                ]);
            $this->assertNotEquals(403, $response->getStatusCode());
        }

        // CheckStatus still works with surat.view (e.g. Viewer & Staf Desa)
        $this->actingAs($viewer)->get(route('admin.tte.status', $surat))->assertStatus(200);
        $this->actingAs($staf)->get(route('admin.tte.status', $surat))->assertStatus(200);
    }
}
