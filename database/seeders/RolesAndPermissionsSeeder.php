<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissionGroups = config('permissions');

        $allPermissions = [];
        // Create permissions from config
        foreach ($permissionGroups as $group => $permissions) {
            foreach ($permissions as $permission) {
                Permission::firstOrCreate(['name' => $permission]);
                $allPermissions[] = $permission;
            }
        }

        // Create standard roles
        $superAdminRole = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $adminRole = Role::firstOrCreate(['name' => 'Admin Desa', 'guard_name' => 'web']);
        $stafRole = Role::firstOrCreate(['name' => 'Staf Desa', 'guard_name' => 'web']);
        $viewerRole = Role::firstOrCreate(['name' => 'Viewer', 'guard_name' => 'web']);
        $kadesRole = Role::firstOrCreate(['name' => 'Kepala Desa', 'guard_name' => 'web']);

        // Assign permissions to roles
        $superAdminRole->syncPermissions($allPermissions);

        // Define Admin Desa permissions (excluding role management, sensitive backup/audit actions, permanent delete, surat delete, and TTE signing)
        $adminExcluded = [
            'roles.manage', 'roles.create', 'roles.edit', 'roles.delete',
            'backup.download', 'backup.delete', 'backup.restore',
            'audit.manage', 'surat.delete', 'surat.tte', 'penduduk.force_delete',
        ];
        $adminPermissions = array_values(array_filter($allPermissions, fn ($p) => ! in_array($p, $adminExcluded, true)));
        $adminRole->syncPermissions($adminPermissions);

        // Define Staf Desa permissions (Pelayanan & Laporan, excluding destructive & TTE permissions)
        $stafPermissions = array_values(array_filter($allPermissions, function ($p) {
            return (str_starts_with($p, 'surat.') || str_starts_with($p, 'pengaduan.') || str_starts_with($p, 'bantuan_sosial.') || str_starts_with($p, 'laporan.'))
                && ! in_array($p, ['surat.delete', 'surat.tte'], true);
        }));
        $stafRole->syncPermissions($stafPermissions);

        // Define Viewer permissions (Read-only *.view)
        $viewerPermissions = array_values(array_filter($allPermissions, function ($p) {
            return str_ends_with($p, '.view') || str_ends_with($p, '.index') || str_ends_with($p, '.show');
        }));
        $viewerRole->syncPermissions($viewerPermissions);

        // Define Kepala Desa permissions (All Viewer *.view permissions + surat.tte)
        $kadesPermissions = array_values(array_unique(array_merge($viewerPermissions, ['surat.tte'])));
        $kadesRole->syncPermissions($kadesPermissions);

        // Create or update default users
        $users = [
            [
                'name' => 'Super Administrator',
                'email' => 'superadmin@desacibatu.com',
                'password' => Hash::make('password'),
                'role' => 'Super Admin',
            ],
            [
                'name' => 'Administrator',
                'email' => 'admin@desacibatu.com',
                'password' => Hash::make('password'),
                'role' => 'Admin Desa',
            ],
            [
                'name' => 'Sekretaris Desa',
                'email' => 'sekretaris@desacibatu.com',
                'password' => Hash::make('password'),
                'role' => 'Admin Desa',
            ],
            [
                'name' => 'Staf Pelayanan',
                'email' => 'staf@desacibatu.com',
                'password' => Hash::make('password'),
                'role' => 'Staf Desa',
            ],
            [
                'name' => 'Kepala Desa',
                'email' => 'kepaladesa@desacibatu.com',
                'password' => Hash::make('password'),
                'role' => 'Kepala Desa',
            ],
            [
                'name' => 'Viewer',
                'email' => 'viewer@desacibatu.com',
                'password' => Hash::make('password'),
                'role' => 'Viewer',
            ],
        ];

        foreach ($users as $userData) {
            $user = User::firstOrCreate(
                ['email' => $userData['email']],
                [
                    'name' => $userData['name'],
                    'password' => $userData['password'],
                ]
            );

            // Assign the role
            $user->syncRoles([$userData['role']]);

            echo "User {$user->name} assigned role: {$userData['role']}\n";
        }
    }
}
