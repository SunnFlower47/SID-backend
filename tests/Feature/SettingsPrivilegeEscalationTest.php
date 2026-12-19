<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Security\RoleHierarchyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SettingsPrivilegeEscalationTest extends TestCase
{
    use RefreshDatabase;

    private function roleId(string $name): int
    {
        return Role::where('name', $name)->where('guard_name', 'web')->firstOrFail()->id;
    }

    private function actingWithStepUp(User $user)
    {
        return $this->actingAs($user)->withSession([
            'auth.step_up_user_id' => $user->id,
            'auth.step_up_totp_at' => now()->timestamp,
            'auth.step_up_strict_at' => now()->timestamp,
        ]);
    }

    public function test_unauthorized_user_receives_deterministic_403_not_302_on_settings_mutations(): void
    {
        $viewer = User::factory()->create();
        $viewer->assignRole('Viewer');

        $kades = User::factory()->create();
        $kades->assignRole('Kepala Desa');

        $target = User::factory()->create();
        $target->assignRole('Viewer');

        foreach ([$viewer, $kades] as $actor) {
            $dummyInput = Str::random(14);
            $this->actingAs($actor)
                ->post(route('settings.users.create'), [
                    'name' => 'Dummy User',
                    'email' => 'dummy-'.uniqid().'@example.test',
                    'password' => $dummyInput,
                    'password_confirmation' => $dummyInput,
                    'role' => $this->roleId('Viewer'),
                ])
                ->assertStatus(403);

            $this->actingAs($actor)
                ->put(route('settings.users.update', $target), [
                    'name' => 'Hacked',
                    'email' => $target->email,
                    'role' => $this->roleId('Viewer'),
                ])
                ->assertStatus(403);

            $this->actingAs($actor)
                ->delete(route('settings.users.delete', $target))
                ->assertStatus(403);
        }
    }

    public function test_admin_desa_cannot_assign_or_modify_super_admin_or_same_level_admin_desa(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin Desa');

        $otherAdmin = User::factory()->create();
        $otherAdmin->assignRole('Admin Desa');

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('Super Admin');

        $staf = User::factory()->create();
        $staf->assignRole('Staf Desa');

        // Cannot create user as Super Admin
        $escalatedInput = Str::random(14);
        $this->actingWithStepUp($admin)
            ->post(route('settings.users.create'), [
                'name' => 'Escalated SA',
                'email' => 'sa-escalated@example.test',
                'password' => $escalatedInput,
                'password_confirmation' => $escalatedInput,
                'role' => $this->roleId('Super Admin'),
            ])
            ->assertStatus(403);

        // Cannot create user as Admin Desa (must be strictly lower)
        $peerInput = Str::random(14);
        $this->actingWithStepUp($admin)
            ->post(route('settings.users.create'), [
                'name' => 'Peer Admin',
                'email' => 'peer-admin@example.test',
                'password' => $peerInput,
                'password_confirmation' => $peerInput,
                'role' => $this->roleId('Admin Desa'),
            ])
            ->assertStatus(403);

        // Cannot promote Staf Desa to Super Admin or Admin Desa
        $this->actingWithStepUp($admin)
            ->put(route('settings.users.update', $staf), [
                'name' => $staf->name,
                'email' => $staf->email,
                'role' => $this->roleId('Super Admin'),
            ])
            ->assertStatus(403);

        $this->actingWithStepUp($admin)
            ->put(route('settings.users.update', $staf), [
                'name' => $staf->name,
                'email' => $staf->email,
                'role' => $this->roleId('Admin Desa'),
            ])
            ->assertStatus(403);

        // Cannot edit or delete Super Admin or another Admin Desa
        $this->actingWithStepUp($admin)
            ->put(route('settings.users.update', $superAdmin), [
                'name' => 'Pwned SA',
                'email' => $superAdmin->email,
                'role' => $this->roleId('Viewer'),
            ])
            ->assertStatus(403);

        $this->actingWithStepUp($admin)
            ->delete(route('settings.users.delete', $superAdmin))
            ->assertStatus(403);

        $this->actingWithStepUp($admin)
            ->put(route('settings.users.update', $otherAdmin), [
                'name' => 'Pwned Admin',
                'email' => $otherAdmin->email,
                'role' => $this->roleId('Viewer'),
            ])
            ->assertStatus(403);

        $this->actingWithStepUp($admin)
            ->delete(route('settings.users.delete', $otherAdmin))
            ->assertStatus(403);

        $this->assertTrue($superAdmin->fresh()->hasRole('Super Admin'));
        $this->assertTrue($otherAdmin->fresh()->hasRole('Admin Desa'));
    }

    public function test_admin_desa_cannot_assign_direct_permissions_or_change_own_role(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin Desa');

        $staf = User::factory()->create();
        $staf->assignRole('Staf Desa');

        $perm = Permission::where('name', 'penduduk.view')->firstOrFail();

        // Direct permission assignment blocked for non-Super Admin
        $directPermInput = Str::random(14);
        $this->actingWithStepUp($admin)
            ->post(route('settings.users.create'), [
                'name' => 'Direct Perm User',
                'email' => 'direct-perm@example.test',
                'password' => $directPermInput,
                'password_confirmation' => $directPermInput,
                'role' => $this->roleId('Viewer'),
                'permissions' => [$perm->id],
            ])
            ->assertStatus(403);

        $this->actingWithStepUp($admin)
            ->put(route('settings.users.update', $staf), [
                'name' => $staf->name,
                'email' => $staf->email,
                'role' => $this->roleId('Staf Desa'),
                'permissions' => [$perm->id],
            ])
            ->assertStatus(403);

        // Changing own role blocked (even to lower role)
        $this->actingWithStepUp($admin)
            ->put(route('settings.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => $this->roleId('Viewer'),
            ])
            ->assertStatus(403);
    }

    public function test_admin_desa_can_manage_strictly_lower_roles_and_rbac_audit_is_logged_without_password(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin Desa');

        $staffSecretInput = Str::random(16);

        $response = $this->actingWithStepUp($admin)
            ->post(route('settings.users.create'), [
                'name' => 'Staf Baru Uji',
                'email' => 'staf-baru@example.test',
                'password' => $staffSecretInput,
                'password_confirmation' => $staffSecretInput,
                'role' => $this->roleId('Staf Desa'),
            ]);

        $response->assertRedirect();
        $created = User::where('email', 'staf-baru@example.test')->firstOrFail();
        $this->assertTrue($created->hasRole('Staf Desa'));

        // Promote/change between strictly lower roles (Staf Desa -> Kepala Desa)
        $this->actingWithStepUp($admin)
            ->put(route('settings.users.update', $created), [
                'name' => 'Kepala Desa Uji',
                'email' => $created->email,
                'role' => $this->roleId('Kepala Desa'),
            ])
            ->assertRedirect();

        $this->assertTrue($created->fresh()->hasRole('Kepala Desa'));

        $audit = Activity::where('log_name', 'rbac')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('user.updated', $audit->properties['action']);
        $this->assertSame(['Staf Desa'], $audit->properties['old_roles']);
        $this->assertSame(['Kepala Desa'], $audit->properties['new_roles']);
        $this->assertStringNotContainsString($staffSecretInput, json_encode($audit->properties));
    }

    public function test_system_prevents_deleting_or_demoting_last_super_admin_and_protects_super_admin_role(): void
    {
        $onlySuperAdmin = User::factory()->create();
        $onlySuperAdmin->assignRole('Super Admin');

        $secondSuperAdmin = User::factory()->create();
        $secondSuperAdmin->assignRole('Super Admin');

        // Delete second Super Admin succeeds while 2 exist
        $this->actingWithStepUp($onlySuperAdmin)
            ->delete(route('settings.users.delete', $secondSuperAdmin))
            ->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $secondSuperAdmin->id]);

        // Now only 1 Super Admin remains: self-delete is 403 and role change is 403
        $this->actingWithStepUp($onlySuperAdmin)
            ->delete(route('settings.users.delete', $onlySuperAdmin))
            ->assertStatus(403);

        // Even another helper granted users.delete + Super Admin simulation via direct service check blocks removing last SA
        $hierarchy = app(RoleHierarchyService::class);
        try {
            $hierarchy->assertNotRemovingLastSuperAdmin($onlySuperAdmin, 'Admin Desa');
            $this->fail('Expected 422 HttpException when removing last Super Admin');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }

        // Super Admin role cannot be renamed or deleted even by Super Admin
        $saRole = Role::where('name', 'Super Admin')->firstOrFail();

        $this->actingWithStepUp($onlySuperAdmin)
            ->put(route('settings.roles.update', $saRole), [
                'name' => 'Renamed Admin',
                'permissions' => [],
            ])
            ->assertStatus(403);

        $this->actingWithStepUp($onlySuperAdmin)
            ->delete(route('settings.roles.delete', $saRole))
            ->assertStatus(403);

        $this->assertDatabaseHas('roles', ['id' => $saRole->id, 'name' => 'Super Admin']);
    }
}
