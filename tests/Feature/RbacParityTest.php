<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RbacParityTest extends TestCase
{
    use RefreshDatabase;

    private function captureRoleMatrix(): array
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $matrix = [];
        foreach (['Super Admin', 'Admin Desa', 'Staf Desa', 'Viewer', 'Kepala Desa'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->firstOrFail();
            $perms = $role->permissions()->pluck('name')->sort()->values()->all();
            $matrix[$roleName] = $perms;
        }

        return $matrix;
    }

    public function test_rbac_migration_and_fresh_seeder_produce_identical_permission_matrix(): void
    {
        // RefreshDatabase already ran all migrations including 2026_12_12_000001_harden_rbac_permissions_and_roles
        $migrationMatrix = $this->captureRoleMatrix();

        // Run fresh seeder on top and verify exact parity across all 5 roles
        $this->seed(RolesAndPermissionsSeeder::class);
        $seederMatrix = $this->captureRoleMatrix();

        $this->assertSame($migrationMatrix, $seederMatrix);

        // Verify key invariants
        $this->assertContains('surat.tte', $migrationMatrix['Super Admin']);
        $this->assertContains('surat.tte', $migrationMatrix['Kepala Desa']);
        $this->assertNotContains('surat.tte', $migrationMatrix['Admin Desa']);
        $this->assertNotContains('surat.tte', $migrationMatrix['Staf Desa']);
        $this->assertNotContains('surat.tte', $migrationMatrix['Viewer']);

        // Kepala Desa must have exact Viewer permissions + surat.tte (no management/export)
        $expectedKades = array_values(array_unique(array_merge($migrationMatrix['Viewer'], ['surat.tte'])));
        sort($expectedKades);
        $this->assertSame($expectedKades, $migrationMatrix['Kepala Desa']);

        // Admin Desa must NOT have roles.*, backup.download/delete/restore, audit.manage, surat.delete, penduduk.force_delete
        foreach ([
            'roles.manage', 'roles.create', 'roles.edit', 'roles.delete',
            'backup.download', 'backup.delete', 'backup.restore',
            'audit.manage', 'surat.delete', 'penduduk.force_delete',
        ] as $forbiddenForAdmin) {
            $this->assertNotContains($forbiddenForAdmin, $migrationMatrix['Admin Desa']);
        }

        // New permissions exist and assigned properly
        foreach (['buku_administrasi.view', 'buku_administrasi.export', 'aset_inventaris.export'] as $perm) {
            $this->assertContains($perm, $migrationMatrix['Admin Desa']);
        }
        $this->assertContains('buku_administrasi.view', $migrationMatrix['Viewer']);
        $this->assertNotContains('buku_administrasi.export', $migrationMatrix['Viewer']);
    }

    public function test_rbac_migration_does_not_alter_existing_user_roles(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Viewer');

        // Re-run migration up() idempotently
        $migration = require database_path('migrations/2026_12_12_000001_harden_rbac_permissions_and_roles.php');
        $migration->up();

        $user->refresh();
        $this->assertTrue($user->hasRole('Viewer'));
        $this->assertFalse($user->hasRole('Kepala Desa'));
    }
}
