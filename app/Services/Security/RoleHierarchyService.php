<?php

namespace App\Services\Security;

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleHierarchyService
{
    public const SUPER_ADMIN_ROLE = 'Super Admin';

    /**
     * Explicit role hierarchy levels.
     * Custom roles default to 30 (strictly below Staf Desa & Admin Desa, above Viewer).
     *
     * @var array<string, int>
     */
    private const ROLE_LEVELS = [
        'Super Admin' => 100,
        'Admin Desa' => 80,
        'Staf Desa' => 50,
        'Kepala Desa' => 20,
        'Viewer' => 20,
    ];

    private const DEFAULT_CUSTOM_ROLE_LEVEL = 30;

    public function isSuperAdmin(User $user): bool
    {
        return $user->hasRole(self::SUPER_ADMIN_ROLE);
    }

    public function roleLevel(string $roleName): int
    {
        return self::ROLE_LEVELS[$roleName] ?? self::DEFAULT_CUSTOM_ROLE_LEVEL;
    }

    public function userLevel(User $user): int
    {
        $levels = $user->getRoleNames()
            ->map(fn (string $roleName) => $this->roleLevel($roleName))
            ->all();

        return empty($levels) ? 0 : max($levels);
    }

    /**
     * Ensure the actor is permitted to modify or delete the target user.
     * Non-Super Admin actors may only manage users with a strictly lower role level.
     */
    public function assertCanManageTargetUser(User $actor, User $target, bool $allowSelfNonRoleEdit = false): void
    {
        if ($actor->is($target)) {
            if (! $allowSelfNonRoleEdit) {
                abort(403, 'Tidak dapat melakukan tindakan ini pada akun sendiri.');
            }

            return;
        }

        if ($this->isSuperAdmin($target) && ! $this->isSuperAdmin($actor)) {
            abort(403, 'Hanya Super Admin yang dapat mengelola akun Super Admin.');
        }

        if (! $this->isSuperAdmin($actor) && $this->userLevel($target) >= $this->userLevel($actor)) {
            abort(403, 'Anda hanya dapat mengelola akun dengan level role di bawah level Anda.');
        }
    }

    /**
     * Ensure the actor is permitted to assign the target role to a new or existing user.
     * - Users can never change their own role.
     * - Non-Super Admin actors can only assign roles strictly lower than their own level.
     * - Only Super Admin can assign the Super Admin role.
     */
    public function assertCanAssignRole(User $actor, Role $targetRole, ?User $targetUser = null): void
    {
        if ($targetUser && $actor->is($targetUser)) {
            $currentRoles = $targetUser->getRoleNames()->sort()->values()->all();
            if ($currentRoles !== [$targetRole->name]) {
                abort(403, 'Anda tidak diperbolehkan mengubah role diri sendiri.');
            }

            return;
        }

        if ($targetRole->name === self::SUPER_ADMIN_ROLE && ! $this->isSuperAdmin($actor)) {
            abort(403, 'Hanya Super Admin yang boleh menetapkan role Super Admin.');
        }

        if (! $this->isSuperAdmin($actor) && $this->roleLevel($targetRole->name) >= $this->userLevel($actor)) {
            abort(403, 'Anda hanya dapat menetapkan role dengan level lebih rendah dari role Anda.');
        }
    }

    /**
     * Direct per-user permissions may ONLY be set or modified by Super Admin,
     * and no user may modify their own direct permissions.
     *
     * @param  array<int, int|string>|null  $requestedPermissionIds
     */
    public function assertCanManageDirectPermissions(User $actor, ?array $requestedPermissionIds, ?User $targetUser = null): void
    {
        if ($requestedPermissionIds === null) {
            return;
        }

        $normalizedRequested = array_map('intval', $requestedPermissionIds);
        sort($normalizedRequested);

        if ($targetUser === null) {
            if (! empty($normalizedRequested) && ! $this->isSuperAdmin($actor)) {
                abort(403, 'Hanya Super Admin yang boleh menetapkan permission langsung pada pengguna.');
            }

            return;
        }

        $currentIds = $targetUser->permissions()->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        if ($normalizedRequested === $currentIds) {
            return;
        }

        if ($actor->is($targetUser)) {
            abort(403, 'Anda tidak diperbolehkan mengubah permission diri sendiri.');
        }

        if (! $this->isSuperAdmin($actor)) {
            abort(403, 'Hanya Super Admin yang boleh mengubah permission langsung pengguna.');
        }
    }

    /**
     * Prevent deleting or demoting the last remaining Super Admin in the system.
     */
    public function assertNotRemovingLastSuperAdmin(User $targetUser, ?string $newRoleName = null): void
    {
        if (! $this->isSuperAdmin($targetUser)) {
            return;
        }

        if ($newRoleName === self::SUPER_ADMIN_ROLE) {
            return;
        }

        $superAdminCount = User::role(self::SUPER_ADMIN_ROLE)->count();
        if ($superAdminCount <= 1) {
            abort(422, 'Sistem tidak boleh kehilangan Super Admin terakhir.');
        }
    }

    /**
     * Protect role creation/modification/deletion against privilege escalation.
     *
     * @param  array<int, int|string>|null  $requestedPermissionIds
     */
    public function assertCanManageRole(
        User $actor,
        ?Role $role = null,
        ?string $newName = null,
        ?array $requestedPermissionIds = null,
        bool $isDelete = false
    ): void {
        if ($role !== null && $role->name === self::SUPER_ADMIN_ROLE) {
            if ($isDelete || ($newName !== null && $newName !== self::SUPER_ADMIN_ROLE)) {
                abort(403, 'Role Super Admin tidak dapat diubah nama atau dihapus.');
            }

            if (! $this->isSuperAdmin($actor)) {
                abort(403, 'Hanya Super Admin yang dapat mengelola role Super Admin.');
            }
        }

        if ($newName === self::SUPER_ADMIN_ROLE && ($role === null || $role->name !== self::SUPER_ADMIN_ROLE)) {
            abort(403, 'Nama role Super Admin dicadangkan oleh sistem.');
        }

        if (! $this->isSuperAdmin($actor)) {
            $actorLevel = $this->userLevel($actor);

            if ($role !== null && $this->roleLevel($role->name) >= $actorLevel) {
                abort(403, 'Anda hanya dapat mengelola role dengan level di bawah level Anda.');
            }

            if ($newName !== null && $this->roleLevel($newName) >= $actorLevel) {
                abort(403, 'Anda tidak dapat membuat atau menamai role setara atau di atas level Anda.');
            }

            if (! empty($requestedPermissionIds)) {
                $requestedNames = Permission::whereIn('id', $requestedPermissionIds)->pluck('name')->all();
                foreach ($requestedNames as $permName) {
                    if (! $actor->can($permName)) {
                        abort(403, 'Anda tidak dapat memberikan permission yang tidak Anda miliki.');
                    }
                }
            }
        }
    }
}
