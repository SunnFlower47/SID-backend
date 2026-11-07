<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $granularPermissions = [
            'surat.delete',
            'backup.view',
            'backup.create',
            'backup.download',
            'backup.delete',
            'backup.restore',
            'audit.manage',
        ];

        foreach ($granularPermissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        // 1. Super Admin: full access
        $superAdmin = Role::where('name', 'Super Admin')->first();
        if ($superAdmin) {
            $superAdmin->givePermissionTo($granularPermissions);
        }

        // 2. Admin Desa: view, create, download backup only; explicitly exclude restore, delete backup, audit.manage, and surat.delete
        $adminDesa = Role::where('name', 'Admin Desa')->first();
        if ($adminDesa) {
            $adminDesa->givePermissionTo(['backup.view', 'backup.create', 'backup.download']);
            $adminDesa->revokePermissionTo(['backup.restore', 'backup.delete', 'audit.manage', 'surat.delete']);
        }

        // 3. Staf Desa: ensure no destructive permissions
        $stafDesa = Role::where('name', 'Staf Desa')->first();
        if ($stafDesa) {
            $stafDesa->revokePermissionTo(['backup.view', 'backup.create', 'backup.download', 'backup.delete', 'backup.restore', 'audit.manage', 'surat.delete']);
        }

        // 4. Viewer: view only, ensure no destructive permissions
        $viewer = Role::where('name', 'Viewer')->first();
        if ($viewer) {
            $viewer->revokePermissionTo(['backup.view', 'backup.create', 'backup.download', 'backup.delete', 'backup.restore', 'audit.manage', 'surat.delete']);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Idempotent rollback: we do not drop existing permissions to avoid breaking custom assignments
    }
};
