<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Idempotent RBAC hardening migration:
     * - Ensures all permissions from config/permissions.php exist (including 4 new permissions)
     * - Ensures all 5 standard roles exist (including Kepala Desa)
     * - Aligns role permissions strictly without altering any existing user's assigned role
     */
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $allPermissions = [];
        foreach (config('permissions', []) as $permissions) {
            foreach ($permissions as $permission) {
                Permission::firstOrCreate([
                    'name' => $permission,
                    'guard_name' => 'web',
                ]);
                $allPermissions[] = $permission;
            }
        }
        $allPermissions = array_values(array_unique($allPermissions));

        $superAdminRole = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $adminRole = Role::firstOrCreate(['name' => 'Admin Desa', 'guard_name' => 'web']);
        $stafRole = Role::firstOrCreate(['name' => 'Staf Desa', 'guard_name' => 'web']);
        $viewerRole = Role::firstOrCreate(['name' => 'Viewer', 'guard_name' => 'web']);
        $kadesRole = Role::firstOrCreate(['name' => 'Kepala Desa', 'guard_name' => 'web']);

        // Super Admin: all permissions
        $superAdminRole->syncPermissions($allPermissions);

        // Admin Desa: all except role management, sensitive backup/audit actions, permanent delete, surat delete, and TTE signing
        $adminExcluded = [
            'roles.manage', 'roles.create', 'roles.edit', 'roles.delete',
            'backup.download', 'backup.delete', 'backup.restore',
            'audit.manage', 'surat.delete', 'surat.tte', 'penduduk.force_delete',
        ];
        $adminPermissions = array_values(array_filter(
            $allPermissions,
            fn (string $p) => ! in_array($p, $adminExcluded, true)
        ));
        $adminRole->syncPermissions($adminPermissions);

        // Staf Desa: Pelayanan & Laporan (excluding destructive & TTE permissions)
        $stafPermissions = array_values(array_filter(
            $allPermissions,
            fn (string $p) => (
                str_starts_with($p, 'surat.')
                || str_starts_with($p, 'pengaduan.')
                || str_starts_with($p, 'bantuan_sosial.')
                || str_starts_with($p, 'laporan.')
            ) && ! in_array($p, ['surat.delete', 'surat.tte'], true)
        ));
        $stafRole->syncPermissions($stafPermissions);

        // Viewer: read-only (*.view / *.index / *.show)
        $viewerPermissions = array_values(array_filter(
            $allPermissions,
            fn (string $p) => str_ends_with($p, '.view') || str_ends_with($p, '.index') || str_ends_with($p, '.show')
        ));
        $viewerRole->syncPermissions($viewerPermissions);

        // Kepala Desa: all Viewer *.view permissions + surat.tte
        $kadesPermissions = array_values(array_unique(array_merge($viewerPermissions, ['surat.tte'])));
        $kadesRole->syncPermissions($kadesPermissions);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $newPermissions = [
            'buku_administrasi.view',
            'buku_administrasi.export',
            'surat.tte',
            'aset_inventaris.export',
        ];

        $kadesRole = Role::where('name', 'Kepala Desa')->where('guard_name', 'web')->first();
        if ($kadesRole && $kadesRole->users()->count() === 0) {
            $kadesRole->delete();
        }

        foreach ($newPermissions as $perm) {
            $model = Permission::where('name', $perm)->where('guard_name', 'web')->first();
            if ($model) {
                $model->delete();
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
