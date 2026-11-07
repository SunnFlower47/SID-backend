<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackupPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');
    }

    public function test_super_admin_has_backup_download_permission()
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('Super Admin');

        $this->assertTrue($superAdmin->can('backup.download'));
        $this->assertTrue($superAdmin->can('backup.view'));
        $this->assertTrue($superAdmin->can('backup.create'));
        $this->assertTrue($superAdmin->can('backup.delete'));
        $this->assertTrue($superAdmin->can('backup.restore'));
    }

    public function test_admin_desa_has_view_and_create_but_not_download()
    {
        $adminDesa = User::factory()->create();
        $adminDesa->assignRole('Admin Desa');

        $this->assertTrue($adminDesa->can('backup.view'));
        $this->assertTrue($adminDesa->can('backup.create'));
        $this->assertFalse($adminDesa->can('backup.download'));
        $this->assertFalse($adminDesa->can('backup.delete'));
        $this->assertFalse($adminDesa->can('backup.restore'));
    }

    public function test_admin_desa_cannot_download_backup_via_http()
    {
        $adminDesa = User::factory()->create();
        $adminDesa->assignRole('Admin Desa');

        $response = $this->actingAs($adminDesa)->get(route('backup.download', ['filename' => 'test_backup.zip']));
        $response->assertStatus(403);
    }
}
