<?php

namespace Tests\Feature;

use App\Models\SuratPengajuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthorizationGranularTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Create standard permissions
        Permission::firstOrCreate(['name' => 'surat.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'surat.delete', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'backup.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'backup.restore', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'backup.delete', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'settings.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'audit.manage', 'guard_name' => 'web']);
    }

    public function test_user_with_only_surat_view_cannot_delete_surat_pengajuan()
    {
        $viewerUser = User::factory()->create();
        $viewerUser->givePermissionTo('surat.view');

        $surat = SuratPengajuan::create([
            'jenis_surat' => 'keterangan-domisili',
            'nomor_pengajuan' => 'REQ-TEST-001',
            'keperluan' => 'Pengujian izin',
            'tanggal_surat' => now()->toDateString(),
            'status' => 'pending',
            'nik_pengaju' => '1234567890123456',
            'nama_pengaju' => 'Warga Uji',
        ]);

        $response = $this->actingAs($viewerUser)
            ->delete(route('admin.surat-pengajuan.destroy', $surat->id));

        $response->assertStatus(403);
        $this->assertDatabaseHas('surat_pengajuans', ['id' => $surat->id]);
    }

    public function test_user_with_only_backup_view_cannot_restore_database()
    {
        $backupViewer = User::factory()->create();
        $backupViewer->givePermissionTo('backup.view');

        $response = $this->actingAs($backupViewer)
            ->post(route('backup.restore'), [
                'filename' => 'fake_backup.zip',
                'confirm' => true,
            ]);

        $response->assertStatus(403);
    }

    public function test_user_with_only_settings_view_cannot_clear_audit_logs()
    {
        $settingsViewer = User::factory()->create();
        $settingsViewer->givePermissionTo('settings.view');

        $response = $this->actingAs($settingsViewer)
            ->post(route('audit-log.clear'), [
                'days' => 30,
            ]);

        $response->assertStatus(403);
    }

    public function test_super_admin_has_permission_for_delete_restore_and_clear()
    {
        $superAdminRole = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $superAdminRole->givePermissionTo([
            'surat.delete',
            'backup.restore',
            'audit.manage',
        ]);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole($superAdminRole);

        $this->assertTrue($superAdmin->can('surat.delete'));
        $this->assertTrue($superAdmin->can('backup.restore'));
        $this->assertTrue($superAdmin->can('audit.manage'));
    }
}
